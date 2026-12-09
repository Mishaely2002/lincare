<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Scout\EngineManager;
use Throwable;

/**
 * Builds the product index from MySQL (the source of truth).
 *
 * A rebuild fills a temporary index, then atomically swaps it with the live
 * one, so customers never see an empty or half-built index.
 */
class SearchIndexer
{
    public const STATUS_KEY = 'search_last_rebuild';

    public function __construct(private EngineManager $engines) {}

    /** @return array{indexed: int, seconds: float} */
    public function rebuild(?callable $progress = null): array
    {
        $lock = Cache::lock('search-rebuild', 1800);
        if (! $lock->get()) {
            throw new \RuntimeException('A rebuild is already running.');
        }

        $started = microtime(true);
        $client = $this->client();
        $live = (new Product)->searchableAs();
        $tmp = $live.'_rebuild';

        try {
            $say = $progress ?? fn () => null;

            // Live index must exist for the swap.
            if (! $this->indexExists($live)) {
                $client->waitForTask($client->createIndex($live, ['primaryKey' => 'id'])['taskUid']);
            }
            if ($this->indexExists($tmp)) {
                $client->waitForTask($client->deleteIndex($tmp)['taskUid']);
            }
            $client->waitForTask($client->createIndex($tmp, ['primaryKey' => 'id'])['taskUid']);

            $say('Applying settings, synonyms and stop words…');
            $client->waitForTask($client->index($tmp)->updateSettings(SearchSettings::indexSettings())['taskUid'], 600000);

            $say('Indexing customer-visible products…');
            $count = 0;
            $last = null;
            Product::withSearchRelations(Product::query()->visible())
                ->chunkById(500, function ($products) use ($client, $tmp, &$count, &$last) {
                    $docs = $products->map(fn (Product $p) => $p->toSearchableArray())->values()->all();
                    $last = $client->index($tmp)->addDocuments($docs, 'id')['taskUid'];
                    $count += count($docs);
                });
            if ($last !== null) {
                // Generous timeout: with semantic search on, every product is embedded locally.
                $task = $client->waitForTask($last, 1800000, 200);
                if (($task['status'] ?? '') !== 'succeeded') {
                    throw new \RuntimeException('Indexing failed: '.($task['error']['message'] ?? 'unknown error'));
                }
            }

            $say('Switching the live index…');
            $client->waitForTask($client->swapIndexes([[$live, $tmp]])['taskUid']);
            $client->waitForTask($client->deleteIndex($tmp)['taskUid']);

            $result = ['indexed' => $count, 'seconds' => round(microtime(true) - $started, 1)];
            Setting::put([self::STATUS_KEY => $result + ['at' => now()->toIso8601String(), 'ok' => true, 'error' => null]]);
            Cache::forget('search-health');

            return $result;
        } catch (Throwable $e) {
            Setting::put([self::STATUS_KEY => ['at' => now()->toIso8601String(), 'ok' => false, 'error' => mb_substr($e->getMessage(), 0, 500), 'indexed' => 0, 'seconds' => round(microtime(true) - $started, 1)]]);
            Log::error('Search index rebuild failed', ['error' => $e->getMessage()]);
            rescue(fn () => $this->indexExists($tmp) ? $client->deleteIndex($tmp) : null, report: false);
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Re-index only products whose ranking signals changed recently
     * (sales, search clicks, add-to-carts) — keeps "popular" fresh cheaply.
     */
    public function refreshRanking(int $hours = 2): int
    {
        $since = now()->subHours($hours);

        $ids = \App\Models\OrderItem::query()
            ->whereHas('order', fn ($o) => $o->where('updated_at', '>=', $since))
            ->distinct()->pluck('product_id')
            ->merge(\Illuminate\Support\Facades\DB::table('search_daily_stats')
                ->where('product_id', '>', 0)->where('updated_at', '>=', $since)->distinct()->pluck('product_id'))
            ->unique()->filter()->values();

        if ($ids->isEmpty()) {
            return 0;
        }

        $count = 0;
        Product::withSearchRelations(Product::query()->whereIn('id', $ids))->chunkById(200, function ($products) use (&$count) {
            $visible = $products->filter->shouldBeSearchable();
            $visible->searchable();
            $count += $visible->count();
        });

        return $count;
    }

    private function client(): mixed
    {
        return $this->engines->engine('meilisearch');
    }

    private function indexExists(string $uid): bool
    {
        try {
            $this->client()->getIndex($uid);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}

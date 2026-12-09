<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Laravel\Scout\EngineManager;
use Throwable;

/** Is Meilisearch up, and is its index in step with MySQL? Cached briefly. */
class SearchHealth
{
    /** @return array{online: bool, indexed: ?int, expected: int, message: string} */
    public static function status(): array
    {
        return Cache::remember('search-health', 30, function () {
            $expected = Product::visible()->count();

            if (config('scout.driver') !== 'meilisearch') {
                return ['online' => false, 'indexed' => null, 'expected' => $expected, 'message' => 'Meilisearch is not configured — using MySQL search.'];
            }

            try {
                $client = app(EngineManager::class)->engine('meilisearch');
                $client->health();
                $indexed = (int) ($client->index((new Product)->searchableAs())->stats()['numberOfDocuments'] ?? 0);

                return [
                    'online' => true,
                    'indexed' => $indexed,
                    'expected' => $expected,
                    'message' => $indexed === $expected
                        ? "Online · {$indexed} products indexed"
                        : "Online · {$indexed} of {$expected} indexed — rebuild the index (Admin → Search engine)",
                ];
            } catch (Throwable) {
                return ['online' => false, 'indexed' => null, 'expected' => $expected, 'message' => 'Offline — customers get the slower MySQL search. Start the search service.'];
            }
        });
    }

    /**
     * Everything the admin Search engine page shows (not cached).
     *
     * @return array<string, mixed>
     */
    public static function details(): array
    {
        $out = [
            'driver' => config('scout.driver'),
            'host' => config('scout.meilisearch.host'),
            'index' => (new Product)->searchableAs(),
            'expected' => Product::visible()->count(),
            'online' => false,
            'version' => null,
            'indexed' => null,
            'indexing' => false,
            'fields' => [],
            'embedder' => null,
            'tasks' => [],
            'failed' => [],
            'pending' => 0,
            'last_rebuild' => Setting::get(SearchIndexer::STATUS_KEY),
            'error' => null,
        ];

        if ($out['driver'] !== 'meilisearch') {
            $out['error'] = 'SCOUT_DRIVER is not "meilisearch" — the shop uses the MySQL search.';

            return $out;
        }

        try {
            $client = app(EngineManager::class)->engine('meilisearch');
            $client->health();
            $out['online'] = true;
            $out['version'] = $client->version()['pkgVersion'] ?? null;

            try {
                $index = $client->index($out['index']);
                $stats = $index->stats();
                $out['indexed'] = (int) ($stats['numberOfDocuments'] ?? 0);
                $out['indexing'] = (bool) ($stats['isIndexing'] ?? false);
                $out['fields'] = $stats['fieldDistribution'] ?? [];
                $embedders = (array) $index->getEmbedders();
                $out['embedder'] = $embedders[SearchSettings::EMBEDDER] ?? null;
            } catch (Throwable) {
                $out['indexed'] = 0;   // index not created yet
            }

            $tasks = $client->getTasks((new \Meilisearch\Contracts\TasksQuery)->setIndexUids([$out['index'], $out['index'].'_rebuild'])->setLimit(15));
            $out['tasks'] = array_map(fn ($t) => self::task($t), $tasks->getResults());

            $failed = $client->getTasks((new \Meilisearch\Contracts\TasksQuery)->setIndexUids([$out['index'], $out['index'].'_rebuild'])->setStatuses(['failed'])->setLimit(10));
            $out['failed'] = array_map(fn ($t) => self::task($t), $failed->getResults());

            $pending = $client->getTasks((new \Meilisearch\Contracts\TasksQuery)->setStatuses(['enqueued', 'processing'])->setLimit(1));
            $out['pending'] = (int) ($pending->getTotal() ?? count($pending->getResults()));
        } catch (Throwable $e) {
            $out['error'] = $out['online'] ? $e->getMessage() : 'Meilisearch is not reachable at '.$out['host'].'. Start the search service.';
        }

        return $out;
    }

    private static function task(array $t): array
    {
        return [
            'uid' => $t['uid'] ?? null,
            'type' => $t['type'] ?? '',
            'status' => $t['status'] ?? '',
            'enqueued' => $t['enqueuedAt'] ?? null,
            'duration' => $t['duration'] ?? null,
            'error' => $t['error']['message'] ?? null,
            'documents' => $t['details']['indexedDocuments'] ?? $t['details']['receivedDocuments'] ?? null,
        ];
    }
}

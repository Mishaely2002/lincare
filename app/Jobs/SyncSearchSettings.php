<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\SearchSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Laravel\Scout\EngineManager;
use Throwable;

/** Pushes index settings, ranking rules, stop words, synonyms and the optional embedder to Meilisearch. */
class SyncSearchSettings implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 30, 120, 300];

    public function handle(EngineManager $engines): void
    {
        if (config('scout.driver') !== 'meilisearch') {
            return;
        }

        $client = $engines->engine('meilisearch');
        $uid = (new Product)->searchableAs();

        // Make sure the index exists (settings on a missing index would create it without our primary key).
        try {
            $client->getIndex($uid);
        } catch (Throwable) {
            $client->waitForTask($client->createIndex($uid, ['primaryKey' => 'id'])['taskUid']);
        }

        $index = $client->index($uid);
        $hasEmbedder = false;
        try {
            $hasEmbedder = array_key_exists(SearchSettings::EMBEDDER, (array) $index->getEmbedders());
        } catch (Throwable) {
        }

        $index->updateSettings(SearchSettings::indexSettings($hasEmbedder));
        Cache::forget('search-health');
    }

    public function failed(Throwable $e): void
    {
        report($e);
    }
}

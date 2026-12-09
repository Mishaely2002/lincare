<?php

namespace App\Jobs;

use App\Services\SearchIndexer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Background full rebuild (Admin → Search engine → Rebuild index, and nightly). */
class RebuildSearchIndexJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $timeout = 1800;

    public int $uniqueFor = 1800;

    public function handle(SearchIndexer $indexer): void
    {
        if (config('scout.driver') !== 'meilisearch') {
            return;
        }

        $indexer->rebuild();
    }
}

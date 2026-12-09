<?php

namespace App\Console\Commands;

use App\Services\SearchIndexer;
use Illuminate\Console\Command;

/** Rebuilds the Meilisearch product index entirely from MySQL (the source of truth), with zero downtime. */
class RebuildSearchIndex extends Command
{
    protected $signature = 'lincare:search-rebuild {--ranking : Only refresh ranking signals (sales, clicks) of recently active products}';

    protected $description = 'Rebuild the product search index from MySQL (settings, synonyms, stop words and all visible products)';

    public function handle(SearchIndexer $indexer): int
    {
        if (config('scout.driver') !== 'meilisearch') {
            $this->warn('SCOUT_DRIVER is not meilisearch; the storefront uses the MySQL fallback search. Nothing to rebuild.');

            return self::SUCCESS;
        }

        if ($this->option('ranking')) {
            $n = $indexer->refreshRanking();
            $this->info("Ranking refreshed for {$n} product(s).");

            return self::SUCCESS;
        }

        $result = $indexer->rebuild(fn (string $step) => $this->info($step));
        $this->info("Done. {$result['indexed']} product(s) indexed in {$result['seconds']}s.");

        return self::SUCCESS;
    }
}

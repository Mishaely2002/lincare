<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\SearchSynonym;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Scout\EngineManager;
use Meilisearch\Contracts\SimilarDocumentsQuery;
use Throwable;

/**
 * Customer product search.
 *
 * Uses Meilisearch (typo tolerance, synonyms, stop words, business ranking,
 * optional hybrid/semantic search) when configured and reachable. Results are
 * always re-loaded from MySQL, so prices, stock and visibility shown come from
 * the authoritative database. If Meilisearch is unavailable the service falls
 * back to a MySQL search with synonym expansion and the same filters/sorts.
 */
class ProductSearch
{
    public const SORTS = [
        'relevance' => 'Most relevant',
        'best_selling' => 'Best selling',
        'popular' => 'Most popular',
        'newest' => 'New arrivals',
        'price_asc' => 'Price: low to high',
        'price_desc' => 'Price: high to low',
        'discount' => 'Biggest discount',
        'featured' => 'Featured first',
        'name' => 'Name A–Z',
    ];

    /** Which engine served the last query: "meilisearch" or "database". */
    public string $engineUsed = 'database';

    /** Whether the last Meilisearch query blended in semantic (AI) matching. */
    public bool $semanticUsed = false;

    /** @var array<int, int> category id => number of matching products */
    public array $categoryCounts = [];

    /** @var array{brand: array<string,int>, unit: array<string,int>, on_sale: int, in_stock: int} */
    public array $facets = ['brand' => [], 'unit' => [], 'on_sale' => 0, 'in_stock' => 0];

    /** @var array{min: ?int, max: ?int} price range of the matching products */
    public array $priceStats = ['min' => null, 'max' => null];

    /** @var array<int, string> product id => name with <mark> tags (HTML-escaped) */
    public array $highlights = [];

    public function __construct(private ?EngineManager $engines = null) {}

    /**
     * @param  array{category?: ?Category, min_price?: ?int, max_price?: ?int, in_stock?: bool, brand?: ?string, unit?: ?string, on_sale?: bool}  $filters
     */
    public function search(?string $query, array $filters = [], string $sort = 'relevance', int $perPage = 24): LengthAwarePaginator
    {
        $query = trim((string) $query);
        $sort = array_key_exists($sort, self::SORTS) ? $sort : 'relevance';

        if ($query !== '' && $this->meiliEnabled()) {
            try {
                return $this->viaMeilisearch($query, $filters, $sort, $perPage);
            } catch (Throwable $e) {
                Log::warning('Meilisearch unavailable, falling back to MySQL search', ['error' => $e->getMessage()]);
            }
        }

        $this->engineUsed = 'database';
        $this->semanticUsed = false;
        $builder = $this->databaseQuery($query, $filters);
        $this->databaseFacets(clone $builder);

        return $this->applySort($builder, $sort)->paginate($perPage)->withQueryString();
    }

    /**
     * Instant search for the header autocomplete: matching products (with the
     * matched words highlighted), matching categories, and the total count.
     * With fewer than 2 characters it returns popular searches instead.
     *
     * @return array{results: list<array>, categories: list<array>, total: int, popular: list<string>}
     */
    public function suggest(string $query, int $limit = 6): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return ['results' => [], 'categories' => [], 'total' => 0, 'popular' => rescue(fn () => SearchAnalytics::popularTerms(8), [], false)];
        }

        $highlights = [];
        $total = 0;
        $products = collect();

        if ($this->meiliEnabled()) {
            try {
                $raw = $this->index()->search($query, [
                    'limit' => $limit * 2,           // a few spare in case some are hidden in MySQL
                    'attributesToRetrieve' => ['id', 'name'],
                    'attributesToHighlight' => ['name'],
                    'highlightPreTag' => '[[',
                    'highlightPostTag' => ']]',
                ])->toArray();

                $total = (int) ($raw['estimatedTotalHits'] ?? $raw['totalHits'] ?? 0);
                $ids = array_column($raw['hits'] ?? [], 'id');
                foreach ($raw['hits'] ?? [] as $hit) {
                    $highlights[$hit['id']] = $hit['_formatted']['name'] ?? null;
                }
                // MySQL is authoritative: re-check visibility and take current prices/images.
                $products = Product::visible()->whereIn('id', $ids)->with(['images', 'unit', 'inventory'])->get()
                    ->sortBy(fn ($p) => array_search($p->id, $ids))->take($limit)->values();
                $this->engineUsed = 'meilisearch';
            } catch (Throwable $e) {
                Log::warning('Meilisearch suggest failed, using MySQL', ['error' => $e->getMessage()]);
                $this->engineUsed = 'database';
            }
        }

        if ($this->engineUsed !== 'meilisearch') {
            $page = $this->search($query, [], 'relevance', $limit);
            $products = $page->getCollection();
            $total = $page->total();
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query).'%';
        $categories = Category::active()
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('name_sw', 'like', $like))
            ->with('parent:id,is_active')
            ->orderBy('sort_order')->limit(3)->get(['id', 'name', 'name_sw', 'slug', 'parent_id', 'is_active'])
            ->filter(fn (Category $c) => $c->isVisible())
            ->map(fn (Category $c) => ['name' => $c->name, 'name_sw' => $c->name_sw, 'url' => route('shop.category', $c->slug)])
            ->values()->all();

        return [
            'results' => $products->map(fn (Product $p) => [
                'name' => $p->name,
                'name_html' => $this->highlightHtml($highlights[$p->id] ?? null, $p->name),
                'url' => route('shop.product', ['slug' => $p->slug, 'sq' => $query]),
                'price' => $p->formatted_price,
                'compare_price' => $p->isOnSale() ? \App\Support\Money::format($p->compare_at_price) : null,
                'discount' => $p->discountPercent(),
                'image' => $p->primary_image_url,
                'unit' => $p->unit_label,
                'brand' => $p->brand,
                'in_stock' => $p->inStock(),
            ])->all(),
            'categories' => $categories,
            'total' => max($total, $products->count()),
            'popular' => [],
        ];
    }

    /**
     * Products similar to the given one. Uses AI embeddings when semantic
     * search is enabled, otherwise keyword similarity (name, brand, tags)
     * within the same category tree, and finally the same category in MySQL.
     *
     * @return Collection<int, Product>
     */
    public function similar(Product $product, int $limit = 4, bool $inStockOnly = false): Collection
    {
        $ids = [];
        $filter = ['id != '.(int) $product->id];
        if ($inStockOnly) {
            $filter[] = 'in_stock = true';
        }

        if ($this->meiliEnabled()) {
            try {
                if (SearchSettings::semanticEnabled()) {
                    $result = $this->index()->searchSimilarDocuments(
                        (new SimilarDocumentsQuery($product->id, SearchSettings::EMBEDDER))
                            ->setLimit($limit * 2)->setFilter([implode(' AND ', $filter)])->setAttributesToRetrieve(['id'])
                    );
                    $ids = array_column($result->getHits(), 'id');
                }

                if (! $ids) {
                    $words = trim(implode(' ', array_filter([$product->name, $product->brand, implode(' ', array_slice($product->tags ?? [], 0, 3))])));
                    $categoryIds = array_values(array_filter([$product->category_id, $product->category?->parent_id]));
                    $catFilter = $categoryIds ? ['category_ids IN ['.implode(',', array_map('intval', $categoryIds)).']'] : [];
                    $raw = $this->index()->search($words, [
                        'limit' => $limit * 2,
                        'filter' => implode(' AND ', array_merge($filter, $catFilter)),
                        'matchingStrategy' => 'last',
                        'attributesToRetrieve' => ['id'],
                    ])->toArray();
                    $ids = array_column($raw['hits'] ?? [], 'id');
                }
            } catch (Throwable $e) {
                Log::info('Similar products via Meilisearch failed, using MySQL', ['error' => $e->getMessage()]);
                $ids = [];
            }
        }

        $with = ['images', 'unit', 'inventory', 'category'];
        $found = $ids
            ? Product::visible()->whereIn('id', $ids)->with($with)->get()->sortBy(fn ($p) => array_search($p->id, $ids))->values()
            : collect();
        if ($inStockOnly) {
            $found = $found->filter(fn (Product $p) => $p->inStock())->values();
        }

        if ($found->count() < $limit) {
            $more = Product::visible()->whereKeyNot($product->id)
                ->whereNotIn('id', $found->pluck('id'))
                ->where('category_id', $product->category_id)
                ->when($inStockOnly, fn (Builder $q) => $q->inStock())
                ->with($with)->orderByDesc('is_featured')->latest('published_at')
                ->limit($limit - $found->count())->get();
            $found = $found->concat($more);
        }

        return $found->take($limit)->values();
    }

    /**
     * AI "closest matches" for a search that found nothing by keyword
     * (e.g. "something to wash clothes" → laundry soap). Empty when semantic
     * search is off or Meilisearch is unavailable.
     *
     * @return Collection<int, Product>
     */
    public function aiMatches(string $query, int $limit = 8): Collection
    {
        $query = trim($query);
        if ($query === '' || ! $this->meiliEnabled() || ! SearchSettings::semanticEnabled()) {
            return collect();
        }

        try {
            $hits = $this->index()->search($query, [
                'hybrid' => ['embedder' => SearchSettings::EMBEDDER, 'semanticRatio' => 1.0],
                'limit' => $limit * 2,
                'showRankingScore' => true,
                'attributesToRetrieve' => ['id'],
            ])->getHits();

            // Small embedding models score everything fairly high, so only trust a clearly
            // confident best match, and keep just the products scoring close to it.
            $top = (float) ($hits[0]['_rankingScore'] ?? 0);
            if ($top < SearchSettings::semanticMinScore()) {
                return collect();
            }
            $hits = array_filter($hits, fn ($h) => ($h['_rankingScore'] ?? 0) >= $top - 0.02);
            $ids = array_slice(array_column($hits, 'id'), 0, $limit);
            $this->semanticUsed = (bool) $ids;

            return Product::visible()->whereIn('id', $ids)->with(['images', 'unit', 'inventory', 'category'])->get()
                ->sortBy(fn ($p) => array_search($p->id, $ids))->values();
        } catch (Throwable $e) {
            Log::info('AI matches unavailable', ['error' => $e->getMessage()]);

            return collect();
        }
    }

    /** In-stock alternatives for a product that is sold out. */
    public function alternatives(Product $product, int $limit = 4): Collection
    {
        return $this->similar($product, $limit, inStockOnly: true);
    }

    // ── Meilisearch ───────────────────────────────────────────

    private function meiliEnabled(): bool
    {
        return config('scout.driver') === 'meilisearch';
    }

    private function index(): \Meilisearch\Endpoints\Indexes
    {
        return ($this->engines ?? app(EngineManager::class))->engine('meilisearch')->index((new Product)->searchableAs());
    }

    private function viaMeilisearch(string $query, array $filters, string $sort, int $perPage): LengthAwarePaginator
    {
        $meiliFilters = [];
        if ($cat = $filters['category'] ?? null) {
            $meiliFilters[] = 'category_ids = '.(int) $cat->id;
        }
        if (isset($filters['min_price'])) {
            $meiliFilters[] = 'price >= '.(int) $filters['min_price'];
        }
        if (isset($filters['max_price'])) {
            $meiliFilters[] = 'price <= '.(int) $filters['max_price'];
        }
        if (! empty($filters['in_stock'])) {
            $meiliFilters[] = 'in_stock = true';
        }
        if (! empty($filters['on_sale'])) {
            $meiliFilters[] = 'on_sale = true';
        }
        if (! empty($filters['brand'])) {
            $meiliFilters[] = 'brand = '.$this->quote($filters['brand']);
        }
        if (! empty($filters['unit'])) {
            $meiliFilters[] = 'unit = '.$this->quote($filters['unit']);
        }

        $sortRule = match ($sort) {
            'best_selling' => ['sales_count:desc', 'popularity:desc'],
            'popular' => ['popularity:desc'],
            'newest' => ['created_at:desc'],
            'price_asc' => ['price:asc'],
            'price_desc' => ['price:desc'],
            'discount' => ['discount_percent:desc'],
            'featured' => ['featured_rank:desc', 'popularity:desc'],
            'name' => ['name:asc'],
            default => [],
        };

        // Hybrid (keyword + semantic) only in "hybrid" mode and for relevance ordering; explicit sorts stay keyword-based.
        $hybrid = SearchSettings::hybridEverywhere() && $sort === 'relevance';

        $run = function (bool $useHybrid) use ($query, $meiliFilters, $sortRule, $perPage) {
            return Product::search($query, function ($index, string $q, array $options) use ($meiliFilters, $sortRule, $useHybrid) {
                if ($meiliFilters) {
                    $options['filter'] = implode(' AND ', $meiliFilters);
                }
                if ($sortRule) {
                    $options['sort'] = $sortRule;
                }
                if ($useHybrid) {
                    $options['hybrid'] = ['embedder' => SearchSettings::EMBEDDER, 'semanticRatio' => SearchSettings::semanticRatio()];
                    // Semantic search always finds "something"; drop weak matches.
                    $options['rankingScoreThreshold'] = SearchSettings::semanticMinScore();
                }
                $options['facets'] = ['category_ids', 'brand', 'unit', 'on_sale', 'in_stock', 'price'];
                $options['attributesToRetrieve'] = ['id', 'name'];   // the rest comes from MySQL
                $options['attributesToHighlight'] = ['name'];
                $options['highlightPreTag'] = '[[';
                $options['highlightPostTag'] = ']]';

                $response = $index->search($q, $options);
                $this->readFacets($response->getFacetDistribution() ?? [], $response->getFacetStats() ?? []);
                foreach ($response->getHits() as $hit) {
                    if (isset($hit['_formatted']['name'])) {
                        $this->highlights[$hit['id']] = $this->highlightHtml($hit['_formatted']['name'], $hit['name'] ?? '');
                    }
                }

                return $response;
            })->query(fn (Builder $b) => $b->visible()->with(['images', 'unit', 'inventory', 'category']))
                ->paginate($perPage)->withQueryString();
        };

        try {
            $result = $run($hybrid);
            $this->semanticUsed = $hybrid;
        } catch (Throwable $e) {
            if (! $hybrid) {
                throw $e;
            }
            // Embedder still downloading/indexing, or misconfigured: keyword search still works.
            Log::info('Hybrid search unavailable, using keyword search', ['error' => $e->getMessage()]);
            $this->highlights = [];
            $result = $run(false);
            $this->semanticUsed = false;
        }

        $this->engineUsed = 'meilisearch';

        return $result;
    }

    private function readFacets(array $distribution, array $stats): void
    {
        $this->categoryCounts = array_map('intval', $distribution['category_ids'] ?? []);
        $this->facets = [
            'brand' => array_map('intval', $distribution['brand'] ?? []),
            'unit' => array_map('intval', $distribution['unit'] ?? []),
            'on_sale' => (int) ($distribution['on_sale']['true'] ?? 0),
            'in_stock' => (int) ($distribution['in_stock']['true'] ?? 0),
        ];
        arsort($this->facets['brand']);
        arsort($this->facets['unit']);
        $this->priceStats = [
            'min' => isset($stats['price']['min']) ? (int) $stats['price']['min'] : null,
            'max' => isset($stats['price']['max']) ? (int) $stats['price']['max'] : null,
        ];
    }

    private function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    /** Escape the name, then turn Meilisearch's [[…]] markers into <mark> tags. */
    private function highlightHtml(?string $formatted, string $fallback): string
    {
        return str_replace(['[[', ']]'], ['<mark>', '</mark>'], e($formatted ?? $fallback));
    }

    // ── MySQL fallback ────────────────────────────────────────

    private function databaseQuery(string $query, array $filters): Builder
    {
        $builder = Product::query()->visible()->with(['images', 'unit', 'inventory', 'category']);

        if ($query !== '') {
            $synonyms = SearchSynonym::map();
            $lowerQuery = Str::lower($query);

            // Multi-word synonyms (e.g. "mafuta ya kupikia" ↔ "cooking oil") match on the whole phrase first.
            $phraseAlternatives = $synonyms[$lowerQuery] ?? [];
            $stop = array_map('mb_strtolower', (array) SearchSettings::get('stop_words'));
            $tokens = $phraseAlternatives ? [] : array_values(array_diff(array_filter(preg_split('/\s+/', $lowerQuery)), $stop));
            $compact = preg_replace('/[^a-z0-9]/', '', $lowerQuery);

            $builder->where(function (Builder $outer) use ($lowerQuery, $phraseAlternatives, $tokens, $synonyms, $compact) {
                $outer->where(fn (Builder $q) => $this->matchAny($q, array_merge([$lowerQuery], $phraseAlternatives)));

                if ($tokens) {
                    $outer->orWhere(function (Builder $all) use ($tokens, $synonyms) {
                        foreach ($tokens as $token) {
                            $all->where(fn (Builder $q) => $this->matchAny($q, array_merge([$token], $synonyms[$token] ?? [])));
                        }
                    });
                }

                if (strlen($compact) >= 3) {
                    $outer->orWhereRaw("REPLACE(REPLACE(REPLACE(LOWER(name), '-', ''), ' ', ''), '.', '') LIKE ?", ['%'.$compact.'%']);
                }
            });
        }

        if ($cat = $filters['category'] ?? null) {
            $builder->whereIn('category_id', $cat->selfAndChildIds());
        }
        if (isset($filters['min_price'])) {
            $builder->where('price', '>=', (int) $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $builder->where('price', '<=', (int) $filters['max_price']);
        }
        if (! empty($filters['in_stock'])) {
            $builder->inStock();
        }
        if (! empty($filters['on_sale'])) {
            $builder->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price');
        }
        if (! empty($filters['brand'])) {
            $builder->where('brand', $filters['brand']);
        }
        if (! empty($filters['unit'])) {
            $builder->whereHas('unit', fn (Builder $u) => $u->where('code', $filters['unit']));
        }

        return $builder;
    }

    /** Facet counts and price range for the MySQL path (same shape as Meilisearch's). */
    private function databaseFacets(Builder $builder): void
    {
        try {
            $base = $builder->toBase()->cloneWithout(['columns', 'orders', 'limit', 'offset'])->cloneWithoutBindings(['select', 'order']);

            $this->facets['brand'] = (clone $base)->whereNotNull('brand')->where('brand', '!=', '')
                ->groupBy('brand')->orderByRaw('COUNT(*) DESC')->limit(30)
                ->selectRaw('brand, COUNT(*) c')->pluck('c', 'brand')->map(fn ($v) => (int) $v)->all();
            $byUnit = (clone $base)->whereNotNull('unit_id')->groupBy('unit_id')
                ->selectRaw('unit_id, COUNT(*) c')->pluck('c', 'unit_id');
            $codes = \App\Models\Unit::whereIn('id', $byUnit->keys())->pluck('code', 'id');
            $this->facets['unit'] = $byUnit->mapWithKeys(fn ($c, $id) => [$codes[$id] ?? '?' => (int) $c])->sortDesc()->all();
            $this->facets['on_sale'] = (int) (clone $base)->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price')->count();
            $stats = (clone $base)->selectRaw('MIN(price) mn, MAX(price) mx')->first();
            $this->priceStats = ['min' => $stats?->mn !== null ? (int) $stats->mn : null, 'max' => $stats?->mx !== null ? (int) $stats->mx : null];
        } catch (Throwable $e) {
            Log::info('Search facet counts failed', ['error' => $e->getMessage()]);
        }
    }

    /** OR-match a set of terms across the searchable columns. */
    private function matchAny(Builder $q, array $terms): void
    {
        foreach (array_unique($terms) as $term) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $q->orWhere('name', 'like', $like)
                ->orWhere('name_sw', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('barcode', 'like', $like)
                ->orWhere('brand', 'like', $like)
                ->orWhere('tags', 'like', $like)
                ->orWhere('pack_size', 'like', $like)
                ->orWhere('short_description', 'like', $like)
                ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $like)->orWhere('name_sw', 'like', $like));
        }
    }

    private function applySort(Builder $builder, string $sort): Builder
    {
        $sold = fn (Builder $b) => $b->withSum(
            ['orderItems as paid_units_sold' => fn (Builder $q) => $q->whereHas('order', fn (Builder $o) => $o->where('payment_status', 'paid'))],
            'quantity'
        );

        return match ($sort) {
            'best_selling', 'popular' => $sold($builder)->orderByDesc('paid_units_sold')->orderByDesc('is_featured')->orderByDesc('id'),
            'newest' => $builder->latest('created_at')->orderByDesc('id'),
            'price_asc' => $builder->orderBy('price')->orderBy('id'),
            'price_desc' => $builder->orderByDesc('price')->orderBy('id'),
            'discount' => $builder->orderByRaw('CASE WHEN compare_at_price > price THEN (compare_at_price - price) / compare_at_price ELSE 0 END DESC')->orderBy('id'),
            'featured' => $builder->orderByDesc('is_featured')->latest('published_at')->orderByDesc('id'),
            'name' => $builder->orderBy('name'),
            default => $builder->orderByDesc('is_featured')->latest('published_at')->orderByDesc('id'),
        };
    }
}

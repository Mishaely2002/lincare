<?php

namespace App\Services;

use App\Models\SearchSynonym;
use App\Models\Setting;

class SearchSettings
{
    public const SETTING_KEY = 'search_engine';

    public const EMBEDDER = 'default';

    public const SEARCHABLE = [
        'name' => 'Product name (English)',
        'name_sw' => 'Product name (Swahili)',
        'compact_name' => 'Name without spaces/hyphens (e.g. “cocacola”)',
        'brand' => 'Brand',
        'tags' => 'Search tags',
        'sku' => 'SKU',
        'barcode' => 'Barcode',
        'category' => 'Category (English)',
        'category_sw' => 'Category (Swahili)',
        'parent_category' => 'Parent category',
        'pack_size' => 'Pack size / weight',
        'unit' => 'Unit',
        'short_description' => 'Short description',
        'description' => 'Full description',
    ];

    public const FILTERABLE = ['id', 'category_ids', 'price', 'in_stock', 'is_featured', 'on_sale', 'discount_percent', 'brand', 'unit'];

    public const SORTABLE = ['price', 'created_at', 'name', 'sales_count', 'popularity', 'discount_percent', 'featured_rank'];

    public const BOOSTS = [
        'boost_in_stock' => ['stock_rank:desc', 'Show products in stock before out-of-stock ones'],
        'boost_popular' => ['popularity:desc', 'Prefer best-selling / most clicked products'],
        'boost_on_sale' => ['discount_percent:desc', 'Prefer products on offer'],
        'boost_featured' => ['featured_rank:desc', 'Prefer featured products'],
    ];

    public const MODELS = [
        'BAAI/bge-small-en-v1.5' => 'BGE small (English, fast, ~130 MB)',
        'sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2' => 'MiniLM multilingual (50+ languages, ~470 MB)',
    ];

    public const DEFAULTS = [
        'searchable_attributes' => [
            'name', 'name_sw', 'compact_name', 'brand', 'tags', 'sku', 'barcode',
            'category', 'category_sw', 'parent_category', 'pack_size', 'unit', 'short_description', 'description',
        ],
        'stop_words' => ['the', 'a', 'an', 'of', 'for', 'and', 'with', 'ya', 'wa', 'za', 'la', 'na', 'kwa'],
        'typo_enabled' => true,
        'typo_one' => 4,
        'typo_two' => 8,
        'boost_in_stock' => true,
        'boost_popular' => true,
        'boost_on_sale' => false,
        'boost_featured' => true,
        'semantic_enabled' => false,
        'semantic_mode' => 'rescue',
        'semantic_ratio' => 0.4,
        'semantic_min_score' => 0.80,
        'embedder_model' => 'BAAI/bge-small-en-v1.5',
        'max_total_hits' => 5000,
        'search_cutoff_ms' => 150,
    ];

    public static function all(): array
    {
        $stored = Setting::get(self::SETTING_KEY);

        return array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    public static function save(array $values): void
    {
        $clean = array_intersect_key($values, self::DEFAULTS);
        Setting::put([self::SETTING_KEY => array_merge(self::all(), $clean)]);
    }

    public static function semanticEnabled(): bool
    {
        return (bool) self::get('semantic_enabled');
    }

    public static function semanticRatio(): float
    {
        return max(0.0, min(1.0, (float) self::get('semantic_ratio')));
    }

    public static function hybridEverywhere(): bool
    {
        return self::semanticEnabled() && self::get('semantic_mode') === 'hybrid';
    }

    public static function semanticMinScore(): float
    {
        return max(0.0, min(1.0, (float) self::get('semantic_min_score')));
    }

    public static function rankingRules(): array
    {
        $s = self::all();
        $rules = ['words', 'typo', 'proximity', 'attribute', 'sort', 'exactness'];
        foreach (self::BOOSTS as $key => [$rule]) {
            if (! empty($s[$key])) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }

    public static function indexSettings(bool $embedderExists = false): array
    {
        $s = self::all();

        $searchable = array_values(array_filter(
            (array) $s['searchable_attributes'],
            fn ($a) => array_key_exists($a, self::SEARCHABLE)
        )) ?: self::DEFAULTS['searchable_attributes'];

        $settings = [
            'searchableAttributes' => $searchable,
            'displayedAttributes' => ['id', 'name', 'name_sw', 'brand', 'sku'],
            'filterableAttributes' => self::FILTERABLE,
            'sortableAttributes' => self::SORTABLE,
            'rankingRules' => self::rankingRules(),
            'distinctAttribute' => 'sku',
            'stopWords' => array_values(array_unique(array_filter(array_map(
                fn ($w) => mb_strtolower(trim((string) $w)), (array) $s['stop_words']
            )))),
            'synonyms' => (object) SearchSynonym::map(),
            'typoTolerance' => [
                'enabled' => (bool) $s['typo_enabled'],
                'minWordSizeForTypos' => [
                    'oneTypo' => max(1, min(10, (int) $s['typo_one'])),
                    'twoTypos' => max((int) $s['typo_one'] + 1, min(20, (int) $s['typo_two'])),
                ],
                'disableOnAttributes' => ['sku', 'barcode'],
                'disableOnNumbers' => true,
            ],
            'proximityPrecision' => 'byAttribute',
            'searchCutoffMs' => max(50, min(2000, (int) $s['search_cutoff_ms'])),
            'faceting' => ['maxValuesPerFacet' => 100, 'sortFacetValuesBy' => ['*' => 'count']],
            'pagination' => ['maxTotalHits' => max(100, min(20000, (int) $s['max_total_hits']))],
        ];

        if ($s['semantic_enabled']) {
            $settings['embedders'] = [self::EMBEDDER => [
                'source' => 'huggingFace',
                'model' => array_key_exists($s['embedder_model'], self::MODELS) ? $s['embedder_model'] : self::DEFAULTS['embedder_model'],
                'documentTemplate' => '{{doc.name}}{% if doc.name_sw %} ({{doc.name_sw}}){% endif %}'
                    .'{% if doc.brand %} by {{doc.brand}}{% endif %}{% if doc.category %}, {{doc.category}}{% endif %}'
                    .'{% if doc.pack_size %}, {{doc.pack_size}}{% endif %}. {{doc.short_description}}',
                'documentTemplateMaxBytes' => 400,
            ]];
        } elseif ($embedderExists) {
            $settings['embedders'] = [self::EMBEDDER => null];
        }

        return $settings;
    }
}

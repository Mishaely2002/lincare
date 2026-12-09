<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aggregated, anonymous search analytics: what customers search for, which
 * searches find nothing, and which searches lead to a product view or an
 * add-to-cart. Counters only; no user ids, IPs or sessions are stored.
 */
class SearchAnalytics
{
    /** Session key used to count a search → product click once per session. */
    private const CLICK_SESSION = 'search.clicked';

    public static function normalize(?string $query): ?string
    {
        $term = Str::limit(Str::lower(trim(preg_replace('/\s+/', ' ', (string) $query))), 100, '');

        return mb_strlen($term) >= 2 ? $term : null;
    }

    public static function recordSearch(string $query, int $results): void
    {
        if (! $term = self::normalize($query)) {
            return;
        }

        $zero = $results === 0 ? 1 : 0;
        $now = now();

        DB::table('search_terms')->upsert(
            [['term' => $term, 'searches' => 1, 'zero_result_searches' => $zero, 'last_result_count' => $results,
                'last_searched_at' => $now, 'created_at' => $now, 'updated_at' => $now]],
            ['term'],
            [
                'searches' => DB::raw('searches + 1'),
                'zero_result_searches' => DB::raw('zero_result_searches + '.$zero),
                'last_result_count' => $results,
                'last_searched_at' => $now,
                'updated_at' => $now,
            ],
        );

        self::bumpDaily($term, 0, ['searches' => 1, 'zero_results' => $zero]);
    }

    /** A customer opened a product from search results (counted once per term + product per session). */
    public static function recordClick(?string $query, int $productId): void
    {
        if (! $term = self::normalize($query)) {
            return;
        }

        $key = md5($term.'|'.$productId);
        if (session()->isStarted()) {
            $seen = session(self::CLICK_SESSION, []);
            if (in_array($key, $seen, true)) {
                return;
            }
            session([self::CLICK_SESSION => array_slice(array_merge($seen, [$key]), -100)]);
        }

        self::bumpTerm($term, 'clicks');
        self::bumpDaily($term, 0, ['clicks' => 1]);
        self::bumpDaily($term, $productId, ['clicks' => 1]);
    }

    /** A product found through search was added to the cart. */
    public static function recordCartAdd(?string $query, int $productId): void
    {
        if (! $term = self::normalize($query)) {
            return;
        }

        self::bumpTerm($term, 'cart_adds');
        self::bumpDaily($term, 0, ['cart_adds' => 1]);
        self::bumpDaily($term, $productId, ['cart_adds' => 1]);
    }

    /**
     * Most searched terms that currently find products (for "Popular searches").
     *
     * @return list<string>
     */
    public static function popularTerms(int $limit = 6, int $days = 30): array
    {
        return DB::table('search_terms')
            ->where('last_result_count', '>', 0)
            ->where('last_searched_at', '>=', now()->subDays($days))
            ->orderByDesc('searches')->orderByDesc('clicks')
            ->limit($limit)->pluck('term')->all();
    }

    /**
     * Search-driven engagement per product over a period (clicks + 3 × cart adds).
     *
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    public static function engagement(array $productIds, int $days = 90): array
    {
        if (! $productIds) {
            return [];
        }

        return DB::table('search_daily_stats')
            ->whereIn('product_id', $productIds)
            ->where('date', '>=', now()->subDays($days)->toDateString())
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(clicks) + 3 * SUM(cart_adds) AS score')
            ->pluck('score', 'product_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Headline numbers for a period.
     *
     * @return array{searches: int, zero: int, clicks: int, cart_adds: int, terms: int, ctr: float, cart_rate: float, zero_rate: float}
     */
    public static function summary(int $days = 30): array
    {
        $row = DB::table('search_daily_stats')->where('product_id', 0)
            ->where('date', '>=', now()->subDays($days - 1)->toDateString())
            ->selectRaw('COALESCE(SUM(searches),0) s, COALESCE(SUM(zero_results),0) z, COALESCE(SUM(clicks),0) c, COALESCE(SUM(cart_adds),0) a, COUNT(DISTINCT term) t')
            ->first();

        $s = (int) $row->s;

        return [
            'searches' => $s,
            'zero' => (int) $row->z,
            'clicks' => (int) $row->c,
            'cart_adds' => (int) $row->a,
            'terms' => (int) $row->t,
            'ctr' => $s ? round($row->c / $s * 100, 1) : 0.0,
            'cart_rate' => $s ? round($row->a / $s * 100, 1) : 0.0,
            'zero_rate' => $s ? round($row->z / $s * 100, 1) : 0.0,
        ];
    }

    /**
     * Daily series for charts.
     *
     * @return array{labels: list<string>, searches: list<int>, zero: list<int>, clicks: list<int>, cart_adds: list<int>}
     */
    public static function daily(int $days = 30): array
    {
        $rows = DB::table('search_daily_stats')->where('product_id', 0)
            ->where('date', '>=', now()->subDays($days - 1)->toDateString())
            ->groupBy('date')
            ->selectRaw('date, SUM(searches) s, SUM(zero_results) z, SUM(clicks) c, SUM(cart_adds) a')
            ->get()->keyBy(fn ($r) => substr((string) $r->date, 0, 10));

        $out = ['labels' => [], 'searches' => [], 'zero' => [], 'clicks' => [], 'cart_adds' => []];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $r = $rows[$date] ?? null;
            $out['labels'][] = now()->subDays($i)->format('d M');
            $out['searches'][] = (int) ($r->s ?? 0);
            $out['zero'][] = (int) ($r->z ?? 0);
            $out['clicks'][] = (int) ($r->c ?? 0);
            $out['cart_adds'][] = (int) ($r->a ?? 0);
        }

        return $out;
    }

    /**
     * Products most often opened / added to cart from search.
     *
     * @return list<array{product_id: int, clicks: int, cart_adds: int}>
     */
    public static function topProducts(int $limit = 10, int $days = 30): array
    {
        return DB::table('search_daily_stats')->where('product_id', '>', 0)
            ->where('date', '>=', now()->subDays($days - 1)->toDateString())
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(clicks) clicks, SUM(cart_adds) cart_adds')
            ->orderByDesc('clicks')->orderByDesc('cart_adds')
            ->limit($limit)->get()
            ->map(fn ($r) => ['product_id' => (int) $r->product_id, 'clicks' => (int) $r->clicks, 'cart_adds' => (int) $r->cart_adds])
            ->all();
    }

    /** Terms with the strongest growth: last 7 days vs the 7 days before. */
    public static function trending(int $limit = 8): array
    {
        $recent = now()->subDays(6)->toDateString();
        $previous = now()->subDays(13)->toDateString();

        $perTerm = DB::table('search_daily_stats')->where('product_id', 0)
            ->where('date', '>=', $previous)
            ->groupBy('term')
            ->selectRaw('term, SUM(CASE WHEN date >= ? THEN searches ELSE 0 END) AS recent, SUM(CASE WHEN date < ? THEN searches ELSE 0 END) AS previous', [$recent, $recent]);

        return DB::query()->fromSub($perTerm, 't')
            ->whereColumn('recent', '>', 'previous')
            ->orderByRaw('(recent - previous) DESC')
            ->limit($limit)->get()
            ->map(fn ($r) => ['term' => $r->term, 'recent' => (int) $r->recent, 'previous' => (int) $r->previous])
            ->all();
    }

    private static function bumpTerm(string $term, string $column): void
    {
        $now = now();
        DB::table('search_terms')->upsert(
            [['term' => $term, $column => 1, 'created_at' => $now, 'updated_at' => $now]],
            ['term'],
            [$column => DB::raw($column.' + 1'), 'updated_at' => $now],
        );
    }

    /** @param array<string, int> $increments */
    private static function bumpDaily(string $term, int $productId, array $increments): void
    {
        $now = now();
        $row = ['date' => $now->toDateString(), 'term' => $term, 'product_id' => $productId, 'created_at' => $now, 'updated_at' => $now];
        $update = ['updated_at' => $now];
        foreach ($increments as $column => $by) {
            $row[$column] = $by;
            $update[$column] = DB::raw("{$column} + ".(int) $by);
        }

        DB::table('search_daily_stats')->upsert([$row], ['date', 'term', 'product_id'], $update);
    }
}

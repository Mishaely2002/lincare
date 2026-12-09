<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Date ranges for the admin dashboard period selector. */
final class DashboardPeriod
{
    public const OPTIONS = [
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'last_30_days' => 'Last 30 days',
        'this_year' => 'This year',
    ];

    /** @return array{key:string, label:string, start:CarbonImmutable, end:CarbonImmutable, prevStart:CarbonImmutable, prevEnd:CarbonImmutable, range:string} */
    public static function resolve(?array $filters): array
    {
        $key = $filters['period'] ?? 'this_month';
        $key = array_key_exists($key, self::OPTIONS) ? $key : 'this_month';
        $now = CarbonImmutable::now();

        [$start, $end] = match ($key) {
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'last_30_days' => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            'this_year' => [$now->startOfYear(), $now->endOfYear()],
            default => [$now->startOfMonth(), $now->endOfMonth()],
        };

        // Previous period of the same length, for the "+12.5%" comparisons.
        [$prevStart, $prevEnd] = match ($key) {
            'this_month', 'last_month' => [$start->subMonthNoOverflow()->startOfMonth(), $start->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$start->subYear()->startOfYear(), $start->subYear()->endOfYear()],
            default => [$start->subDays(30), $start->subSecond()],
        };

        return [
            'key' => $key,
            'label' => self::OPTIONS[$key],
            'start' => $start, 'end' => $end, 'prevStart' => $prevStart, 'prevEnd' => $prevEnd,
            'range' => $start->format('M j').' – '.$end->format('M j, Y'),
        ];
    }

    /** "+12.5%" style change; null when there is nothing to compare with. */
    public static function change(float $current, float $previous): ?float
    {
        if ($previous <= 0) {
            return $current > 0 ? null : 0.0;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}

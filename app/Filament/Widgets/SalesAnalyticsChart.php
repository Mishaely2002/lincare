<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Support\DashboardPeriod;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** Verified sales for the selected period vs the previous period, bucketed by week (or month for a year). */
class SalesAnalyticsChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = -9;

    protected ?string $heading = 'Sales Analytics';

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 2];

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('orders.view');
    }

    public function getDescription(): ?string
    {
        $p = DashboardPeriod::resolve($this->pageFilters);

        return $p['label'].' vs previous period · verified ClickPesa payments (TSh)';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $p = DashboardPeriod::resolve($this->pageFilters);
        $byMonth = $p['key'] === 'this_year';

        [$labels, $current] = $this->buckets($p['start'], $p['end'], $byMonth);
        [, $previous] = $this->buckets($p['prevStart'], $p['prevEnd'], $byMonth, count($labels));

        return [
            'datasets' => [
                ['label' => $p['label'], 'data' => $current, 'backgroundColor' => '#0A1AA8', 'borderRadius' => 6, 'maxBarThickness' => 28],
                ['label' => 'Previous period', 'data' => $previous, 'backgroundColor' => '#A9B8FF', 'borderRadius' => 6, 'maxBarThickness' => 28],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'top', 'align' => 'end', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8]]],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['beginAtZero' => true, 'grid' => ['color' => 'rgba(8,8,90,0.06)']],
            ],
        ];
    }

    /** @return array{0: list<string>, 1: list<int>} */
    private function buckets(CarbonImmutable $start, CarbonImmutable $end, bool $byMonth, ?int $count = null): array
    {
        $labels = [];
        $values = [];
        $cursor = $start;
        $i = 1;

        while ($cursor->lte($end) && ($count === null || count($values) < $count)) {
            $bucketEnd = ($byMonth ? $cursor->endOfMonth() : $cursor->addDays(6)->endOfDay())->min($end);
            $labels[] = $byMonth ? $cursor->format('M') : 'Week '.$i++;
            $values[] = (int) Order::whereIn('payment_status', ['paid', 'refunded'])->whereBetween('paid_at', [$cursor, $bucketEnd])->sum('total');
            $cursor = $bucketEnd->addSecond()->startOfDay();
        }

        while ($count !== null && count($values) < $count) {
            $values[] = 0;
        }

        return [$labels, $values];
    }
}

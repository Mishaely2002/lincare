<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use App\Models\Product;
use App\Support\DashboardPeriod;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\DB;

/**
 * Share of paid sales by top-level category for the period. Before any sales
 * exist it shows how the published catalogue is spread across categories.
 */
class TopCategoriesChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = -8;

    protected ?string $heading = 'Top Categories';

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    private const COLORS = ['#0A1AA8', '#E80909', '#2B4BFF', '#FF6B6B', '#6F86FF', '#B9C3D6'];

    private bool $bySales = true;

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('orders.view') || $user?->can('products.view'));
    }

    public function getDescription(): ?string
    {
        $this->getCachedData();

        return $this->bySales ? 'Share of paid sales · '.DashboardPeriod::resolve($this->pageFilters)['label'] : 'No paid sales yet · share of published products';
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $p = DashboardPeriod::resolve($this->pageFilters);

        // Revenue per top-level category (sub-categories roll up to their parent).
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories as c', 'c.id', '=', 'products.category_id')
            ->whereIn('orders.payment_status', ['paid'])
            ->whereBetween('orders.paid_at', [$p['start'], $p['end']])
            ->groupBy(DB::raw('COALESCE(c.parent_id, c.id)'))
            ->selectRaw('COALESCE(c.parent_id, c.id) AS cat, SUM(order_items.line_total) AS v')
            ->pluck('v', 'cat');

        if ($rows->sum() <= 0) {
            $this->bySales = false;
            $rows = Product::query()->where('products.status', 'published')
                ->join('categories as c', 'c.id', '=', 'products.category_id')
                ->groupBy(DB::raw('COALESCE(c.parent_id, c.id)'))
                ->selectRaw('COALESCE(c.parent_id, c.id) AS cat, COUNT(*) AS v')
                ->pluck('v', 'cat');
        }

        $total = max(1, (float) $rows->sum());
        $names = Category::whereIn('id', $rows->keys())->pluck('name', 'id');
        $sorted = $rows->sortDesc();
        $top = $sorted->take(5);
        $other = $sorted->slice(5)->sum();

        $labels = $top->keys()->map(fn ($id) => ($names[$id] ?? 'Other').' ('.round($top[$id] / $total * 100, 1).'%)')->all();
        $data = $top->values()->map(fn ($v) => (float) $v)->all();
        if ($other > 0) {
            $labels[] = 'Others ('.round($other / $total * 100, 1).'%)';
            $data[] = (float) $other;
        }

        return [
            'datasets' => [[
                'data' => $data,
                'backgroundColor' => array_slice(self::COLORS, 0, count($data)),
                'borderWidth' => 2,
                'borderColor' => '#ffffff',
            ]],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'cutout' => '62%',
            'plugins' => ['legend' => ['position' => 'bottom', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8, 'font' => ['size' => 11]]]],
            'scales' => ['x' => ['display' => false], 'y' => ['display' => false]],
        ];
    }
}

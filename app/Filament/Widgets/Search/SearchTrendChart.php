<?php

namespace App\Filament\Widgets\Search;

use App\Services\SearchAnalytics;
use Filament\Widgets\ChartWidget;

/** Daily searches, searches with no results, clicks and add-to-carts (Admin → Search engine → Analytics). */
class SearchTrendChart extends ChartWidget
{
    public int $days = 30;

    protected ?string $heading = 'Search trend';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('search.manage');
    }

    public function getDescription(): ?string
    {
        return "Last {$this->days} days · searches vs. searches that found nothing, product clicks and add-to-carts from search";
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $d = SearchAnalytics::daily($this->days);

        return [
            'labels' => $d['labels'],
            'datasets' => [
                ['label' => 'Searches', 'data' => $d['searches'], 'borderColor' => '#0500FE', 'backgroundColor' => 'rgba(5,0,254,.08)', 'fill' => true, 'tension' => .3],
                ['label' => 'No results', 'data' => $d['zero'], 'borderColor' => '#E80909', 'backgroundColor' => 'transparent', 'tension' => .3],
                ['label' => 'Product clicks', 'data' => $d['clicks'], 'borderColor' => '#0E9F6E', 'backgroundColor' => 'transparent', 'tension' => .3],
                ['label' => 'Added to cart', 'data' => $d['cart_adds'], 'borderColor' => '#F59E0B', 'backgroundColor' => 'transparent', 'tension' => .3],
            ],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}

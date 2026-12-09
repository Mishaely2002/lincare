<?php

namespace App\Filament\Widgets;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ServiceRequest;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CatalogueStats extends StatsOverviewWidget
{
    protected static ?int $sort = -3;

    protected ?string $heading = 'Catalogue health';

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $published = Product::where('status', 'published')->count();
        $drafts = Product::where('status', 'draft')->count();
        $out = Inventory::whereRaw('quantity_on_hand <= quantity_reserved')
            ->whereHas('product', fn ($query) => $query->where('status', 'published'))->count();
        $low = Inventory::whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold')
            ->whereRaw('quantity_on_hand > quantity_reserved')
            ->whereHas('product', fn ($query) => $query->where('status', 'published'))->count();

        $stats = [
            Stat::make('Published products', number_format($published))->description($drafts.' in draft'),
            Stat::make('Out of stock', number_format($out))->description('Published, nothing available')
                ->color($out ? 'danger' : 'success'),
            Stat::make('Low stock', number_format($low))->description('At or below alert level')
                ->color($low ? 'warning' : 'success'),
        ];

        $search = \App\Services\SearchHealth::status();
        $stats[] = Stat::make('Search engine', $search['online'] ? 'Online' : 'Offline')
            ->description($search['message'])
            ->color($search['online'] && $search['indexed'] === $search['expected'] ? 'success' : 'danger');

        if (auth()->user()?->can('service_requests.manage')) {
            $stats[] = Stat::make('New service requests', ServiceRequest::where('status', 'new')->count())
                ->description('Awaiting follow-up');
        }

        return $stats;
    }
}

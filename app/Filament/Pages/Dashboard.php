<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\CatalogueStats;
use App\Filament\Widgets\DashboardKpis;
use App\Filament\Widgets\LowStockTable;
use App\Filament\Widgets\OrdersStats;
use App\Filament\Widgets\ProductsShowcase;
use App\Filament\Widgets\QuickActions;
use App\Filament\Widgets\RecentInquiries;
use App\Filament\Widgets\RecentOrders;
use App\Filament\Widgets\SalesAnalyticsChart;
use App\Filament\Widgets\TopCategoriesChart;
use App\Support\DashboardPeriod;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFilters;
use Filament\Support\Icons\Heroicon;

/** "Admin Dashboard" layout: KPIs → analytics → recent orders + quick actions → products → work queues. */
class Dashboard extends BaseDashboard
{
    use HasFilters;

    protected static ?string $title = 'Admin Dashboard';

    public function getSubheading(): ?string
    {
        return 'Welcome back, manage your Lin Care Supermarket efficiently!';
    }

    protected function getHeaderActions(): array
    {
        $period = DashboardPeriod::resolve($this->filters);

        return [
            ActionGroup::make(collect(DashboardPeriod::OPTIONS)->map(fn ($label, $key) => Action::make('period_'.$key)
                ->label($label)
                ->icon($period['key'] === $key ? Heroicon::Check : null)
                ->action(function () use ($key) {
                    $this->filters = ['period' => $key];
                    $this->updatedFilters();
                }))->values()->all())
                ->label($period['range'])
                ->icon(Heroicon::OutlinedCalendarDays)
                ->button()
                ->color('gray')
                ->extraAttributes(['class' => 'lc-period-btn']),
        ];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 3];
    }

    public function getWidgets(): array
    {
        return [
            \App\Filament\Widgets\MarketBossOverview::class,
            \App\Filament\Widgets\CustomerCareDesk::class,
            DashboardKpis::class,
            SalesAnalyticsChart::class,
            TopCategoriesChart::class,
            RecentOrders::class,
            QuickActions::class,
            ProductsShowcase::class,
            OrdersStats::class,
            CatalogueStats::class,
            LowStockTable::class,
            RecentInquiries::class,
        ];
    }
}

<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Inventories\InventoryResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\User;
use App\Support\Access;
use App\Support\DashboardPeriod;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Total sales · total orders · total customers · low stock (with period comparison). */
class DashboardKpis extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected function getColumns(): int|array
    {
        return ['default' => 1, 'sm' => 2, 'xl' => 4];
    }

    protected function getStats(): array
    {
        $p = DashboardPeriod::resolve($this->pageFilters);
        $user = auth()->user();

        // Sales = verified ClickPesa payments only (never unpaid or cancelled-unpaid orders).
        $sales = fn ($from, $to) => (int) Order::whereIn('payment_status', ['paid', 'refunded'])->whereBetween('paid_at', [$from, $to])->sum('total')
            - (int) \App\Models\Refund::where('status', 'completed')->whereBetween('completed_at', [$from, $to])->sum('amount');
        $orders = fn ($from, $to) => Order::whereBetween('created_at', [$from, $to])->where(fn ($query) => $query->where('status', '!=', 'cancelled')->orWhereNotNull('paid_at'))->count();
        $customers = fn ($to) => User::role(Access::CUSTOMER)->where('created_at', '<=', $to)->count();

        $salesNow = $sales($p['start'], $p['end']);
        $ordersNow = $orders($p['start'], $p['end']);
        $customersNow = $customers($p['end']);
        $low = Inventory::whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold')
            ->whereHas('product', fn ($query) => $query->where('status', 'published'))->count();

        $stats = [];

        if ($user?->can('orders.view')) {
            $stats[] = $this->kpi(Stat::make('Total Sales', 'TSh '.number_format($salesNow)), DashboardPeriod::change($salesNow, $sales($p['prevStart'], $p['prevEnd'])))
                ->icon('heroicon-o-shopping-cart')->extraAttributes(['class' => 'lc-kpi lc-kpi-blue']);
            $stats[] = $this->kpi(Stat::make('Total Orders', number_format($ordersNow)), DashboardPeriod::change($ordersNow, $orders($p['prevStart'], $p['prevEnd'])))
                ->icon('heroicon-o-shopping-bag')->url(OrderResource::getUrl('index'))->extraAttributes(['class' => 'lc-kpi lc-kpi-red']);
        }
        if ($user?->can('customers.view') || $user?->can('users.manage')) {
            $stats[] = $this->kpi(Stat::make('Total Customers', number_format($customersNow)), DashboardPeriod::change($customersNow - $customers($p['start']), $customers($p['start']) - $customers($p['prevStart'])), 'new vs previous period')
                ->icon('heroicon-o-user-group')->extraAttributes(['class' => 'lc-kpi lc-kpi-indigo']);
        }
        if ($user?->can('inventory.view')) {
            $stats[] = Stat::make('Low Stock Items', number_format($low))
                ->description($low ? 'Action Required' : 'All stock levels OK')
                ->descriptionIcon($low ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($low ? 'danger' : 'success')
                ->icon('heroicon-o-cube')
                ->url(InventoryResource::getUrl('index'))
                ->extraAttributes(['class' => 'lc-kpi lc-kpi-redsolid']);
        }

        return $stats;
    }

    private function kpi(Stat $stat, ?float $change, string $suffix = 'vs previous period'): Stat
    {
        if ($change === null) {
            return $stat->description('New this period')->color('success');
        }

        return $stat->description(($change >= 0 ? '+' : '').$change.'% '.$suffix)
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger');
    }
}

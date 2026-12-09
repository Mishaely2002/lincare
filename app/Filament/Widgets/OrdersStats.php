<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OrdersStats extends StatsOverviewWidget
{
    protected static ?int $sort = -4;

    protected ?string $heading = 'Order workflow';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('orders.view');
    }

    protected function getStats(): array
    {
        $care = Order::where('status', 'awaiting_customer_care_confirmation')->count();
        $flagged = Order::whereNotNull('flagged_at')->whereNotIn('status', ['completed', 'cancelled'])->count();
        $inProgress = Order::whereIn('status', ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'])->count();
        // Only verified payments count as revenue.
        $paidToday = Order::whereIn('payment_status', ['paid'])->whereDate('paid_at', today())->sum('total');

        return [
            Stat::make('Needs confirmation', $care)->description('Paid, awaiting Customer Care')
                ->color($care ? 'warning' : 'success')->icon('heroicon-m-clock'),
            Stat::make('Flagged issues', $flagged)->description('Open orders with a problem')
                ->color($flagged ? 'danger' : 'success')->icon('heroicon-m-flag'),
            Stat::make('In progress', $inProgress)->description('Preparing or out for delivery')
                ->color('primary')->icon('heroicon-m-truck'),
            Stat::make('Paid today', Money::format((int) $paidToday))->description('Verified ClickPesa payments')
                ->color('success')->icon('heroicon-m-banknotes'),
        ];
    }
}

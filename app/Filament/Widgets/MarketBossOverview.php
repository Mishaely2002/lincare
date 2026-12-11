<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Models\Refund;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Market Boss: completed sales, revenue (verified payments only), deliveries and financial alerts. */
class MarketBossOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -7;

    protected ?string $heading = 'Sales & finance';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('reports.view');
    }

    protected function getStats(): array
    {
        $paidToday = Order::where('payment_status', 'paid')->whereDate('paid_at', today());
        $revenueMonth = (int) Order::whereIn('payment_status', ['paid'])->where('paid_at', '>=', now()->startOfMonth())->sum('total');
        $completedToday = Order::where('status', 'completed')->whereDate('completed_at', today());
        $deliveredToday = Order::whereIn('status', ['delivered', 'completed'])->whereDate('delivered_at', today())->count();
        $refunds = Refund::where('status', 'pending');

        return [
            Stat::make('Revenue today', Money::format((int) (clone $paidToday)->sum('total')))
                ->description((clone $paidToday)->count().' verified payment(s)')->color('success')->icon('heroicon-m-banknotes'),
            Stat::make('Revenue this month', Money::format($revenueMonth))->description('Verified ClickPesa payments')
                ->color('primary')->icon('heroicon-m-chart-bar'),
            Stat::make('Completed sales today', (clone $completedToday)->count())
                ->description(Money::format((int) (clone $completedToday)->sum('total')))->color('success')->icon('heroicon-m-check-badge'),
            Stat::make('Delivered today', $deliveredToday)->description('Delivery completions')->color('primary')->icon('heroicon-m-truck'),
            Stat::make('Pending refunds', (clone $refunds)->count())->description(Money::format((int) (clone $refunds)->sum('amount')))
                ->color((clone $refunds)->exists() ? 'danger' : 'success')->icon('heroicon-m-exclamation-triangle'),
        ];
    }
}

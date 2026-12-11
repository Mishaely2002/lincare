<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\LocationConfirmations;
use App\Models\DeliveryCommunication;
use App\Models\Order;
use App\Models\User;
use App\Support\Access;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Customer Care work at a glance: locations to confirm, rider problems, new customers, payments. */
class CustomerCareDesk extends StatsOverviewWidget
{
    protected static ?int $sort = -6;

    protected ?string $heading = 'Customer Care desk';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('orders.care');
    }

    protected function getStats(): array
    {
        $locations = LocationConfirmations::queue()->count();
        $riderProblems = DeliveryCommunication::where('communication_type', 'rider_report')
            ->whereIn('communication_status', ['unreachable', 'location_unclear', 'address_changed', 'delivery_failed'])
            ->where('created_at', '>=', now()->subDay())->count();
        $customers = User::role(Access::CUSTOMER)->whereDate('created_at', today())->count();
        $payments = Order::where('status', 'awaiting_customer_care_confirmation')->count();

        return [
            Stat::make('Locations to confirm', $locations)->description('Call the customer before dispatch')
                ->color($locations ? 'warning' : 'success')->icon('heroicon-m-map-pin')
                ->url(LocationConfirmations::getUrl()),
            Stat::make('Rider problems (24 h)', $riderProblems)->description('Unreachable, unclear or changed address')
                ->color($riderProblems ? 'danger' : 'success')->icon('heroicon-m-exclamation-triangle'),
            Stat::make('Paid, awaiting confirmation', $payments)->description('Payment alerts to review')
                ->color($payments ? 'warning' : 'success')->icon('heroicon-m-banknotes'),
            Stat::make('New customers today', $customers)->description('Registrations')
                ->color('primary')->icon('heroicon-m-user-plus'),
        ];
    }
}

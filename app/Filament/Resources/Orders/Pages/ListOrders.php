<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/** Work queues: Customer Care first, then fulfilment and delivery. */
class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getTabs(): array
    {
        $count = fn (callable $scope) => (string) ($scope(Order::query())->count() ?: '');

        $care = fn (Builder $query) => $query->where('status', 'awaiting_customer_care_confirmation');
        $flagged = fn (Builder $query) => $query->whereNotNull('flagged_at')->whereNotIn('status', ['completed', 'cancelled']);
        $prep = fn (Builder $query) => $query->whereIn('status', ['confirmed', 'processing']);
        $dispatch = fn (Builder $query) => $query->where('status', 'ready_for_dispatch');
        $road = fn (Builder $query) => $query->where('status', 'out_for_delivery');
        $refunds = fn (Builder $query) => $query->whereHas('refunds', fn (Builder $r) => $r->where('status', 'pending'));

        return [
            'care' => Tab::make('Needs confirmation')->modifyQueryUsing($care)->badge($count($care))->badgeColor('warning'),
            'flagged' => Tab::make('Flagged')->modifyQueryUsing($flagged)->badge($count($flagged))->badgeColor('danger'),
            'prep' => Tab::make('To prepare')->modifyQueryUsing($prep)->badge($count($prep)),
            'dispatch' => Tab::make('Ready for dispatch')->modifyQueryUsing($dispatch)->badge($count($dispatch)),
            'road' => Tab::make('Out for delivery')->modifyQueryUsing($road)->badge($count($road)),
            'delivered' => Tab::make('Delivered / completed')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['delivered', 'completed'])),
            'unpaid' => Tab::make('Awaiting payment')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending_payment')),
            'refunds' => Tab::make('Refunds due')->modifyQueryUsing($refunds)->badge($count($refunds))->badgeColor('danger'),
            'cancelled' => Tab::make('Cancelled')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'cancelled')),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'care';
    }
}

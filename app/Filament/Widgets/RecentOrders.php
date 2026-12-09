<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentOrders extends TableWidget
{
    protected static ?int $sort = -7;

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 2];

    protected static ?string $heading = 'Recent Orders';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('orders.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Order::query()->withCount('items')->latest()->limit(6))
            ->paginated(false)
            ->heading('Recent Orders')
            ->headerActions([
                Action::make('viewAll')->label('View All')->icon(Heroicon::ArrowRight)->iconPosition('after')
                    ->link()->url(OrderResource::getUrl('index', ['tab' => 'all'])),
            ])
            ->columns([
                TextColumn::make('order_number')->label('#')->weight('bold')->color('primary'),
                TextColumn::make('customer_name')->label('Customer'),
                TextColumn::make('items_count')->label('Items')->formatStateUsing(fn ($state) => $state.' '.str('item')->plural($state)),
                TextColumn::make('total')->label('Amount')->formatStateUsing(fn ($state) => Money::format($state)),
                TextColumn::make('status')->badge()->color(fn ($state) => Order::badgeColor($state))
                    ->formatStateUsing(fn ($state) => Order::STATUSES[$state] ?? $state),
                TextColumn::make('created_at')->label('Date')->date('M j, Y'),
            ])
            ->emptyStateHeading('No orders yet')
            ->emptyStateDescription('Paid orders will appear here.')
            ->recordUrl(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record]));
    }
}

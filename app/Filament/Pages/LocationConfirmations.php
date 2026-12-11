<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\DeliveryLocationConfirmation;
use App\Models\Order;
use App\Support\Phone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Customer Care queue: active orders whose delivery location is not yet
 * confirmed. One click calls the customer (tel: link); "Open" records the result.
 */
class LocationConfirmations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Orders & delivery';

    protected static ?string $navigationLabel = 'Location confirmations';

    protected static ?string $title = 'Delivery location confirmation queue';

    protected static ?string $slug = 'location-confirmations';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('orders.care') || $user?->can('orders.manage'));
    }

    public static function queue(): Builder
    {
        return Order::query()
            ->whereNotIn('status', ['pending_payment', 'out_for_delivery', 'delivered', 'completed', 'cancelled'])
            ->where(fn (Builder $q) => $q->whereDoesntHave('locationConfirmation')
                ->orWhereHas('locationConfirmation', fn (Builder $l) => $l->where('location_confirmation_status', '!=', 'location_confirmed')));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::queue()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function getSubheading(): ?string
    {
        return 'Paid orders that cannot be dispatched until Customer Care has called the customer and confirmed where to deliver.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static::queue()->with(['locationConfirmation', 'currentGpsLocation']))
            ->defaultSort('paid_at')
            ->columns([
                TextColumn::make('order_number')->label('Order #')->weight('bold')->searchable()
                    ->description(fn (Order $r) => 'Paid '.($r->paid_at?->diffForHumans() ?? '—')),
                TextColumn::make('customer_name')->label('Customer')->searchable()
                    ->description(fn (Order $r) => $r->customer_phone),
                TextColumn::make('ward')->label('Area')->visibleFrom('md')->description(fn (Order $r) => $r->district),
                TextColumn::make('street')->label('Address given')->visibleFrom('lg')->limit(40)
                    ->description(fn (Order $r) => $r->landmark ? 'Landmark: '.$r->landmark : null),
                TextColumn::make('location_status')->label('Location')->badge()
                    ->state(fn (Order $r) => $r->locationStatus())
                    ->formatStateUsing(fn ($state) => DeliveryLocationConfirmation::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => DeliveryLocationConfirmation::badgeColor($state)),
                TextColumn::make('gps')->label('GPS')->badge()->visibleFrom('sm')
                    ->state(fn (Order $r) => $r->currentGpsLocation?->verification_status ?? 'none')
                    ->formatStateUsing(fn ($state) => $state === 'none' ? 'Not shared' : (\App\Models\DeliveryGpsLocation::STATUSES[$state] ?? $state))
                    ->color(fn ($state) => $state === 'none' ? 'gray' : \App\Models\DeliveryGpsLocation::badgeColor($state)),
                TextColumn::make('status')->label('Order')->visibleFrom('md')->badge()->color(fn ($state) => Order::badgeColor($state))
                    ->formatStateUsing(fn ($state) => Order::STATUSES[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('location')->label('Location status')
                    ->options(collect(DeliveryLocationConfirmation::STATUSES)->except('location_confirmed')->all())
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'awaiting' => $query->where(fn (Builder $q) => $q->whereDoesntHave('locationConfirmation')
                            ->orWhereHas('locationConfirmation', fn (Builder $l) => $l->where('location_confirmation_status', 'awaiting'))),
                        default => $query->whereHas('locationConfirmation', fn (Builder $l) => $l->where('location_confirmation_status', $data['value'])),
                    }),
            ])
            ->recordActions([
                Action::make('call')->label('Call')->icon(Heroicon::OutlinedPhone)->color('success')->button()
                    ->url(fn (Order $r) => Phone::tel($r->customer_phone))
                    ->visible(fn (Order $r) => Phone::tel($r->customer_phone) !== null),
                Action::make('open')->label('Record result')->icon(Heroicon::OutlinedMapPin)
                    ->url(fn (Order $r) => OrderResource::getUrl('view', ['record' => $r])),
            ])
            ->recordUrl(fn (Order $r) => OrderResource::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('All delivery locations are confirmed')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle);
    }
}

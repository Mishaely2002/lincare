<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Read-only log of ClickPesa payment attempts. Status changes only via server-side verification. */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Orders & delivery';

    protected static ?string $navigationLabel = 'Payments';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->fontFamily('mono')->copyable(),
                TextColumn::make('order.order_number')->label('Order')->searchable()
                    ->url(fn (Payment $r) => $r->order ? OrderResource::getUrl('view', ['record' => $r->order]) : null),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                TextColumn::make('status')->badge()->color(fn ($state) => Order::paymentBadgeColor($state))
                    ->formatStateUsing(fn ($state) => Payment::STATUSES[$state] ?? $state),
                TextColumn::make('provider_status')->label('ClickPesa status')->placeholder('—'),
                TextColumn::make('channel')->placeholder('—'),
                TextColumn::make('provider_payment_id')->label('ClickPesa ID')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('verified_at')->label('Verified')->dateTime('d M Y H:i')->placeholder('—'),
                TextColumn::make('created_at')->label('Started')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(Payment::STATUSES)]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPayments::route('/')];
    }
}
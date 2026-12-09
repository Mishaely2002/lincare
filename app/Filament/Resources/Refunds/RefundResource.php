<?php

namespace App\Filament\Resources\Refunds;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Refund;
use App\Support\Money;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Refunds owed/paid. Completed from the order page ("Record refund paid") with a transfer reference. */
class RefundResource extends Resource
{
    protected static ?string $model = Refund::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static string|UnitEnum|null $navigationGroup = 'Orders & delivery';

    protected static ?string $navigationLabel = 'Refunds';

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        $n = Refund::where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'requester', 'processor']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('order.order_number')->label('Order')->searchable()->weight('bold'),
                TextColumn::make('order.customer_name')->label('Customer')->description(fn (Refund $r) => $r->order?->customer_phone),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Refund::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'pending' => 'warning', 'completed' => 'success', default => 'gray' }),
                TextColumn::make('reason')->limit(60)->wrap(),
                TextColumn::make('provider_reference')->label('Proof reference')->placeholder('—'),
                TextColumn::make('processor.name')->label('Completed by')->placeholder('—')
                    ->description(fn (Refund $r) => $r->completed_at?->format('d M Y H:i')),
                TextColumn::make('created_at')->label('Recorded')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(Refund::STATUSES)->default('pending')])
            ->recordUrl(fn (Refund $r) => $r->order ? OrderResource::getUrl('view', ['record' => $r->order]) : null);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRefunds::route('/')];
    }
}
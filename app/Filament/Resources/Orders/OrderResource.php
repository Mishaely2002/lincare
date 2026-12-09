<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\CustomerCareNote;
use App\Models\Order;
use App\Models\Refund;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $navigationLabel = 'Orders';

    protected static string|UnitEnum|null $navigationGroup = 'Orders & delivery';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'order_number';

    public static function getNavigationBadge(): ?string
    {
        $n = Order::where('status', 'awaiting_customer_care_confirmation')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Paid orders awaiting Customer Care confirmation';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Status')->columnSpan(2)->columns(3)->schema([
                TextEntry::make('status')->badge()->color(fn ($state) => Order::badgeColor($state))
                    ->formatStateUsing(fn ($state) => Order::STATUSES[$state] ?? $state),
                TextEntry::make('payment_status')->label('Payment')->badge()->color(fn ($state) => Order::paymentBadgeColor($state))
                    ->formatStateUsing(fn ($state) => Order::PAYMENT_STATUSES[$state] ?? $state),
                TextEntry::make('total')->formatStateUsing(fn ($state) => Money::format($state))->weight('bold'),
                TextEntry::make('flag_reason')->label('Flagged issue')->color('danger')->columnSpanFull()
                    ->visible(fn (Order $r) => $r->flagged_at !== null),
                TextEntry::make('cancellation_requested_at')->label('Customer asked to cancel')->dateTime('d M Y H:i')->color('danger')
                    ->visible(fn (Order $r) => $r->cancellation_requested_at && $r->status !== 'cancelled'),
                TextEntry::make('cancel_reason')->label('Cancelled because')->visible(fn (Order $r) => $r->status === 'cancelled')->columnSpanFull(),
                TextEntry::make('paid_at')->label('Paid')->dateTime('d M Y H:i')->placeholder('Not paid'),
                TextEntry::make('payment_expires_at')->label('Payment window ends')->dateTime('d M Y H:i')
                    ->visible(fn (Order $r) => $r->status === 'pending_payment'),
                TextEntry::make('confirmer.name')->label('Confirmed by')->placeholder('—')
                    ->belowContent(fn (Order $r) => $r->confirmed_at?->format('d M Y H:i')),
                TextEntry::make('rider.user.name')->label('Rider')->placeholder('Not assigned')
                    ->belowContent(fn (Order $r) => $r->rider?->phone),
                TextEntry::make('stock_state')->label('Stock')->formatStateUsing(fn ($state) => ucfirst($state)),
            ]),
            Section::make('Customer & delivery')->columnSpan(1)->schema([
                TextEntry::make('customer_name')->label('Name'),
                TextEntry::make('customer_phone')->label('Phone')
                    ->url(fn (Order $r) => \App\Support\Contact::tel($r->customer_phone)),
                TextEntry::make('customer_email')->label('Email')->copyable(),
                TextEntry::make('address')->label('Address')
                    ->state(fn (Order $r) => implode("\n", $r->addressLines()))->extraAttributes(['class' => 'whitespace-pre-line']),
                TextEntry::make('delivery_instructions')->label('Instructions')->placeholder('—'),
            ]),
            Section::make('Items')->columnSpan(2)->schema([
                RepeatableEntry::make('items')->hiddenLabel()->contained(false)->table([
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Product'),
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Qty')->alignment('end'),
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Unit price')->alignment('end'),
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Line total')->alignment('end'),
                ])->schema([
                    TextEntry::make('display_name')->belowContent(fn ($record) => $record->sku),
                    TextEntry::make('quantity')->alignEnd(),
                    TextEntry::make('unit_price')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                    TextEntry::make('line_total')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                ]),
                Grid::make(3)->schema([
                    TextEntry::make('subtotal')->label('Products')->formatStateUsing(fn ($state) => Money::format($state)),
                    TextEntry::make('delivery_fee')->label('Delivery')->formatStateUsing(fn ($state) => $state ? Money::format($state) : 'Free'),
                    TextEntry::make('total')->label('Total paid / due')->formatStateUsing(fn ($state) => Money::format($state))->weight('bold'),
                ]),
            ]),
            Section::make('Customer Care notes')->columnSpan(1)->schema([
                RepeatableEntry::make('careNotes')->hiddenLabel()->placeholder('No notes yet')->schema([
                    TextEntry::make('note')->hiddenLabel()
                        ->belowContent(fn ($record) => (CustomerCareNote::TYPES[$record->type] ?? $record->type).' · '.($record->user?->name ?? 'System').' · '.$record->created_at?->format('d M H:i')),
                ]),
            ]),
            Section::make('Payments (ClickPesa)')->columnSpan(2)->collapsible()
                ->visible(fn () => auth()->user()->can('payments.view'))->schema([
                    RepeatableEntry::make('payments')->hiddenLabel()->placeholder('No payment attempts')->contained(false)->table([
                        \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Reference'),
                        \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Status'),
                        \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Amount'),
                        \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Channel'),
                        \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Verified'),
                    ])->schema([
                        TextEntry::make('reference')->fontFamily('mono')->copyable(),
                        TextEntry::make('status')->badge()->color(fn ($state) => Order::paymentBadgeColor($state))
                            ->belowContent(fn ($record) => $record->provider_status),
                        TextEntry::make('amount')->formatStateUsing(fn ($state) => Money::format($state)),
                        TextEntry::make('channel')->placeholder('—'),
                        TextEntry::make('verified_at')->dateTime('d M H:i')->placeholder('—'),
                    ]),
                ]),
            Section::make('Refunds')->columnSpan(1)->visible(fn (Order $r) => $r->refunds()->exists())->schema([
                RepeatableEntry::make('refunds')->hiddenLabel()->schema([
                    TextEntry::make('amount')->formatStateUsing(fn ($state) => Money::format($state))
                        ->belowContent(fn ($record) => (Refund::STATUSES[$record->status] ?? $record->status)
                            .($record->provider_reference ? ' · ref '.$record->provider_reference : '')),
                    TextEntry::make('reason')->hiddenLabel(),
                ]),
            ]),
            Section::make('History')->columnSpanFull()->collapsible()->schema([
                RepeatableEntry::make('histories')->hiddenLabel()->contained(false)->table([
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('When'),
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Change'),
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('Note'),
                    \Filament\Infolists\Components\RepeatableEntry\TableColumn::make('By'),
                ])->schema([
                    TextEntry::make('created_at')->dateTime('d M Y H:i'),
                    TextEntry::make('to_status')->formatStateUsing(fn ($state, $record) => $record->from_status === $state
                        ? '—' : (Order::STATUSES[$state] ?? $state)),
                    TextEntry::make('note')->placeholder('—'),
                    TextEntry::make('user.name')->placeholder('System'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['rider.user']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('order_number')->label('Order #')->searchable()->sortable()->weight('bold')
                    ->description(fn (Order $r) => $r->created_at->format('d M Y H:i')),
                TextColumn::make('customer_name')->label('Customer')->searchable()
                    ->description(fn (Order $r) => $r->customer_phone),
                TextColumn::make('ward')->label('Area')->description(fn (Order $r) => $r->district)->toggleable(),
                TextColumn::make('total')->formatStateUsing(fn ($state) => Money::format($state))->sortable()->alignEnd(),
                TextColumn::make('status')->badge()->color(fn ($state) => Order::badgeColor($state))
                    ->formatStateUsing(fn ($state) => Order::STATUSES[$state] ?? $state),
                TextColumn::make('payment_status')->label('Payment')->badge()->color(fn ($state) => Order::paymentBadgeColor($state))
                    ->formatStateUsing(fn ($state) => Order::PAYMENT_STATUSES[$state] ?? $state),
                IconColumn::make('flagged_at')->label('Flag')->boolean()->getStateUsing(fn (Order $r) => $r->flagged_at !== null)
                    ->trueIcon(Heroicon::OutlinedFlag)->trueColor('danger')->falseIcon(null),
                TextColumn::make('rider.user.name')->label('Rider')->placeholder('—')->toggleable(),
                TextColumn::make('items_count')->counts('items')->label('Items')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(Order::STATUSES)->multiple(),
                SelectFilter::make('payment_status')->label('Payment')->options(Order::PAYMENT_STATUSES),
                SelectFilter::make('rider_id')->label('Rider')->options(fn () => \App\Models\Rider::with('user')->get()->mapWithKeys(fn ($r) => [$r->id => $r->name])->all()),
                SelectFilter::make('district')->options(fn () => Order::query()->whereNotNull('district')->distinct()->orderBy('district')->pluck('district', 'district')->all()),
                Filter::make('flagged')->label('Flagged only')->query(fn (Builder $query) => $query->whereNotNull('flagged_at')),
                Filter::make('today')->label('Placed today')->query(fn (Builder $query) => $query->whereDate('created_at', today())),
            ])
            ->recordActions([ViewAction::make()->label('Open')])
            ->recordUrl(fn (Order $r) => static::getUrl('view', ['record' => $r]));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}

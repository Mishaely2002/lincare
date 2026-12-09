<?php

namespace App\Filament\Resources\Inventories;

use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Services\InventoryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use UnitEnum;

class InventoryResource extends Resource
{
    protected static ?string $model = Inventory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock levels';

    protected static ?string $modelLabel = 'stock level';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $low = Inventory::whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold')
            ->whereHas('product', fn ($query) => $query->where('status', 'published'))->count();

        return $low ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Published products at or below their low-stock threshold';
    }

    private static function canAdjust(): bool
    {
        return (bool) auth()->user()?->can('inventory.adjust');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('product.category')->whereHas('product'))
            ->defaultSort('quantity_on_hand')
            ->columns([
                TextColumn::make('product.name')->label('Product')->searchable(['name', 'sku'])
                    ->description(fn (Inventory $i) => $i->product?->sku),
                TextColumn::make('product.category.name')->label('Category'),
                TextColumn::make('product.status')->label('Status')->badge()
                    ->color(fn ($state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('quantity_on_hand')->label('On hand')->alignEnd()->sortable(),
                TextColumn::make('quantity_reserved')->label('Reserved')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('available')->label('Available')->alignEnd()
                    ->state(fn (Inventory $i) => $i->available())
                    ->badge()->color(fn (Inventory $i) => $i->available() === 0 ? 'danger' : ($i->isLow() ? 'warning' : 'success'))
                    ->formatStateUsing(fn ($state, Inventory $i) => $i->available() === 0 ? 'Out of stock' : ($i->isLow() ? "$state (low)" : (string) $state)),
                TextColumn::make('low_stock_threshold')->label('Alert at')->alignEnd()->sortable(),
                TextColumn::make('updated_at')->label('Last change')->since()->sortable(),
            ])
            ->filters([
                Filter::make('low')->label('Low or out of stock')->default()
                    ->query(fn (Builder $query) => $query->whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold')),
            ])
            ->recordActions([
                Action::make('record')->label('Record movement')->icon(Heroicon::OutlinedPlusCircle)
                    ->visible(fn () => self::canAdjust())
                    ->modalHeading(fn (Inventory $i) => 'Record stock movement: '.$i->product->name)
                    ->schema([
                        Select::make('type')->required()->native(false)->live()
                            ->options(collect(InventoryMovement::TYPES)->except(['sold', 'import'])->all()),
                        TextInput::make('quantity')->required()->integer()
                            ->helperText(fn (Get $get) => $get('type') === 'adjustment'
                                ? 'Use a negative number to reduce stock, e.g. -3.'
                                : 'Enter a positive number.')
                            ->rules(fn (Get $get) => $get('type') === 'adjustment' ? ['not_in:0'] : ['min:1']),
                        TextInput::make('reason')->maxLength(255)
                            ->required(fn (Get $get) => in_array($get('type'), ['adjustment', 'damaged'], true)),
                        TextInput::make('reference')->label('Reference (invoice or stock note…)')->maxLength(255),
                    ])
                    ->action(function (Inventory $record, array $data, Action $action) {
                        try {
                            $m = app(InventoryService::class)->record($record->product, $data['type'], (int) $data['quantity'], $data['reason'] ?? null, auth()->user(), $data['reference'] ?? null);
                            Notification::make()->success()->title('Stock updated')->body("New balance: {$m->balance_after}")->send();
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->danger()->title('Stock not changed')->body($e->getMessage())->send();
                            $action->halt();
                        }
                    }),
                Action::make('count')->label('Stock take')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                    ->visible(fn () => self::canAdjust())
                    ->schema([
                        TextInput::make('counted')->label('Counted quantity on hand')->required()->integer()->minValue(0),
                        TextInput::make('reason')->required()->default('Stock take')->maxLength(255),
                    ])
                    ->action(function (Inventory $record, array $data) {
                        try {
                            $m = app(InventoryService::class)->setCount($record->product, (int) $data['counted'], $data['reason'], auth()->user());
                            Notification::make()->success()->title($m ? 'Stock adjusted by '.$m->quantity : 'Count matches; no change')->send();
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->danger()->title('Stock not changed')->body($e->getMessage())->send();
                        }
                    }),
                Action::make('threshold')->label('Alert level')->icon(Heroicon::OutlinedBellAlert)->color('gray')
                    ->visible(fn () => self::canAdjust())
                    ->fillForm(fn (Inventory $i) => ['low_stock_threshold' => $i->low_stock_threshold])
                    ->schema([TextInput::make('low_stock_threshold')->label('Alert when available stock is at or below')->required()->integer()->minValue(0)])
                    ->action(function (Inventory $record, array $data) {
                        $old = $record->low_stock_threshold;
                        $record->update(['low_stock_threshold' => (int) $data['low_stock_threshold']]);
                        \App\Services\AuditLogger::log('inventory.threshold_changed', $record->product, ['low_stock_threshold' => $old], ['low_stock_threshold' => $record->low_stock_threshold]);
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageInventories::route('/')];
    }
}

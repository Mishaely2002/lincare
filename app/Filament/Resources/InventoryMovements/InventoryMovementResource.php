<?php

namespace App\Filament\Resources\InventoryMovements;

use App\Models\InventoryMovement;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class InventoryMovementResource extends Resource
{
    protected static ?string $model = InventoryMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Movement ledger';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'user']))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('product.name')->label('Product')->searchable(['name', 'sku'])
                    ->description(fn (InventoryMovement $m) => $m->product?->sku),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => InventoryMovement::TYPES[$state] ?? $state),
                TextColumn::make('quantity')->label('Change')->alignEnd()
                    ->formatStateUsing(fn (int $state) => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state) => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('balance_after')->label('Balance')->alignEnd(),
                TextColumn::make('reason')->wrap()->placeholder('—'),
                TextColumn::make('reference')->placeholder('—')->toggleable(),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
            ])
            ->filters([
                SelectFilter::make('type')->options(InventoryMovement::TYPES),
                Filter::make('date')->schema([
                    DatePicker::make('from'),
                    DatePicker::make('until'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($query, $d) => $query->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($query, $d) => $query->whereDate('created_at', '<=', $d))),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListInventoryMovements::route('/')];
    }
}

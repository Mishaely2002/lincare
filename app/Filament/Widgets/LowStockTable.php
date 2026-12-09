<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Inventories\InventoryResource;
use App\Models\Inventory;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LowStockTable extends TableWidget
{
    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Low-stock alerts';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('inventory.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Inventory::query()->with('product')
                ->whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold')
                ->whereHas('product', fn ($query) => $query->where('status', 'published'))
                ->orderByRaw('quantity_on_hand - quantity_reserved'))
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('No low-stock products')
            ->columns([
                TextColumn::make('product.name')->label('Product')->description(fn (Inventory $i) => $i->product?->sku),
                TextColumn::make('available')->state(fn (Inventory $i) => $i->available())->badge()
                    ->color(fn (Inventory $i) => $i->available() === 0 ? 'danger' : 'warning'),
                TextColumn::make('low_stock_threshold')->label('Alert at'),
            ])
            ->recordUrl(fn () => InventoryResource::getUrl());
    }
}

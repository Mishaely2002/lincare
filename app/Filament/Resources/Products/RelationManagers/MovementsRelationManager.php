<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\InventoryMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Stock movements';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('inventory.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M Y H:i'),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => InventoryMovement::TYPES[$state] ?? $state),
                TextColumn::make('quantity')->label('Change')->alignEnd()
                    ->formatStateUsing(fn (int $state) => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state) => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('balance_after')->label('Balance')->alignEnd(),
                TextColumn::make('reason')->wrap()->placeholder('—'),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
            ]);
    }
}

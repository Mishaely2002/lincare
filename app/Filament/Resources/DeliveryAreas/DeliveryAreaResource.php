<?php

namespace App\Filament\Resources\DeliveryAreas;

use App\Models\DeliveryArea;
use App\Models\Setting;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Where we deliver (region → district → ward) and what each area costs. */
class DeliveryAreaResource extends Resource
{
    protected static ?string $model = DeliveryArea::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Orders & delivery';

    protected static ?string $navigationLabel = 'Delivery areas';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('region')->required()->maxLength(100)->default('Dar es Salaam'),
            TextInput::make('district')->required()->maxLength(100),
            TextInput::make('ward')->label('Ward / service area')->required()->maxLength(100)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, $get) => $rule->where('region', $get('region'))->where('district', $get('district'))),
            TextInput::make('delivery_fee')->label('Delivery fee (TSh)')->integer()->minValue(0)->maxValue(1000000)
                ->placeholder(fn () => 'Default: '.Money::format(Setting::int('default_delivery_fee')))
                ->helperText('Leave blank to use the default fee from Store settings.'),
            Toggle::make('free_delivery_eligible')->label('Free from threshold (Dar es Salaam only)')->default(true)
                ->helperText(fn () => 'Free when the area is in Dar es Salaam and products total '.Money::format(Setting::int('free_delivery_threshold')).' or more.'),
            Toggle::make('is_active')->label('We deliver here')->default(true),
            TextInput::make('sort_order')->integer()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderBy('region')->orderBy('district')->orderBy('sort_order')->orderBy('ward'))
            ->defaultGroup('district')
            ->columns([
                TextColumn::make('ward')->searchable()->weight('bold'),
                TextColumn::make('district')->searchable()->sortable(),
                TextColumn::make('region')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('delivery_fee')->label('Fee')->alignEnd()
                    ->formatStateUsing(fn ($state) => Money::format((int) $state))
                    ->placeholder('Default'),
                TextColumn::make('free_delivery_eligible')->label('Free from threshold')
                    ->formatStateUsing(fn ($state) => $state ? 'Yes' : 'No')->badge()->color(fn ($state) => $state ? 'success' : 'gray'),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->filters([
                SelectFilter::make('district')->options(fn () => DeliveryArea::query()->distinct()->orderBy('district')->pluck('district', 'district')->all()),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activate')->label('Activate')->icon(Heroicon::OutlinedCheck)
                        ->action(fn (Collection $records) => $records->each->update(['is_active' => true]))->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')->label('Deactivate')->icon(Heroicon::OutlinedNoSymbol)
                        ->action(fn (Collection $records) => $records->each->update(['is_active' => false]))->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDeliveryAreas::route('/')];
    }
}
<?php

namespace App\Filament\Resources\SearchSynonyms;

use App\Models\SearchSynonym;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class SearchSynonymResource extends Resource
{
    protected static ?string $model = SearchSynonym::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?string $navigationLabel = 'Search synonyms';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('term')->required()->maxLength(255)->unique(ignoreRecord: true)
                ->helperText('e.g. mchele'),
            TagsInput::make('synonyms')->required()->placeholder('Add a word or phrase and press Enter')
                ->helperText('Words that mean the same thing, in English or Swahili, e.g. rice. Applied in both directions.'),
            Toggle::make('is_active')->default(true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('term')
            ->columns([
                TextColumn::make('term')->searchable()->sortable()->weight('bold'),
                TextColumn::make('synonyms')->badge()->separator(','),
                ToggleColumn::make('is_active')->label('Active'),
                TextColumn::make('updated_at')->since()->label('Updated'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSearchSynonyms::route('/')];
    }
}

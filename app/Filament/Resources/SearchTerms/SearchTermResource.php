<?php

namespace App\Filament\Resources\SearchTerms;

use App\Models\SearchSynonym;
use App\Models\SearchTerm;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** What customers search for, and which searches find nothing. */
class SearchTermResource extends Resource
{
    protected static ?string $model = SearchTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?string $navigationLabel = 'Search insights';

    protected static ?int $navigationSort = 6;

    public static function getNavigationBadge(): ?string
    {
        $n = SearchTerm::where('last_result_count', 0)->where('last_searched_at', '>=', now()->subDays(30))->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Searches in the last 30 days that found no products';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('searches', 'desc')
            ->description('Customer searches on the supermarket (no personal data is stored). Use “No results” to find missing products or add synonyms.')
            ->columns([
                TextColumn::make('term')->searchable()->weight('bold'),
                TextColumn::make('searches')->label('Searches')->sortable()->alignEnd(),
                TextColumn::make('last_result_count')->label('Results now')->sortable()->alignEnd()->badge()
                    ->color(fn (int $state) => $state === 0 ? 'danger' : 'success')
                    ->formatStateUsing(fn (int $state) => $state === 0 ? 'None' : (string) $state),
                TextColumn::make('zero_result_searches')->label('Times with no results')->sortable()->alignEnd(),
                TextColumn::make('clicks')->label('Product clicks')->sortable()->alignEnd()
                    ->description(fn (SearchTerm $r) => $r->searches ? $r->click_rate.'% of searches' : null),
                TextColumn::make('cart_adds')->label('Added to cart')->sortable()->alignEnd(),
                TextColumn::make('last_searched_at')->label('Last searched')->since()->sortable(),
            ])
            ->filters([
                Filter::make('no_results')->label('No results')
                    ->query(fn (Builder $query) => $query->where('last_result_count', 0)),
                Filter::make('recent')->label('Last 30 days')->default()
                    ->query(fn (Builder $query) => $query->where('last_searched_at', '>=', now()->subDays(30))),
            ])
            ->recordActions([
                Action::make('synonym')->label('Add synonym')->icon(Heroicon::OutlinedLanguage)
                    ->visible(fn () => (bool) auth()->user()?->can('synonyms.manage'))
                    ->modalDescription('Teach search that this word means the same as words customers already find, e.g. “mchele” = “rice”.')
                    ->fillForm(fn (SearchTerm $record) => [
                        'term' => $record->term,
                        'synonyms' => SearchSynonym::where('term', $record->term)->value('synonyms') ?? [],
                    ])
                    ->schema([
                        TextInput::make('term')->required()->maxLength(100),
                        TagsInput::make('synonyms')->required()->placeholder('Add a word and press Enter')
                            ->helperText('Words or names that already appear on products.'),
                    ])
                    ->action(function (array $data) {
                        SearchSynonym::updateOrCreate(['term' => mb_strtolower(trim($data['term']))], ['synonyms' => $data['synonyms'], 'is_active' => true]);
                        Notification::make()->success()->title('Synonym saved')->body('Search will use it within a few seconds.')->send();
                    }),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSearchTerms::route('/')];
    }
}

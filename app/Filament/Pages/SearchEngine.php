<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Search\SearchTrendChart;
use App\Jobs\RebuildSearchIndexJob;
use App\Jobs\SyncSearchSettings;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\ProductSearch;
use App\Services\SearchAnalytics;
use App\Services\SearchHealth;
use App\Services\SearchIndexer;
use App\Services\SearchSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Throwable;
use UnitEnum;

/** Admin → Catalogue → Search engine: status, index management, relevance settings, analytics and a live test. */
class SearchEngine extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlassCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?string $navigationLabel = 'Search engine';

    protected static ?string $title = 'Search engine';

    protected static ?int $navigationSort = 5;

    public ?array $data = [];

    public string $testQuery = '';

    public int $analyticsDays = 30;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('search.manage');
    }

    public function getSubheading(): ?string
    {
        return 'Meilisearch powers the shop search. MySQL stays the source of truth for prices, stock and visibility.';
    }

    public function mount(): void
    {
        $this->form->fill(SearchSettings::all());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rebuild')->label('Rebuild index')->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->modalDescription('Builds a fresh index from MySQL in the background and swaps it in when ready. The shop keeps searching the current index meanwhile.')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    RebuildSearchIndexJob::dispatch();
                    AuditLogger::log('search.rebuild_requested', null, null, []);
                    Notification::make()->success()->title('Rebuild started')
                        ->body('It runs in the background (queue worker). Refresh this page in a minute to see the result.')->send();
                }),
            Action::make('sync')->label('Re-apply settings')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    $this->applySettings();
                }),
            Action::make('refresh')->label('Refresh')->icon(Heroicon::OutlinedArrowPathRoundedSquare)->color('gray')
                ->action(fn () => null),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('What customers can search')->columns(2)->schema([
                CheckboxList::make('searchable_attributes')->label('Searched fields (top = most important)')
                    ->options(SearchSettings::SEARCHABLE)->required()->columns(2)->columnSpanFull()
                    ->helperText('A match in a field higher in this list ranks above a match lower down.'),
                TagsInput::make('stop_words')->label('Stop words (ignored in searches)')->columnSpanFull()
                    ->placeholder('Add a word and press Enter')
                    ->helperText('Only filler words like “the”, “of”, “ya”, “na”. Never add product words.'),
            ]),
            Section::make('Typo tolerance')->columns(3)->schema([
                Toggle::make('typo_enabled')->label('Correct spelling mistakes')->inline(false),
                TextInput::make('typo_one')->label('1 typo allowed from (letters)')->integer()->minValue(1)->maxValue(10)->required(),
                TextInput::make('typo_two')->label('2 typos allowed from (letters)')->integer()->minValue(2)->maxValue(20)->required()->gt('typo_one'),
            ]),
            Section::make('Business ranking')->description('Applied after text relevance, in this order. Explicit sorts (price, newest…) are not affected.')
                ->columns(2)->schema(collect(SearchSettings::BOOSTS)->map(fn ($b, $key) => Toggle::make($key)->label($b[1]))->values()->all()),
            Section::make('AI search (semantic)')->columns(2)
                ->description('Runs a small embedding model inside Meilisearch on this server — no API key, no customer data sent anywhere. Turning it on downloads the model once and re-embeds all products (a few minutes).')
                ->schema([
                    Toggle::make('semantic_enabled')->label('Enable AI search')->live()->inline(false)->columnSpanFull(),
                    Select::make('semantic_mode')->label('How AI is used')->native(false)->required()
                        ->options([
                            'rescue' => 'Rescue: AI suggestions only when keyword search finds nothing (recommended)',
                            'hybrid' => 'Hybrid: blend AI into every “Most relevant” search',
                        ])->visible(fn (Get $get) => $get('semantic_enabled')),
                    Select::make('embedder_model')->label('Model')->options(SearchSettings::MODELS)->native(false)->required()
                        ->visible(fn (Get $get) => $get('semantic_enabled')),
                    TextInput::make('semantic_ratio')->label('Hybrid: AI weight (0–1)')->numeric()->minValue(0)->maxValue(1)->step(0.05)
                        ->visible(fn (Get $get) => $get('semantic_enabled') && $get('semantic_mode') === 'hybrid'),
                    TextInput::make('semantic_min_score')->label('Minimum AI confidence (0–1)')->numeric()->minValue(0)->maxValue(1)->step(0.01)
                        ->helperText('AI matches below this score are hidden. Raise it if unrelated products appear; lower it if good matches are missing. 0.80 suits the default model.')
                        ->visible(fn (Get $get) => $get('semantic_enabled')),
                ]),
            Section::make('Limits')->columns(2)->collapsed()->schema([
                TextInput::make('max_total_hits')->label('Maximum results per search')->integer()->minValue(100)->maxValue(20000)->required(),
                TextInput::make('search_cutoff_ms')->label('Search time limit (ms)')->integer()->minValue(50)->maxValue(2000)->required(),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('search')->persistTabInQueryString()->tabs([
                Tab::make('Overview')->icon(Heroicon::OutlinedSignal)->schema([
                    View::make('filament.search.overview')->viewData(fn () => ['h' => SearchHealth::details()]),
                ]),
                Tab::make('Analytics')->icon(Heroicon::OutlinedChartBar)->schema([
                    View::make('filament.search.analytics')->viewData(fn () => $this->analytics()),
                    Livewire::make(SearchTrendChart::class, fn () => ['days' => $this->analyticsDays])->key('trend-'.$this->analyticsDays),
                ]),
                Tab::make('Relevance settings')->icon(Heroicon::OutlinedAdjustmentsVertical)->schema([
                    Form::make([EmbeddedSchema::make('form')])
                        ->id('form')
                        ->livewireSubmitHandler('save')
                        ->footer([Actions::make([Action::make('save')->label('Save and apply')->submit('save')])]),
                    View::make('filament.search.fixed-attributes')->viewData([
                        'filterable' => SearchSettings::FILTERABLE,
                        'sortable' => SearchSettings::SORTABLE,
                    ]),
                ]),
                Tab::make('Test search')->icon(Heroicon::OutlinedBeaker)->schema([
                    View::make('filament.search.test')->viewData(fn () => $this->testResults()),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $before = SearchSettings::all();
        $data['stop_words'] = array_values(array_unique(array_filter(array_map(fn ($w) => mb_strtolower(trim((string) $w)), $data['stop_words'] ?? []))));
        // Keep the admin's ticks in the canonical priority order.
        $data['searchable_attributes'] = array_values(array_intersect(array_keys(SearchSettings::SEARCHABLE), $data['searchable_attributes'] ?? []));

        SearchSettings::save($data);
        AuditLogger::log('search.settings_updated', null, array_intersect_key($before, $data), $data);

        $this->applySettings();
    }

    public function setAnalyticsDays(int $days): void
    {
        $this->analyticsDays = in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    private function applySettings(): void
    {
        try {
            SyncSearchSettings::dispatchSync();
            $semantic = SearchSettings::semanticEnabled();
            Notification::make()->success()->title('Search settings applied')
                ->body($semantic ? 'If the AI model is new, Meilisearch downloads it and re-embeds products in the background (a few minutes).' : 'Changes are live within seconds.')
                ->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->title('Saved, but Meilisearch did not accept the settings')->body($e->getMessage())->send();
        }
    }

    /** @return array<string, mixed> */
    private function analytics(): array
    {
        $days = $this->analyticsDays;
        $top = SearchAnalytics::topProducts(10, $days);
        $names = Product::withTrashed()->whereIn('id', array_column($top, 'product_id'))->pluck('name', 'id');

        return [
            'days' => $days,
            'summary' => SearchAnalytics::summary($days),
            'topTerms' => \App\Models\SearchTerm::query()->where('last_searched_at', '>=', now()->subDays($days))
                ->orderByDesc('searches')->limit(10)->get(),
            'zeroTerms' => \App\Models\SearchTerm::query()->where('last_result_count', 0)->where('last_searched_at', '>=', now()->subDays($days))
                ->orderByDesc('zero_result_searches')->limit(10)->get(),
            'trending' => SearchAnalytics::trending(8),
            'topProducts' => array_map(fn ($r) => $r + ['name' => $names[$r['product_id']] ?? '#'.$r['product_id']], $top),
        ];
    }

    /** @return array<string, mixed> */
    private function testResults(): array
    {
        $q = trim($this->testQuery);
        if ($q === '') {
            return ['q' => '', 'results' => [], 'engine' => null, 'semantic' => false, 'ms' => null, 'total' => 0, 'ai' => []];
        }

        $search = app(ProductSearch::class);
        $t = microtime(true);
        $page = $search->search($q, [], 'relevance', 10);
        $ms = (int) round((microtime(true) - $t) * 1000);
        $ai = $page->total() === 0 ? $search->aiMatches($q, 6) : collect();

        return [
            'q' => $q,
            'ms' => $ms,
            'engine' => $search->engineUsed,
            'semantic' => $search->semanticUsed,
            'total' => $page->total(),
            'results' => $page->getCollection()->map(fn (Product $p) => [
                'name' => $search->highlights[$p->id] ?? e($p->name),
                'sku' => $p->sku, 'price' => $p->formatted_price, 'in_stock' => $p->inStock(),
                'category' => $p->category?->name, 'brand' => $p->brand,
            ])->all(),
            'ai' => $ai->map(fn (Product $p) => ['name' => e($p->name), 'sku' => $p->sku, 'price' => $p->formatted_price])->all(),
        ];
    }

    public static function lastRebuild(): ?array
    {
        $v = \App\Models\Setting::get(SearchIndexer::STATUS_KEY);

        return is_array($v) ? $v : null;
    }
}

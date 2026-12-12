<?php

namespace App\Filament\Resources\Products;

use App\Services\ImportImageResolver;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\HistoryRelationManager;
use App\Filament\Resources\Products\RelationManagers\MovementsRelationManager;
use App\Models\Category;
use App\Models\Product;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'name_sw', 'sku', 'barcode'];
    }

    private static function userCan(string $permission): bool
    {
        return (bool) Auth::user()?->can($permission);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->columnSpanFull()->schema([
                Grid::make(1)->columnSpan(2)->schema([
                    Section::make('Product details')->columns(2)->schema([
                        TextInput::make('name')->label('Name (English)')->required()->maxLength(255),
                        TextInput::make('name_sw')->label('Name (Swahili)')->maxLength(255),
                        TextInput::make('sku')->label('SKU / product code')->required()->maxLength(64)
                            ->regex('/^[A-Za-z0-9][A-Za-z0-9\-_.]*$/')
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn ($state) => strtoupper(trim((string) $state)))
                            ->helperText('Letters, numbers, - _ . Used to match bulk imports.'),
                        TextInput::make('barcode')->maxLength(64)->unique(ignoreRecord: true),
                        Select::make('category_id')->label('Category')->required()->searchable()->preload()
                            ->options(fn () => Category::with('parent')->orderBy('name')->get()
                                ->mapWithKeys(fn (Category $c) => [$c->id => $c->full_name.($c->is_active ? '' : ' (inactive)')])),
                        TextInput::make('brand')->maxLength(255),
                        Select::make('unit_id')->label('Unit of sale')->required()
                            ->relationship('unit', 'name', fn (Builder $query) => $query->where('is_active', true)),
                        TextInput::make('pack_size')->placeholder('e.g. 5 kg, 6 x 500 ml')->maxLength(50),
                    ]),
                    Section::make('Descriptions')->schema([
                        Textarea::make('short_description')->rows(2)->maxLength(500),
                        Textarea::make('description')->label('Full description')->rows(6),
                    ]),
                    Section::make('Specifications')->description('Shown on the product page, e.g. Weight → 5 kg, Origin → Tanzania, Ingredients → …')->schema([
                        KeyValue::make('attributes')->hiddenLabel()->keyLabel('Specification')->valueLabel('Value')
                            ->addActionLabel('Add specification')->reorderable(),
                    ]),
                    Section::make('Images')->description(fn () => 'The first image is the main product photo. Drag to reorder. JPG, PNG or WebP up to '.ImportImageResolver::maxLabel().'.')->schema([
                        Repeater::make('images')->relationship()->hiddenLabel()
                            ->orderColumn('sort_order')->reorderable()->collapsible()
                            ->grid(2)->defaultItems(0)->addActionLabel('Add image')
                            ->schema([
                                FileUpload::make('path')->hiddenLabel()->image()->required()
                                    ->disk('public')->directory('products')->visibility('public')
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                    ->maxSize(fn () => ImportImageResolver::maxKb())->imageEditor()
                                    ->rule(fn (): \Closure => ImportImageResolver::realImageRule()),
                                TextInput::make('alt')->label('Alt text')->maxLength(255)->placeholder('Describe the image'),
                            ]),
                    ]),
                ]),
                Grid::make(1)->columnSpan(1)->schema([
                    Section::make('Pricing (TZS)')->schema([
                        TextInput::make('price')->label('Price')->prefix('TSh')->required()
                            ->integer()->minValue(1)->maxValue(999_999_999)
                            ->disabled(fn () => ! self::userCan('products.price'))
                            ->dehydrated(fn () => self::userCan('products.price'))
                            ->helperText(fn () => self::userCan('products.price') ? 'Whole shillings.' : 'You do not have permission to change prices.'),
                        TextInput::make('compare_at_price')->label('Previous price (optional)')->prefix('TSh')
                            ->integer()->minValue(1)->gt('price')
                            ->disabled(fn () => ! self::userCan('products.price'))
                            ->dehydrated(fn () => self::userCan('products.price')),
                    ]),
                    Section::make('Visibility')->schema([
                        Select::make('status')->required()->default('draft')->native(false)
                            ->options(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'])
                            ->disabled(fn () => ! self::userCan('products.publish'))
                            ->dehydrated(fn () => self::userCan('products.publish'))
                            ->helperText('Only published products in active categories are shown to customers.'),
                        Toggle::make('is_featured')->label('Feature on supermarket homepage'),
                        TextInput::make('max_per_order')->label('Max quantity per cart')->integer()->minValue(1)
                            ->helperText('Leave blank for no limit beyond available stock.'),
                    ]),
                    Section::make('Search')->schema([
                        TagsInput::make('tags')->label('Search tags')
                            ->placeholder('e.g. mchele, basmati')
                            ->helperText('Alternative names customers may search for (English or Swahili).'),
                    ]),
                    Section::make('Stock')->visibleOn('edit')->schema([
                        TextInput::make('stock_display')->label('Available now')->disabled()->dehydrated(false)
                            ->formatStateUsing(fn (?Product $record) => $record ? (string) $record->availableQuantity() : '0')
                            ->helperText('Change stock from Inventory → Stock levels.'),
                    ]),
                ]),
            ]),
        ]);
    }

    /**
     * Quick photo manager opened by clicking a product's photo in the list:
     * upload, reorder (first = main photo) and remove images without leaving the table.
     */
    public static function photosAction(string $name = 'photos'): Action
    {
        return Action::make($name)
            ->label(fn (Product $record) => $record->images->isEmpty() ? 'Add photo' : 'Photos')
            ->icon(Heroicon::OutlinedPhoto)
            ->visible(fn (Product $record) => self::userCan('products.manage') && ! $record->trashed())
            ->modalHeading(fn (Product $record) => 'Photos — '.$record->name)
            ->modalDescription(fn () => 'Upload, change or remove photos. Drag to reorder; the first photo is the main one. JPG, PNG or WebP, up to '.ImportImageResolver::maxLabel().' each, max '.ImportImageResolver::MAX_PER_PRODUCT.'.')
            ->modalSubmitActionLabel('Save photos')
            ->fillForm(fn (Product $record) => ['photos' => $record->images()->pluck('path')->all()])
            ->schema([
                FileUpload::make('photos')->hiddenLabel()->multiple()->reorderable()->appendFiles()
                    ->image()->imageEditor()->panelLayout('grid')
                    ->disk('public')->directory('products')->visibility('public')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(fn () => ImportImageResolver::maxKb())->maxFiles(ImportImageResolver::MAX_PER_PRODUCT)
                    ->rule(fn (): \Closure => ImportImageResolver::realImageRule()),
            ])
            ->action(function (Product $record, array $data) {
                $paths = array_values($data['photos'] ?? []);
                $oldPaths = $record->images()->pluck('path')->all();
                $before = count($oldPaths);

                try {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($record, $paths) {
                        // Removed or replaced photos: their files are deleted only after this commits.
                        $record->images()->whereNotIn('path', $paths ?: [''])->get()->each->delete();
                        foreach ($paths as $i => $path) {
                            $record->images()->updateOrCreate(['path' => $path], ['sort_order' => $i, 'alt' => $record->name]);
                        }
                    });
                } catch (\Throwable $e) {
                    // Nothing changed in the database: keep the old photos, discard the new uploads.
                    \Illuminate\Support\Facades\Storage::disk('public')->delete(array_values(array_diff($paths, $oldPaths)));
                    report($e);
                    Notification::make()->danger()->title('Photos not saved')->body('The current photos were kept. Please try again.')->send();

                    return;
                }

                \App\Services\AuditLogger::log('product.photos_updated', $record, ['images' => $before], ['images' => count($paths)]);
                Notification::make()->success()->title('Photos saved')->body(count($paths).' photo(s) for '.$record->name)->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category.parent', 'inventory', 'images', 'unit']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                ImageColumn::make('images.path')->label('Photo')->disk('public')->limit(1)->square()->imageSize(56)
                    ->defaultImageUrl(asset('images/add-photo.svg'))
                    ->tooltip(fn () => self::userCan('products.manage') ? 'Click to add or change photos' : null)
                    ->extraImgAttributes(['class' => 'rounded-lg ring-1 ring-gray-200 cursor-pointer'])
                    ->action(self::photosAction()),
                TextColumn::make('name')->searchable(['name', 'name_sw', 'sku', 'barcode'])->sortable()
                    ->description(fn (Product $r) => $r->sku.($r->name_sw ? ' · '.$r->name_sw : '')),
                TextColumn::make('category.name')->label('Category')->sortable()
                    ->description(fn (Product $r) => $r->category?->parent?->name),
                TextColumn::make('price')->sortable()->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                TextColumn::make('inventory.quantity_on_hand')->label('Stock')->alignEnd()->sortable()
                    ->color(fn (Product $r) => $r->inventory?->isLow() ? 'danger' : null)
                    ->description(fn (Product $r) => $r->inventory?->isLow() ? 'Low' : null),
                TextColumn::make('status')->badge()->sortable()
                    ->color(fn (string $state) => match ($state) { 'published' => 'success', 'archived' => 'gray', default => 'warning' })
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                IconColumn::make('is_featured')->label('Featured')->boolean()->toggleable(),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived']),
                SelectFilter::make('category_id')->label('Category')->searchable()->preload()
                    ->options(fn () => Category::with('parent')->get()->mapWithKeys(fn ($c) => [$c->id => $c->full_name])),
                TernaryFilter::make('is_featured')->label('Featured'),
                Filter::make('low_stock')->label('Low stock')
                    ->query(fn (Builder $query) => $query->whereHas('inventory', fn ($i) => $i->whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold'))),
                Filter::make('no_images')->label('Missing images')->query(fn (Builder $query) => $query->doesntHave('images')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                self::photosAction('managePhotos'),
                Action::make('publish')->icon(Heroicon::OutlinedEye)->color('success')
                    ->visible(fn (Product $r) => $r->status !== 'published' && ! $r->trashed() && self::userCan('products.publish'))
                    ->action(function (Product $r) {
                        $r->update(['status' => 'published']);
                        Notification::make()->success()->title('Product published')->send();
                    }),
                Action::make('unpublish')->icon(Heroicon::OutlinedEyeSlash)->color('warning')
                    ->visible(fn (Product $r) => $r->status === 'published' && self::userCan('products.publish'))
                    ->requiresConfirmation()
                    ->action(fn (Product $r) => $r->update(['status' => 'draft'])),
                Action::make('archive')->icon(Heroicon::OutlinedArchiveBox)->color('gray')
                    ->visible(fn (Product $r) => $r->status !== 'archived' && ! $r->trashed() && self::userCan('products.publish'))
                    ->requiresConfirmation()->modalDescription('Archived products are hidden from customers but kept for records.')
                    ->action(fn (Product $r) => $r->update(['status' => 'archived'])),
                DeleteAction::make()->modalDescription('The product is hidden and can be restored later from the "Deleted" filter.'),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkPublish')->label('Publish selected')->icon(Heroicon::OutlinedEye)
                        ->visible(fn () => self::userCan('products.publish'))->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->each(fn (Product $p) => $p->trashed() ?: $p->update(['status' => 'published'])))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkUnpublish')->label('Unpublish selected')->icon(Heroicon::OutlinedEyeSlash)
                        ->visible(fn () => self::userCan('products.publish'))->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->each(fn (Product $p) => $p->update(['status' => 'draft'])))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkArchive')->label('Archive selected')->icon(Heroicon::OutlinedArchiveBox)
                        ->visible(fn () => self::userCan('products.publish'))->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->each(fn (Product $p) => $p->update(['status' => 'archived'])))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [
            MovementsRelationManager::class,
            HistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}

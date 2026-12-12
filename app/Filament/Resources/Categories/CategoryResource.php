<?php

namespace App\Filament\Resources\Categories;

use App\Models\Category;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Name (English)')->required()->maxLength(255),
            TextInput::make('code')->label('Code')->maxLength(10)->alphaNum()->unique(ignoreRecord: true)
                ->placeholder('e.g. BEV')->helperText('Short code; can be used in the import file’s category column.'),
            TextInput::make('name_sw')->label('Name (Swahili)')->maxLength(255),
            Select::make('parent_id')->label('Parent category')->placeholder('None — top-level category')
                ->options(fn (?Category $record) => Category::roots()->when($record, fn ($query) => $query->whereKeyNot($record->id))
                    ->orderBy('name')->pluck('name', 'id'))
                ->disabled(fn (?Category $record) => $record?->children()->exists())
                ->helperText(fn (?Category $record) => $record?->children()->exists() ? 'Has subcategories, so it must stay top-level.' : 'Two levels are supported: category › subcategory.'),
            TextInput::make('slug')->maxLength(255)->unique(ignoreRecord: true)->alphaDash()
                ->helperText('Leave blank to generate from the name.'),
            Textarea::make('description')->rows(2)->columnSpanFull(),
            FileUpload::make('image_path')->label('Image')->image()->disk('public')->directory('categories')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(2048)
                ->rule(fn (): \Closure => \App\Services\ImportImageResolver::realImageRule()),
            TextInput::make('sort_order')->integer()->default(0)->helperText('Lower numbers appear first.'),
            Toggle::make('is_active')->label('Visible to customers')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent')->withCount('products'))
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->square()->imageSize(40),
                TextColumn::make('code')->badge()->searchable()->placeholder('—'),
                TextColumn::make('name')->searchable(['name', 'name_sw'])->sortable()
                    ->description(fn (Category $c) => $c->name_sw),
                TextColumn::make('parent.name')->label('Parent')->placeholder('—'),
                TextColumn::make('products_count')->label('Products')->sortable(),
                ToggleColumn::make('is_active')->label('Visible'),
            ])
            ->filters([
                SelectFilter::make('parent_id')->label('Parent')->options(fn () => Category::roots()->pluck('name', 'id')),
                TernaryFilter::make('is_active')->label('Visible'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->before(function (DeleteAction $action, Category $record) {
                    if ($record->products()->withTrashed()->exists() || $record->children()->exists()) {
                        Notification::make()->danger()->title('Cannot delete this category')
                            ->body('It still has products or subcategories. Move them to another category first, or deactivate it instead.')
                            ->send();
                        $action->cancel();
                    }
                }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}

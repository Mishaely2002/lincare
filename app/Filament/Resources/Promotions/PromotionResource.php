<?php

namespace App\Filament\Resources\Promotions;

use App\Models\Promotion;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?string $navigationLabel = 'Homepage promotions';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
            TextInput::make('subtitle')->maxLength(255)->columnSpanFull(),
            FileUpload::make('image_path')->label('Image')->image()->disk('public')->directory('promotions')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->columnSpanFull(),
            TextInput::make('link_url')->label('Link')->maxLength(255)
                ->placeholder('/supermarket/category/beverages')
                ->rule('regex:/^(\/|https:\/\/)/')->helperText('A site path starting with / or a full https:// link.'),
            TextInput::make('link_label')->label('Button label')->maxLength(60)->placeholder('Shop now'),
            DateTimePicker::make('starts_at')->label('Show from'),
            DateTimePicker::make('ends_at')->label('Show until')->after('starts_at'),
            TextInput::make('sort_order')->integer()->default(0),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public'),
                TextColumn::make('title')->searchable()->description(fn (Promotion $p) => $p->subtitle),
                TextColumn::make('starts_at')->label('From')->dateTime('d M Y')->placeholder('Always'),
                TextColumn::make('ends_at')->label('Until')->dateTime('d M Y')->placeholder('No end'),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePromotions::route('/')];
    }
}

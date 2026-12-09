<?php

namespace App\Filament\Resources\ProductInquiries;

use App\Filament\Resources\ProductInquiries\Pages\CreateProductInquiry;
use App\Filament\Resources\ProductInquiries\Pages\EditProductInquiry;
use App\Filament\Resources\ProductInquiries\Pages\ListProductInquiries;
use App\Models\ProductInquiry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProductInquiryResource extends Resource
{
    protected static ?string $model = ProductInquiry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Product inquiries';

    protected static string|UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?int $navigationSort = 3;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Schemas\Components\Section::make('Inquiry')->columnSpanFull()->columns(2)->schema([
                TextInput::make('product.name')->label('Product')->disabled()->dehydrated(false),
                TextInput::make('name')->label('Customer name')->required(),
                TextInput::make('phone')->label('Phone')->required(),
                TextInput::make('email')->label('Email')->email(),
                Textarea::make('message')->label('Message')->disabled()->dehydrated(false)->rows(4),
                Select::make('status')->options(ProductInquiry::STATUSES)->required()->native(false),
                Textarea::make('staff_response')->label('Staff response')->rows(4),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('product'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.name')->label('Product')->searchable(),
                TextColumn::make('name')->label('Customer')->searchable(),
                TextColumn::make('phone')->label('Phone'),
                TextColumn::make('status')->badge()->sortable()->color(fn ($state) => match ($state) { 'new' => 'danger', 'contacted' => 'warning', 'resolved' => 'success', default => 'gray' }),
                TextColumn::make('created_at')->label('Date')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ProductInquiry::STATUSES),
            ])
            ->recordActions([
                EditAction::make()->label('Respond'),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductInquiries::route('/'),
            'create' => CreateProductInquiry::route('/create'),
            'edit' => EditProductInquiry::route('/{record}/edit'),
        ];
    }
}

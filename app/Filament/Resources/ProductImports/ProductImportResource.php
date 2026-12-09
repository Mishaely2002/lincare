<?php

namespace App\Filament\Resources\ProductImports;

use App\Models\ProductImport;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ProductImportResource extends Resource
{
    protected static ?string $model = ProductImport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsUpDown;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?string $navigationLabel = 'Import & export';

    protected static ?string $modelLabel = 'product import';

    protected static ?int $navigationSort = 4;

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'completed' => 'success',
            'validated' => 'info',
            'completed_with_errors' => 'warning',
            'failed' => 'danger',
            default => 'gray',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->columnSpanFull()->schema([
                TextEntry::make('original_filename')->label('File'),
                TextEntry::make('mode')->formatStateUsing(fn ($state) => ProductImport::MODES[$state] ?? $state),
                TextEntry::make('status')->badge()->color(fn ($state) => self::statusColor($state))
                    ->formatStateUsing(fn ($state) => ProductImport::STATUS_LABELS[$state] ?? $state),
                TextEntry::make('user.name')->label('Uploaded by'),
                TextEntry::make('total_rows')->label('Rows'),
                TextEntry::make('valid_rows')->label('Ready to import')->color('success'),
                TextEntry::make('invalid_rows')->label('With errors')->color(fn ($state) => $state ? 'danger' : null),
                TextEntry::make('created_count')->label('Created / updated')
                    ->state(fn (ProductImport $r) => $r->created_count.' / '.$r->updated_count),
                TextEntry::make('images_zip_filename')->label('Photos ZIP')->placeholder('None'),
                TextEntry::make('images_added')->label('Images added'),
                TextEntry::make('message')->columnSpanFull()->placeholder('—')->label('Notes'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('5s')
            ->columns([
                TextColumn::make('created_at')->label('Uploaded')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('original_filename')->label('File')->searchable(),
                TextColumn::make('mode')->formatStateUsing(fn ($state) => ucfirst($state)),
                TextColumn::make('status')->badge()->color(fn ($state) => self::statusColor($state))
                    ->formatStateUsing(fn ($state) => ProductImport::STATUS_LABELS[$state] ?? $state),
                TextColumn::make('total_rows')->label('Rows')->alignEnd(),
                TextColumn::make('invalid_rows')->label('Errors')->alignEnd()->color(fn ($state) => $state ? 'danger' : null),
                TextColumn::make('created_count')->label('Created')->alignEnd(),
                TextColumn::make('updated_count')->label('Updated')->alignEnd(),
                TextColumn::make('user.name')->label('By'),
            ])
            ->recordActions([ViewAction::make()->label('Review')]);
    }

    public static function canCreate(): bool
    {
        return false; // uploads go through the "New import" action
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProductImports::route('/'),
            'view' => Pages\ViewProductImport::route('/{record}'),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\RowsRelationManager::class];
    }
}

<?php

namespace App\Filament\Resources\ServiceRequests;

use App\Models\ServiceRequest;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ServiceRequestResource extends Resource
{
    protected static ?string $model = ServiceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?string $navigationLabel = 'Service requests';

    public static function getNavigationBadge(): ?string
    {
        $count = ServiceRequest::where('status', 'new')->count();

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Request')->columnSpanFull()->columns(2)->schema([
                TextEntry::make('service')->formatStateUsing(fn ($state) => ServiceRequest::SERVICES[$state] ?? $state),
                TextEntry::make('created_at')->label('Received')->dateTime('d M Y H:i'),
                TextEntry::make('name'),
                TextEntry::make('phone'),
                TextEntry::make('email')->placeholder('—'),
                TextEntry::make('preferred_date')->date('d M Y')->placeholder('—')
                    ->suffix(fn (ServiceRequest $r) => $r->preferred_time ? ' · '.$r->preferred_time : ''),
                TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
            ]),
            Select::make('status')->options(ServiceRequest::STATUSES)->required()->native(false),
            Textarea::make('staff_notes')->label('Internal notes')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Received')->since()->sortable(),
                TextColumn::make('service')->badge()->formatStateUsing(fn ($state) => ServiceRequest::SERVICES[$state] ?? $state),
                TextColumn::make('name')->searchable()->description(fn (ServiceRequest $r) => $r->phone),
                TextColumn::make('preferred_date')->label('Preferred')->date('d M Y')->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->color(fn ($state) => match ($state) { 'new' => 'danger', 'contacted' => 'warning', 'confirmed' => 'success', default => 'gray' })
                    ->formatStateUsing(fn ($state) => ServiceRequest::STATUSES[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('status')->options(ServiceRequest::STATUSES),
                SelectFilter::make('service')->options(ServiceRequest::SERVICES),
            ])
            ->recordActions([EditAction::make()->label('Handle')]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageServiceRequests::route('/')];
    }
}

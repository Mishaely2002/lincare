<?php

namespace App\Filament\Resources\AuditLogs;

use App\Models\AuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ManageRecords;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?int $navigationSort = 9;

    private static function flatten(?array $values): array
    {
        return collect($values ?? [])->map(fn ($v) => is_scalar($v) || $v === null ? (string) ($v ?? '—') : json_encode($v, JSON_UNESCAPED_UNICODE))->all();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('created_at')->label('When')->dateTime('d M Y H:i:s'),
            TextEntry::make('user.name')->label('By')->placeholder('System'),
            TextEntry::make('action'),
            TextEntry::make('auditable_type')->label('Record')
                ->formatStateUsing(fn (AuditLog $r) => class_basename((string) $r->auditable_type).' #'.$r->auditable_id),
            KeyValueEntry::make('old_values')->label('Before')->state(fn (AuditLog $r) => self::flatten($r->old_values)),
            KeyValueEntry::make('new_values')->label('After')->state(fn (AuditLog $r) => self::flatten($r->new_values)),
            TextEntry::make('ip_address')->label('IP address')->placeholder('—'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('user.name')->label('By')->placeholder('System')->searchable(),
                TextColumn::make('action')->badge()->searchable(),
                TextColumn::make('auditable_type')->label('Record')
                    ->formatStateUsing(fn (AuditLog $r) => $r->auditable_type ? class_basename($r->auditable_type).' #'.$r->auditable_id : '—'),
                TextColumn::make('new_values')->label('Details')->limit(70)->wrap()
                    ->state(fn (AuditLog $r) => collect(self::flatten($r->new_values))->map(fn ($v, $k) => "$k: $v")->implode(', ')),
            ])
            ->filters([
                SelectFilter::make('action')->options(fn () => AuditLog::query()->distinct()->orderBy('action')->pluck('action', 'action')->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAuditLogs::route('/')];
    }
}

<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\AuditLogs\AuditLogResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class HistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'auditLogs';

    protected static ?string $title = 'Change history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return AuditLogResource::table($table)->filters([]);
    }
}

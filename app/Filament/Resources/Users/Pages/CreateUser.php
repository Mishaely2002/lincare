<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Services\AuditLogger;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    use SyncsRoles;

    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        // Accounts created by an administrator are active straight away (no activation email).
        $this->record->forceFill(['email_verified_at' => $this->record->email_verified_at ?? now()])->save();
        AuditLogger::log('user.created', $this->record, null, $this->record->only(['name', 'email']));
        $this->syncRoles($this->record);
    }
}

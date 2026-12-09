<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Services\AuditLogger;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use SyncsRoles;

    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->record->is(auth()->user())) {
            unset($data['is_active']); // cannot deactivate yourself
        }

        return $data;
    }

    protected function afterSave(): void
    {
        AuditLogger::logChanges('user.updated', $this->record);
        $this->syncRoles($this->record);
    }
}

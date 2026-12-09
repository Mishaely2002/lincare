<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Access;

trait SyncsRoles
{
    /** Apply role changes server-side, limited to roles the actor may grant. */
    protected function syncRoles(User $user): void
    {
        $requested = (array) ($this->form->getRawState()['role_names'] ?? []);
        $assignable = array_keys(UserResource::assignableRoles());
        $current = $user->getRoleNames()->all();

        // Roles the actor cannot grant are left exactly as they were.
        $protected = array_diff($current, $assignable);
        $new = array_values(array_unique(array_merge(array_intersect($requested, $assignable), $protected)));

        // A super administrator cannot remove their own super-admin role (avoids lock-out).
        if ($user->is(auth()->user()) && in_array(Access::SUPER_ADMIN, $current, true)) {
            $new = array_values(array_unique(array_merge($new, [Access::SUPER_ADMIN])));
        }

        sort($current);
        sort($new);
        if ($current !== $new) {
            $user->syncRoles($new);
            AuditLogger::log('user.roles_changed', $user, ['roles' => $current], ['roles' => $new]);
        }
    }
}

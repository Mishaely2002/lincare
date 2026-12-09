<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Eloquent\Model;

class UserPolicy extends PermissionPolicy
{
    protected ?string $view = 'users.manage';
    protected ?string $manage = 'users.manage';
    protected ?string $delete = null; // deactivate instead of deleting accounts

    public function update(User $user, Model $model): bool
    {
        if (! parent::update($user, $model)) {
            return false;
        }

        // Only a super administrator may edit another super administrator.
        return ! $model->hasRole(Access::SUPER_ADMIN) || $user->hasRole(Access::SUPER_ADMIN);
    }
}

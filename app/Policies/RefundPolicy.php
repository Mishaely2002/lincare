<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RefundPolicy extends PermissionPolicy
{
    protected ?string $view = 'refunds.manage';
    protected ?string $manage = null;
    protected ?string $delete = null;

    public function update(User $user, Model $model): bool
    {
        return false;
    }
}
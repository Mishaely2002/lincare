<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Refunds are created by cancelling a paid order and completed via an action that records proof. */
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
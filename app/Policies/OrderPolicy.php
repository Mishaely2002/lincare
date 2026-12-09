<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Orders are viewed by Customer Care, fulfilment and admins. They are never
 * edited through a form or deleted: every change goes through workflow
 * actions, each guarded by its own permission (see ViewOrder).
 */
class OrderPolicy extends PermissionPolicy
{
    protected ?string $view = 'orders.view';
    protected ?string $manage = null;
    protected ?string $delete = null;

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $model): bool
    {
        return false;
    }
}
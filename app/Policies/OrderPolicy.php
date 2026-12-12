<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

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
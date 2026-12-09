<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Read-only: payments change only through server-side ClickPesa verification. */
class PaymentPolicy extends PermissionPolicy
{
    protected ?string $view = 'payments.view';
    protected ?string $manage = null;
    protected ?string $delete = null;

    public function update(User $user, Model $model): bool
    {
        return false;
    }
}
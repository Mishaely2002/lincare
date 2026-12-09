<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy: each ability maps to a permission string. Subclasses set
 * $view / $manage / $delete; abilities mapped to null are always denied.
 */
abstract class PermissionPolicy
{
    protected ?string $view = null;
    protected ?string $manage = null;
    protected ?string $delete = null;

    protected function allows(User $user, ?string $permission): bool
    {
        return $permission !== null && $user->is_active && $user->can($permission);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, $this->view ?? $this->manage);
    }

    public function view(User $user, Model $model): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, $this->manage);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->allows($user, $this->manage);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->allows($user, $this->delete);
    }

    public function deleteAny(User $user): bool
    {
        return $this->allows($user, $this->delete);
    }

    public function restore(User $user, Model $model): bool
    {
        return $this->allows($user, $this->delete);
    }

    public function restoreAny(User $user): bool
    {
        return $this->allows($user, $this->delete);
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return $this->allows($user, $this->manage);
    }
}

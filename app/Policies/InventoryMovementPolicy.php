<?php

namespace App\Policies;

class InventoryMovementPolicy extends PermissionPolicy
{
    protected ?string $view = 'inventory.view';
    protected ?string $manage = null;
    protected ?string $delete = null;
}

<?php

namespace App\Policies;

class InventoryPolicy extends PermissionPolicy
{
    protected ?string $view = 'inventory.view';
    protected ?string $manage = 'inventory.adjust';
    protected ?string $delete = null;
}

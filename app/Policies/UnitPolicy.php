<?php

namespace App\Policies;

class UnitPolicy extends PermissionPolicy
{
    protected ?string $view = 'categories.manage';
    protected ?string $manage = 'categories.manage';
    protected ?string $delete = null;
}

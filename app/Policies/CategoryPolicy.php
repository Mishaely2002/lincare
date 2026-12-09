<?php

namespace App\Policies;

class CategoryPolicy extends PermissionPolicy
{
    protected ?string $view = 'categories.manage';
    protected ?string $manage = 'categories.manage';
    protected ?string $delete = 'categories.manage';
}

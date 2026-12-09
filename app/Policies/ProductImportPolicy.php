<?php

namespace App\Policies;

class ProductImportPolicy extends PermissionPolicy
{
    protected ?string $view = 'imports.manage';
    protected ?string $manage = 'imports.manage';
    protected ?string $delete = null;
}

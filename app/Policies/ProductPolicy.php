<?php

namespace App\Policies;

class ProductPolicy extends PermissionPolicy
{
    protected ?string $view = 'products.view';
    protected ?string $manage = 'products.manage';
    protected ?string $delete = 'products.publish';
}

<?php

namespace App\Policies;

class PromotionPolicy extends PermissionPolicy
{
    protected ?string $view = 'promotions.manage';
    protected ?string $manage = 'promotions.manage';
    protected ?string $delete = 'promotions.manage';
}

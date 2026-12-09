<?php

namespace App\Policies;

class DeliveryAreaPolicy extends PermissionPolicy
{
    protected ?string $view = 'delivery.manage';
    protected ?string $manage = 'delivery.manage';
    protected ?string $delete = 'delivery.manage';
}
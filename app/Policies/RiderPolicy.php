<?php

namespace App\Policies;

class RiderPolicy extends PermissionPolicy
{
    protected ?string $view = 'riders.manage';
    protected ?string $manage = 'riders.manage';
    protected ?string $delete = null;
}
<?php

namespace App\Policies;

class EmailLogPolicy extends PermissionPolicy
{
    protected ?string $view = 'settings.manage';
    protected ?string $manage = null;
    protected ?string $delete = null;
}

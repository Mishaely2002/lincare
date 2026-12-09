<?php

namespace App\Policies;

class AuditLogPolicy extends PermissionPolicy
{
    protected ?string $view = 'audit.view';
    protected ?string $manage = null;
    protected ?string $delete = null;
}

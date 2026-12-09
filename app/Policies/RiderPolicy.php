<?php

namespace App\Policies;

/** Riders are deactivated, never deleted (their delivery history stays). */
class RiderPolicy extends PermissionPolicy
{
    protected ?string $view = 'riders.manage';
    protected ?string $manage = 'riders.manage';
    protected ?string $delete = null;
}
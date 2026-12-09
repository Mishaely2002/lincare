<?php

namespace App\Policies;

class ServiceRequestPolicy extends PermissionPolicy
{
    protected ?string $view = 'service_requests.manage';
    protected ?string $manage = 'service_requests.manage';
    protected ?string $delete = null;
}

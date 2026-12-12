<?php

namespace App\Policies;

class DailyReportPolicy extends PermissionPolicy
{
    protected ?string $view = 'reports.view';
    protected ?string $manage = null;
    protected ?string $delete = null;
}

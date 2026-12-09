<?php

namespace App\Policies;

/** Email notification logs / report history: administrators with settings.manage only (read-only). */
class DailyReportPolicy extends PermissionPolicy
{
    protected ?string $view = 'settings.manage';
    protected ?string $manage = null;
    protected ?string $delete = null;
}

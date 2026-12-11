<?php

namespace App\Policies;

/** Daily report history: administrators and the Market Boss (reports.view), read-only. */
class DailyReportPolicy extends PermissionPolicy
{
    protected ?string $view = 'reports.view';
    protected ?string $manage = null;
    protected ?string $delete = null;
}

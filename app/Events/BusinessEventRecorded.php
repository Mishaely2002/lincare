<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A business event was stored in notification_events. Dispatched only after
 * the surrounding database transaction commits (never for rolled-back work).
 * Carries the id only, so queued listeners always read fresh data.
 */
class BusinessEventRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $notificationEventId) {}
}

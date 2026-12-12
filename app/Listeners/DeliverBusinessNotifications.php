<?php

namespace App\Listeners;

use App\Events\BusinessEventRecorded;
use App\Models\NotificationEvent;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Contracts\Queue\ShouldQueue;

class DeliverBusinessNotifications implements ShouldQueue
{
    public int $tries = 3;

    public array $backoff = [10, 60];

    public bool $afterCommit = true;

    public function __construct(private NotificationCenter $center) {}

    public function handle(BusinessEventRecorded $recorded): void
    {
        $event = NotificationEvent::with(['order.rider.user', 'order.user', 'subjectUser'])->find($recorded->notificationEventId);
        if ($event) {
            $this->center->deliver($event);
        }
    }
}

<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class LinCareDatabaseNotification extends Notification
{
    public function __construct(public array $payload) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->payload;
    }

    public function databaseType(object $notifiable): string
    {
        return 'lincare.'.($this->payload['lc']['type'] ?? 'event');
    }
}

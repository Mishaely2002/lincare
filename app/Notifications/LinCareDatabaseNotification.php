<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Internal dashboard notification (database channel). The payload is built by
 * App\Services\Notifications\MessageBuilder in Filament's format, so the admin
 * bell shows it directly; the storefront bell (riders, customers) reads the same
 * record. Read/unread state is the standard notifications.read_at column.
 */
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

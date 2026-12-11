<?php

namespace App\Mail;

use App\Mail\Concerns\TracksEmailLog;
use App\Models\NotificationEvent;
use App\Services\Notifications\MessageBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Generic branded email for a notification-engine event. Content comes from
 * MessageBuilder, the same source as the dashboard notification.
 */
class EventNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksEmailLog;

    public int $tries = 5;

    public array $backoff = [30, 120, 600];

    public function __construct(public NotificationEvent $event, public string $audience)
    {
        $this->afterCommit();
    }

    private function message(): array
    {
        $event = $this->event->fresh(['order', 'subjectUser']) ?? $this->event;

        return app(MessageBuilder::class)->content($event, $this->audience);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message()['subject']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.event-notification', with: ['m' => $this->message(), 'audience' => $this->audience]);
    }

    public function rebuildPayload(): array
    {
        return ['notification_event_id' => $this->event->id, 'audience' => $this->audience];
    }

    public static function rebuild(array $payload): ?static
    {
        $event = NotificationEvent::find($payload['notification_event_id'] ?? null);

        return $event ? new static($event, (string) ($payload['audience'] ?? '')) : null;
    }
}

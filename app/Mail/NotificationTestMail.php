<?php

namespace App\Mail;

use App\Mail\Concerns\TracksEmailLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Admin "Send test email" — proves the queue worker and SMTP settings work. No secrets in the body. */
class NotificationTestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksEmailLog;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public string $requestedBy = 'an administrator') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Lin Care Supermarket – Test Email');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notification-test', with: ['requestedBy' => $this->requestedBy, 'sentAt' => now()->timezone(config('notifications.report_timezone'))]);
    }

    public function rebuildPayload(): array
    {
        return ['requested_by' => $this->requestedBy];
    }

    public static function rebuild(array $payload): ?static
    {
        return new static((string) ($payload['requested_by'] ?? 'an administrator'));
    }
}

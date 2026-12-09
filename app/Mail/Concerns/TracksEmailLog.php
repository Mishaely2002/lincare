<?php

namespace App\Mail\Concerns;

use App\Models\EmailLog;
use Throwable;

/**
 * Records each send attempt of a queued mailable in email_logs.
 * - attempts are counted every time the queue worker tries to send
 * - "sent" = the SMTP server accepted the message (not proof of inbox delivery)
 * - a final failure (retries exhausted) is marked "failed" and can be retried from admin
 *
 * Mailables using this trait also implement rebuildPayload()/rebuild() so a
 * failed email can be recreated from ids alone (no personal data in the log).
 */
trait TracksEmailLog
{
    public ?int $emailLogId = null;

    public function trackWith(?int $emailLogId): static
    {
        $this->emailLogId = $emailLogId;

        return $this;
    }

    public function send($mailer)
    {
        EmailLog::attemptStarted($this->emailLogId);

        try {
            $sent = parent::send($mailer);
        } catch (Throwable $e) {
            EmailLog::markAttemptFailed($this->emailLogId, $e);
            throw $e;                      // let the queue apply tries/backoff
        }

        EmailLog::markSent($this->emailLogId, $this->subject);

        return $sent;
    }

    /** Called by the queue when all tries are used up. */
    public function failed(Throwable $e): void
    {
        EmailLog::markFailed($this->emailLogId, $e);
    }
}

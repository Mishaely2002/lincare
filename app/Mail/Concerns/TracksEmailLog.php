<?php

namespace App\Mail\Concerns;

use App\Models\EmailLog;
use Throwable;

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
            throw $e;
        }

        EmailLog::markSent($this->emailLogId, $this->subject);

        return $sent;
    }

    public function failed(Throwable $e): void
    {
        EmailLog::markFailed($this->emailLogId, $e);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

/**
 * One row per queued email. "sent" means the SMTP server accepted the
 * message — it does NOT mean the recipient received or opened it.
 */
class EmailLog extends Model
{
    public const TYPES = [
        'customer_order' => 'Customer · order update',
        'customer_payment' => 'Customer · payment update',
        'customer_delivery' => 'Customer · delivery update',
        'care_payment' => 'Customer Care · payment received',
        'staff_alert' => 'Staff · order alert',
        'rider_assigned' => 'Rider · new assignment',
        'rider_reassigned' => 'Rider · assignment updated',
        'daily_report' => 'Management · daily report',
        'event' => 'Notification engine · event',
        'test' => 'Test email',
    ];

    public const STATUSES = ['queued' => 'Queued', 'sent' => 'Sent (SMTP accepted)', 'failed' => 'Failed'];

    protected $fillable = [
        'notification_type', 'mailable', 'payload', 'recipient_email', 'order_id', 'payment_id', 'notification_event_id', 'reporting_date',
        'subject', 'status', 'attempts', 'error_message', 'dedupe_key', 'retry_of_id', 'sent_at', 'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'reporting_date' => 'date',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->notification_type] ?? $this->notification_type;
    }

    public function canRetry(): bool
    {
        return $this->status === 'failed' && ! static::where('retry_of_id', $this->id)->exists();
    }

    // ── Delivery tracking (called from the TracksEmailLog trait) ──────────

    public static function attemptStarted(?int $id): void
    {
        if ($id) {
            static::whereKey($id)->increment('attempts');
        }
    }

    public static function markSent(?int $id, ?string $subject = null): void
    {
        if ($id) {
            static::whereKey($id)->update(
                ['status' => 'sent', 'sent_at' => now(), 'error_message' => null, 'failed_at' => null]
                + ($subject ? ['subject' => mb_substr($subject, 0, 255)] : [])
            );
        }
    }

    /** A temporary failure; the queue may retry (status stays queued). */
    public static function markAttemptFailed(?int $id, Throwable $e): void
    {
        if ($id) {
            static::whereKey($id)->update(['error_message' => self::safeError($e)]);
        }
    }

    /** Final failure (no retries left). */
    public static function markFailed(?int $id, Throwable|string $e): void
    {
        if ($id) {
            static::whereKey($id)->update(['status' => 'failed', 'failed_at' => now(), 'error_message' => self::safeError($e)]);
        }
    }

    /** Short error text with anything credential-like removed. */
    public static function safeError(Throwable|string $e): string
    {
        $msg = $e instanceof Throwable ? class_basename($e).': '.$e->getMessage() : $e;
        foreach (array_filter([config('mail.mailers.smtp.password'), config('mail.mailers.smtp.username')]) as $secret) {
            $msg = str_replace((string) $secret, '***', $msg);
        }

        return mb_substr(preg_replace('/(password|passwd|pwd|secret|token)\s*[=:]\s*\S+/i', '$1=***', $msg), 0, 1000);
    }
}

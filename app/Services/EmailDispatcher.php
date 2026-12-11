<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\Setting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Single entry point for queued business emails:
 * validate recipient → (optional) de-duplicate → log → queue.
 * Never throws: an email problem must not break an order, payment or report.
 */
class EmailDispatcher
{
    /** Admin on/off switches (Admin → Email notifications). Missing = on. */
    public const TOGGLES = [
        'notify_care_payments' => 'Payment received → Customer Care',
        'notify_daily_report' => 'Daily management report',
        'notify_rider_assigned' => 'Delivery assignment → rider',
        'notify_rider_reassigned' => 'Delivery reassignment → riders',
        'notify_delivery_completed' => 'Delivery completed → customer',
        'notify_customer_orders' => 'Order updates → customer',
        'notify_customer_payments' => 'Payment updates → customer',
        'notify_customer_delivery' => 'Delivery updates → customer',
    ];

    public static function enabled(string $toggle): bool
    {
        $value = Setting::get($toggle);

        return $value === null ? true : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /** A safe, lower-cased address or null (also blocks header injection). */
    public static function cleanAddress(?string $email): ?string
    {
        $email = trim((string) $email);
        if ($email === '' || preg_match('/[\r\n,;<>]/', $email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return mb_strtolower($email);
    }

    /** @return list<string> unique valid addresses from a comma/semicolon/newline list */
    public static function parseList(?string $raw): array
    {
        $parts = preg_split('/[,;\s]+/', (string) $raw) ?: [];

        return array_values(array_unique(array_filter(array_map([self::class, 'cleanAddress'], $parts))));
    }

    /**
     * @param  array{order_id?:?int, payment_id?:?int, reporting_date?:?string, notification_event_id?:?int}  $refs
     */
    public function queue(Mailable $mail, ?string $recipient, string $type, array $refs = [], ?string $dedupeKey = null, ?int $retryOf = null): ?EmailLog
    {
        $to = self::cleanAddress($recipient);
        if (! $to) {
            Log::warning('Email skipped: missing or invalid recipient', ['type' => $type] + $refs);

            return null;
        }

        try {
            $log = EmailLog::create([
                'notification_type' => $type,
                'mailable' => $mail::class,
                'payload' => method_exists($mail, 'rebuildPayload') ? $mail->rebuildPayload() : null,
                'recipient_email' => $to,
                'order_id' => $refs['order_id'] ?? null,
                'payment_id' => $refs['payment_id'] ?? null,
                'notification_event_id' => $refs['notification_event_id'] ?? null,
                'reporting_date' => $refs['reporting_date'] ?? null,
                'status' => 'queued',
                'dedupe_key' => $dedupeKey ? mb_substr($dedupeKey, 0, 191) : null,
                'retry_of_id' => $retryOf,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;                                       // already sent once — no duplicates
        } catch (Throwable $e) {
            Log::error('Email log could not be written', ['type' => $type, 'error' => $e->getMessage()]);
            report($e);

            return null;
        }

        try {
            Mail::to($to)->queue(method_exists($mail, 'trackWith') ? $mail->trackWith($log->id) : $mail);
        } catch (Throwable $e) {
            EmailLog::markFailed($log->id, $e);
            Log::warning('Email could not be queued or sent', ['type' => $type, 'log' => $log->id, 'error' => EmailLog::safeError($e)]);
            report($e);
        }

        return $log->fresh();
    }

    /** Re-queue a failed email as a new log row linked to the original. */
    public function retry(EmailLog $log): ?EmailLog
    {
        $class = $log->mailable;
        if (! $log->canRetry() || ! class_exists($class) || ! method_exists($class, 'rebuild')) {
            return null;
        }

        $mail = $class::rebuild($log->payload ?? []);
        if (! $mail) {
            EmailLog::markFailed($log->id, 'Cannot retry: the related record no longer exists.');

            return null;
        }

        return $this->queue($mail, $log->recipient_email, $log->notification_type, [
            'order_id' => $log->order_id,
            'payment_id' => $log->payment_id,
            'notification_event_id' => $log->notification_event_id,
            'reporting_date' => $log->reporting_date?->toDateString(),
        ], retryOf: $log->id);
    }
}

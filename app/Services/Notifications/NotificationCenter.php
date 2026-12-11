<?php

namespace App\Services\Notifications;

use App\Events\BusinessEventRecorded;
use App\Models\NotificationEvent;
use App\Models\Order;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\LinCareDatabaseNotification;
use App\Services\EmailDispatcher;
use App\Support\Access;
use App\Support\Contact;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * The centralised LinCare notification engine.
 *
 * 1. record(): a business event is stored ONCE (unique event_key) and a
 *    BusinessEventRecorded event is fired after the database transaction commits.
 * 2. The queued listener calls deliver(): recipients are resolved per audience
 *    and each one receives the event on two independent channels —
 *    - email: via EmailDispatcher (validated, logged in email_logs, retryable)
 *    - dashboard: a Laravel database notification (bell, unread count, history)
 *    A failure in one channel never blocks the other.
 * Retries are safe: emails are de-duplicated by dedupe_key and dashboard
 * notifications use a deterministic id, so nothing is sent twice.
 */
class NotificationCenter
{
    private const UUID_NAMESPACE = '6f1b2c4e-8a51-4c1e-9d0a-5b1e4c2a7f30';

    public function __construct(private EmailDispatcher $mailer, private MessageBuilder $messages) {}

    /**
     * Record a business event. Returns null when the event already exists
     * (idempotency) or the type is unknown. Never throws.
     */
    public function record(string $type, string $key, ?Order $order = null, ?User $subject = null, array $data = [], ?User $actor = null): ?NotificationEvent
    {
        if (! NotificationCatalog::has($type)) {
            Log::warning('Unknown notification event type', ['type' => $type]);

            return null;
        }

        try {
            $event = NotificationEvent::create([
                'event_key' => mb_substr($type.':'.$key, 0, 191),
                'type' => $type,
                'order_id' => $order?->id,
                'subject_user_id' => $subject?->id ?? $order?->user_id,
                'actor_id' => $actor?->id,
                'data' => $data ?: null,
            ]);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return null;                                   // this business event was already recorded
            }
            Log::error('Notification event could not be recorded', ['type' => $type, 'error' => $e->getMessage()]);
            report($e);

            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        try {
            event(new BusinessEventRecorded($event->id));       // dispatched after commit, delivered by a queued listener
        } catch (Throwable $e) {
            Log::warning('Notification event could not be dispatched', ['event' => $event->id, 'error' => $e->getMessage()]);
            report($e);
        }

        return $event;
    }

    /** Fan an event out to every recipient on every enabled channel. Safe to call again. */
    public function deliver(NotificationEvent $event): void
    {
        if (! NotificationCatalog::has($event->type)) {
            return;
        }

        foreach (NotificationCatalog::get($event->type)['audiences'] as $audience) {
            foreach ($this->recipients($audience, $event) as $recipient) {
                if ($recipient['user'] && $this->enabled($event, $audience, 'database')) {
                    $this->toDatabase($event, $audience, $recipient['user']);
                }
                if ($recipient['email'] && $this->enabled($event, $audience, 'mail')) {
                    $this->toMail($event, $audience, $recipient['email'], $recipient['user']);
                }
            }
        }

        $event->forceFill(['delivered_at' => now()])->save();
    }

    /** Is a channel switched on for this event (and, for email, any older switch)? */
    public function enabled(NotificationEvent $event, string $audience, string $channel): bool
    {
        $def = NotificationCatalog::get($event->type);
        $value = Setting::get(NotificationCatalog::settingKey($event->type, $channel));
        $on = $value === null ? $def[$channel] : filter_var($value, FILTER_VALIDATE_BOOL);

        if (! $on || $channel !== 'mail') {
            return $on;
        }

        // Existing per-email switches keep working (Admin → Email notifications).
        $legacy = $def['mail_toggle'] ?? null;
        if ($event->type === 'payment.received' && $audience !== 'customer_care') {
            $legacy = null;                                    // that switch is about Customer Care
        }
        if ($event->type === 'rider.assigned' && $event->value('reassigned')) {
            $legacy = 'notify_rider_reassigned';
        }
        if ($event->type === 'customer.order_update') {
            $legacy = NotificationCatalog::CUSTOMER_MAIL_TOGGLES[$event->value('event')] ?? 'notify_customer_orders';
        }

        return $legacy ? EmailDispatcher::enabled($legacy) : true;
    }

    /**
     * @return list<array{user: ?User, email: ?string}>
     */
    public function recipients(string $audience, NotificationEvent $event): array
    {
        $order = $event->order;

        return match ($audience) {
            'customer_care' => $this->staff(Access::CUSTOMER_CARE, EmailDispatcher::enabled('notify_include_care_accounts'), Setting::get('staff_alert_email'), fallbackToSupport: true),
            'market_boss' => $this->staff(Access::MARKET_BOSS, true, Setting::get('market_boss_email')),
            'rider' => $this->rider($order?->rider_id === (int) $event->value('rider_id') ? $order?->rider : null),
            'previous_rider' => $this->rider(Rider::find($event->value('previous_rider_id'))),
            'customer' => $this->customer($event),
            default => [],
        };
    }

    /** Customer Care e-mail addresses right now (shown on the settings page). @return list<string> */
    public function careEmails(): array
    {
        return array_values(array_filter(array_column(
            $this->staff(Access::CUSTOMER_CARE, EmailDispatcher::enabled('notify_include_care_accounts'), Setting::get('staff_alert_email'), true), 'email')));
    }

    /** @return list<string> */
    public function marketBossEmails(): array
    {
        return array_values(array_filter(array_column($this->staff(Access::MARKET_BOSS, true, Setting::get('market_boss_email')), 'email')));
    }

    // ── Channels ─────────────────────────────────────────────────

    private function toDatabase(NotificationEvent $event, string $audience, User $user): void
    {
        try {
            $notification = new LinCareDatabaseNotification($this->messages->database($event, $audience, $user));
            // Deterministic id: a retried delivery hits the primary key instead of duplicating.
            $notification->id = Uuid::uuid5(self::UUID_NAMESPACE, $event->id.'|'.$audience.'|'.$user->id)->toString();
            $user->notifyNow($notification, ['database']);
        } catch (QueryException $e) {
            if (! $this->isDuplicate($e)) {
                Log::warning('Dashboard notification failed', ['event' => $event->id, 'user' => $user->id, 'error' => $e->getMessage()]);
                report($e);
            }
        } catch (Throwable $e) {
            Log::warning('Dashboard notification failed', ['event' => $event->id, 'user' => $user->id, 'error' => $e->getMessage()]);
            report($e);
        }
    }

    private function toMail(NotificationEvent $event, string $audience, string $email, ?User $user): void
    {
        try {
            [$mailable, $logType] = $this->messages->mailable($event, $audience, $user);
            if (! $mailable) {
                return;
            }
            $this->mailer->queue($mailable, $email, $logType, [
                'order_id' => $event->order_id,
                'payment_id' => $event->type === 'payment.received' ? $event->order?->successfulPayment()->value('id') : null,
                'notification_event_id' => $event->id,
            ], dedupeKey: 'evt:'.$event->id.':'.$audience.':'.mb_strtolower($email));
        } catch (Throwable $e) {
            Log::warning('Notification email failed', ['event' => $event->id, 'error' => $e->getMessage()]);
            report($e);
        }
    }

    // ── Recipients ───────────────────────────────────────────────

    /** @return list<array{user: ?User, email: ?string}> */
    private function staff(string $role, bool $includeAccounts, ?string $extraEmails, bool $fallbackToSupport = false): array
    {
        $users = collect();
        if ($includeAccounts) {
            try {
                $users = User::role($role)->where('is_active', true)->get();
            } catch (Throwable) {
                $users = collect();                            // role not seeded yet
            }
        }

        $out = [];
        foreach ($users as $user) {
            $out[mb_strtolower($user->email)] = ['user' => $user, 'email' => EmailDispatcher::cleanAddress($user->email)];
        }

        $extra = EmailDispatcher::parseList($extraEmails);
        if ($out === [] && $extra === [] && $fallbackToSupport) {
            $extra = EmailDispatcher::parseList(Contact::email());   // nobody configured: support inbox (previous behaviour)
        }
        foreach ($extra as $email) {
            if (! isset($out[$email])) {
                // An extra address that belongs to an active staff account also gets the dashboard notification.
                $account = User::where('email', $email)->where('is_active', true)->first();
                $out[$email] = ['user' => $account?->isStaff() ? $account : null, 'email' => $email];
            }
        }

        return array_values($out);
    }

    /** @return list<array{user: ?User, email: ?string}> */
    private function rider(?Rider $rider): array
    {
        $user = $rider?->user;
        if (! $rider || ! $user || ! $user->is_active) {
            return [];
        }

        return [['user' => $user, 'email' => EmailDispatcher::cleanAddress($user->email)]];
    }

    /** @return list<array{user: ?User, email: ?string}> */
    private function customer(NotificationEvent $event): array
    {
        $order = $event->order;
        $user = $order?->user ?? $event->subjectUser;
        $email = EmailDispatcher::cleanAddress($order?->customer_email ?? $user?->email);

        return $user || $email ? [['user' => $user, 'email' => $email]] : [];
    }

    private function isDuplicate(QueryException $e): bool
    {
        return in_array($e->errorInfo[1] ?? null, [1062, 19], true) || str_contains($e->getMessage(), 'UNIQUE');
    }
}

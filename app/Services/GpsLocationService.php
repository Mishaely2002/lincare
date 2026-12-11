<?php

namespace App\Services;

use App\Events\OrderLocationChanged;
use App\Models\DeliveryGpsLocation;
use App\Models\DeliveryLocationVerification;
use App\Models\LocationAccessLog;
use App\Models\LocationSharingSession;
use App\Models\LocationUpdate;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\NotificationCenter;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Throwable;

/**
 * Customer GPS delivery location: sharing a pin, Customer Care verification, customer-controlled
 * live sharing, who may see it, and the access trail. Coordinates are only ever returned to the
 * owning customer, the assigned rider (active delivery) and Customer Care — never put in URLs,
 * emails or notification texts.
 */
class GpsLocationService
{
    /** A pin can be shared / replaced while the order is still on its way. */
    public const SHAREABLE = ['pending_payment', 'awaiting_customer_care_confirmation', 'confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'];

    /** Live sharing only for paid orders that are being prepared or delivered. */
    public const LIVE = ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'];

    /** The rider sees the location only while the delivery is active. */
    public const RIDER_ACTIVE = ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'];

    public const FINAL = ['delivered', 'completed', 'cancelled'];

    public function __construct(private NotificationCenter $center) {}

    // ── Who may see / change it ──────────────────────────────────

    public function isOwner(User $user, Order $order): bool
    {
        return $order->user_id !== null && $order->user_id === $user->id;
    }

    public function isAssignedRider(User $user, Order $order): bool
    {
        $rider = $user->rider;

        return $rider && $rider->is_active && $user->is_active && $order->rider_id === $rider->id
            && in_array($order->status, self::RIDER_ACTIVE, true);
    }

    public function isCareStaff(User $user): bool
    {
        return $user->is_active && ($user->can('orders.care') || $user->can('orders.manage'));
    }

    /** Staff and the assigned rider (customers see their own pin on their order page only). */
    public function canViewLocation(User $user, Order $order): bool
    {
        return $this->isCareStaff($user) || $this->isAssignedRider($user, $order);
    }

    // ── Sharing a pin ────────────────────────────────────────────

    /**
     * Save a GPS pin for the order (replaces the previous one). $data: latitude, longitude, accuracy, landmark, directions, captured_at.
     */
    public function share(Order $order, User $by, array $data, string $source = 'order_page'): DeliveryGpsLocation
    {
        if ($source !== 'care' && ! $this->isOwner($by, $order)) {
            throw new DomainException('You can only share a location for your own order.');
        }
        if (! in_array($order->status, self::SHAREABLE, true)) {
            throw new DomainException('This order is no longer waiting for delivery, so its location cannot be changed.');
        }
        [$lat, $lng, $accuracy] = $this->point($data);

        $location = DB::transaction(function () use ($order, $by, $data, $source, $lat, $lng, $accuracy) {
            Order::whereKey($order->id)->lockForUpdate()->first();
            DeliveryGpsLocation::where('order_id', $order->id)->where('is_current', true)->get()
                ->each(fn (DeliveryGpsLocation $old) => $old->forceFill([
                    'is_current' => false,
                    'verification_status' => $old->verification_status === 'pending' ? 'superseded' : $old->verification_status,
                ])->save());

            return DeliveryGpsLocation::create([
                'order_id' => $order->id,
                'user_id' => $by->id,
                'latitude' => $lat,
                'longitude' => $lng,
                'accuracy_m' => $accuracy,
                'landmark' => $this->text($data['landmark'] ?? null, 255),
                'directions' => $this->text($data['directions'] ?? null, 1000),
                'source' => $source,
                'verification_status' => $source === 'care' ? 'approved' : 'pending',
                'is_current' => true,
                'captured_at' => $this->capturedAt($data['captured_at'] ?? null),
            ]);
        });

        $order->unsetRelation('currentGpsLocation');
        $this->logAccess($order, $by, $source === 'care' ? 'verify' : 'share', throttle: false);
        AuditLogger::log('delivery.gps_shared', $order, null, [
            'gps_location_id' => $location->id, 'source' => $source, 'accuracy_m' => $location->accuracy_m,
        ]);
        $this->broadcast($order, 'pin', ['pin' => $location->toMapPoint()]);

        // Customer Care (and the rider, if assigned) are told about pins on paid orders. A pin shared
        // during checkout is shown with the new-order alert instead, so it is not announced separately.
        if ($source === 'order_page' && $order->isPaid()) {
            $this->center->record('location.gps_shared', 'gps:'.$location->id, $order, $by, [
                'gps_location_id' => $location->id,
                'accuracy_m' => $location->accuracy_m,
                'rider_id' => $order->rider_id,
            ], $by);
        }

        return $location;
    }

    // ── Customer Care verification ───────────────────────────────

    /**
     * Approve or reject the current pin. On approval the telephone-based confirmation record can be
     * completed at the same time (same rules as "Record location confirmation").
     *
     * @param  array{notes?:?string, confirmed_address?:?string, delivery_area_id?:?int, landmark?:?string, additional_directions?:?string, confirm_location?:bool}  $data
     */
    public function verify(DeliveryGpsLocation $location, User $staff, string $decision, array $data = []): DeliveryLocationVerification
    {
        if (! $this->isCareStaff($staff)) {
            throw new DomainException('Only Customer Care can verify delivery locations.');
        }
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new DomainException('Choose approve or reject.');
        }
        $order = $location->order;
        if (! $location->is_current) {
            throw new DomainException('The customer has shared a newer location. Refresh the page and verify that one.');
        }
        if (in_array($order->status, self::FINAL, true)) {
            throw new DomainException('This order is finished.');
        }
        $notes = $this->text($data['notes'] ?? null, 1000);
        if ($decision === 'rejected' && blank($notes)) {
            throw new DomainException('Tell the customer why the location was rejected.');
        }

        $corrections = array_filter([
            'confirmed_address' => $this->text($data['confirmed_address'] ?? null, 255),
            'landmark' => $this->text($data['landmark'] ?? null, 255),
            'additional_directions' => $this->text($data['additional_directions'] ?? null, 1000),
            'delivery_area_id' => $data['delivery_area_id'] ?? null,
        ], fn ($v) => filled($v));

        $verification = DB::transaction(function () use ($location, $staff, $decision, $notes, $corrections, $data, $order) {
            $location->forceFill(['verification_status' => $decision])->save();
            $verification = DeliveryLocationVerification::create([
                'order_id' => $order->id,
                'gps_location_id' => $location->id,
                'decision' => $decision,
                'notes' => $notes,
                'corrections' => $corrections ?: null,
                'verified_by' => $staff->id,
            ]);

            if ($decision === 'approved' && ! empty($data['confirm_location'])) {
                app(DeliveryCoordinator::class)->recordConfirmation($order, [
                    'status' => 'location_confirmed',
                    'confirmed_address' => $corrections['confirmed_address'] ?? null,
                    'delivery_area_id' => $corrections['delivery_area_id'] ?? $order->locationConfirmation?->delivery_area_id ?? $order->delivery_area_id,
                    'landmark' => $corrections['landmark'] ?? $location->landmark ?? $order->locationConfirmation?->landmark ?? $order->landmark,
                    'additional_directions' => $corrections['additional_directions'] ?? $location->directions ?? $order->locationConfirmation?->additional_directions,
                    'alternative_contact_number' => $order->locationConfirmation?->alternative_contact_number,
                    'contact_notes' => trim('GPS location verified on the map. '.($notes ?? '')),
                    'confirmed_at' => now(),
                ], $staff);
            }

            return $verification;
        });

        $this->logAccess($order, $staff, 'verify', throttle: false);
        AuditLogger::log('delivery.gps_'.$decision, $order, null, ['gps_location_id' => $location->id, 'notes' => $notes]);
        $this->broadcast($order, 'pin', ['pin' => $location->fresh()->toMapPoint()]);

        $this->center->record('location.gps_'.($decision === 'approved' ? 'verified' : 'rejected'), 'gps:'.$location->id.':'.$verification->id, $order, null, [
            'gps_location_id' => $location->id, 'notes' => $notes, 'rider_id' => $order->rider_id,
        ], $staff);

        return $verification;
    }

    // ── Live sharing ─────────────────────────────────────────────

    public function startLive(Order $order, User $customer): LocationSharingSession
    {
        if (! $this->isOwner($customer, $order)) {
            throw new DomainException('You can only share your location for your own order.');
        }
        if (! in_array($order->status, self::LIVE, true)) {
            throw new DomainException('Live location can be shared once your paid order is being prepared or is on its way.');
        }

        $session = DB::transaction(function () use ($order, $customer) {
            Order::whereKey($order->id)->lockForUpdate()->first();
            LocationSharingSession::where('order_id', $order->id)->where('status', 'active')
                ->update(['status' => 'stopped', 'stop_reason' => 'replaced', 'stopped_at' => now(), 'updated_at' => now()]);

            return LocationSharingSession::create([
                'order_id' => $order->id,
                'user_id' => $customer->id,
                'status' => 'active',
                'started_at' => now(),
                'expires_at' => now()->addMinutes(max(5, (int) config('gps.live.session_minutes', 60))),
            ]);
        });

        $this->logAccess($order, $customer, 'live_start', throttle: false);
        AuditLogger::log('delivery.live_started', $order, null, ['session_id' => $session->id, 'expires_at' => $session->expires_at->toIso8601String()]);
        $this->broadcast($order, 'live_state', $this->liveState($session));
        if ($order->rider_id) {
            $this->center->record('location.live_started', 'live:'.$session->id, $order, $customer, ['rider_id' => $order->rider_id, 'session_id' => $session->id], $customer);
        }

        return $session;
    }

    /**
     * Store one live point. Too-frequent or unmoved points are ignored (not an error), so a chatty
     * browser cannot flood the database or the riders' maps.
     *
     * @return array{stored:bool, reason:?string, session:LocationSharingSession}
     */
    public function pushLive(Order $order, User $customer, array $data): array
    {
        $session = $this->activeSessionFor($order, $customer);
        [$lat, $lng, $accuracy] = $this->point($data);

        $lock = Cache::lock('gps-live:'.$session->id, 5);
        if (! $lock->get()) {
            return ['stored' => false, 'reason' => 'busy', 'session' => $session];
        }

        try {
            $session->refresh();
            $now = now();
            if ($session->last_update_at && $session->last_update_at->diffInSeconds($now, true) < (int) config('gps.live.min_interval_seconds', 5)) {
                return ['stored' => false, 'reason' => 'too_soon', 'session' => $session];
            }
            if ($session->last_update_at && $session->last_latitude !== null
                && self::distanceM($session->last_latitude, $session->last_longitude, $lat, $lng) < (int) config('gps.live.min_movement_m', 8)
                && $session->last_update_at->diffInSeconds($now, true) < (int) config('gps.live.heartbeat_seconds', 60)) {
                return ['stored' => false, 'reason' => 'unchanged', 'session' => $session];
            }

            DB::transaction(function () use ($session, $order, $lat, $lng, $accuracy, $data, $now) {
                LocationUpdate::create([
                    'session_id' => $session->id,
                    'order_id' => $order->id,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy_m' => $accuracy,
                    'heading' => isset($data['heading']) && is_numeric($data['heading']) ? max(0, min(360, (float) $data['heading'])) : null,
                    'speed_mps' => isset($data['speed']) && is_numeric($data['speed']) ? max(0, min(9999, (float) $data['speed'])) : null,
                    'captured_at' => $this->capturedAt($data['captured_at'] ?? null),
                ]);
                $session->forceFill([
                    'last_latitude' => $lat, 'last_longitude' => $lng, 'last_accuracy_m' => $accuracy,
                    'last_update_at' => $now, 'update_count' => $session->update_count + 1,
                ])->save();
            });
        } finally {
            $lock->release();
        }

        $this->broadcast($order, 'live', $this->liveState($session));

        return ['stored' => true, 'reason' => null, 'session' => $session];
    }

    public function stopLive(Order $order, User $customer, string $reason = 'customer'): void
    {
        if (! $this->isOwner($customer, $order)) {
            throw new DomainException('You can only stop sharing for your own order.');
        }
        $sessions = LocationSharingSession::where('order_id', $order->id)->where('status', 'active')->get();
        foreach ($sessions as $session) {
            $session->forceFill(['status' => 'stopped', 'stop_reason' => $reason, 'stopped_at' => now()])->save();
            $this->broadcast($order, 'live_state', $this->liveState($session));
        }
        if ($sessions->isNotEmpty()) {
            $this->logAccess($order, $customer, 'live_stop', throttle: false);
            AuditLogger::log('delivery.live_stopped', $order, null, ['reason' => $reason]);
        }
    }

    /** Delivery finished or cancelled: stop any live sharing immediately. */
    public function endSessionsFor(Order $order, string $reason): int
    {
        $sessions = LocationSharingSession::where('order_id', $order->id)->where('status', 'active')->get();
        foreach ($sessions as $session) {
            $session->forceFill(['status' => 'ended', 'stop_reason' => $reason, 'stopped_at' => now()])->save();
            $this->broadcast($order, 'live_state', $this->liveState($session));
        }

        return $sessions->count();
    }

    /** Scheduled: mark sessions past their expiry time as expired. */
    public function expireStale(): int
    {
        $sessions = LocationSharingSession::where('status', 'active')->where('expires_at', '<=', now())->get();
        foreach ($sessions as $session) {
            $session->forceFill(['status' => 'expired', 'stop_reason' => 'time limit', 'stopped_at' => now()])->save();
            $this->broadcast($session->order, 'live_state', $this->liveState($session));
        }

        return $sessions->count();
    }

    /** Scheduled: delete old live trail points (privacy). */
    public function prune(): int
    {
        return LocationUpdate::where('created_at', '<', now()->subDays(max(1, (int) config('gps.retention_days', 30))))->delete();
    }

    // ── What the rider / Customer Care maps receive ──────────────

    /** JSON for the rider / Customer Care map (polling fallback and first paint). */
    public function feed(Order $order, User $viewer, string $action = 'live_feed'): array
    {
        if (! $this->canViewLocation($viewer, $order)) {
            throw new DomainException('Not allowed.');
        }
        $this->logAccess($order, $viewer, $action);
        $order->loadMissing(['currentGpsLocation', 'locationConfirmation']);
        $session = $order->sharingSessions()->first();
        if ($session && $session->status === 'active' && ! $session->expires_at->isFuture()) {
            $this->expireStale();
            $session->refresh();
        }

        return [
            'order' => $order->order_number,
            'pin' => $order->currentGpsLocation?->toMapPoint(),
            'live' => $session ? $this->liveState($session) : null,
            'poll_seconds' => (int) config('gps.live.poll_seconds', 10),
            'server_time' => now()->toIso8601String(),
        ];
    }

    public function liveState(LocationSharingSession $session): array
    {
        return [
            'session' => $session->id,
            'status' => $session->isLive() ? 'active' : ($session->status === 'active' ? 'expired' : $session->status),
            'status_label' => $session->isLive() ? 'Sharing live' : $session->statusLabel(),
            'expires_at' => $session->expires_at?->toIso8601String(),
            'point' => $session->lastPoint(),
        ];
    }

    // ── Access trail ─────────────────────────────────────────────

    /** Record a location access. Repeated polling by the same person is logged at most every 10 minutes. */
    public function logAccess(Order $order, ?User $user, string $action, bool $throttle = true): void
    {
        if ($throttle && ! Cache::add('gps-access:'.$order->id.':'.($user?->id ?? 0).':'.$action, 1, 600)) {
            return;
        }
        try {
            LocationAccessLog::create([
                'order_id' => $order->id,
                'user_id' => $user?->id,
                'role' => $user?->getRoleNames()->first(),
                'action' => mb_substr($action, 0, 40),
                'ip_address' => app()->runningInConsole() ? null : Request::ip(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ── Helpers ──────────────────────────────────────────────────

    /** @return array{0: float, 1: float, 2: ?float} validated latitude, longitude, accuracy (m) */
    public function point(array $data): array
    {
        $lat = $data['latitude'] ?? null;
        $lng = $data['longitude'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            throw new DomainException('The location could not be read. Please try again.');
        }
        $lat = round((float) $lat, 7);
        $lng = round((float) $lng, 7);
        $b = config('gps.bounds');
        if ($lat < $b['lat_min'] || $lat > $b['lat_max'] || $lng < $b['lng_min'] || $lng > $b['lng_max']) {
            throw new DomainException('That location is outside our delivery area. Please share your location from where the order should be delivered.');
        }
        $accuracy = isset($data['accuracy']) && is_numeric($data['accuracy']) ? round(max(0, (float) $data['accuracy']), 1) : null;
        if ($accuracy !== null && $accuracy > (int) config('gps.max_accuracy_m', 3000)) {
            throw new DomainException('Your location is not precise enough (about '.number_format($accuracy).' m). Turn on GPS / location services, go near a window or outside, and try again.');
        }

        return [$lat, $lng, $accuracy];
    }

    public static function distanceM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    private function activeSessionFor(Order $order, User $customer): LocationSharingSession
    {
        if (! $this->isOwner($customer, $order)) {
            throw new DomainException('You can only share your location for your own order.');
        }
        if (in_array($order->status, self::FINAL, true)) {
            $this->endSessionsFor($order, 'order '.$order->status);
            throw new DomainException('ended');
        }
        $session = LocationSharingSession::where('order_id', $order->id)->where('user_id', $customer->id)
            ->where('status', 'active')->latest('id')->first();
        if (! $session) {
            throw new DomainException('stopped');
        }
        if (! $session->expires_at->isFuture()) {
            $this->expireStale();
            throw new DomainException('expired');
        }

        return $session;
    }

    private function broadcast(Order $order, string $kind, array $payload): void
    {
        // Real-time is a bonus: if the WebSocket server is down, maps still refresh by polling.
        try {
            broadcast(new OrderLocationChanged($order->id, $kind, $payload));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function text(mixed $value, int $max): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** Browser fix time (ms since epoch), accepted only if it is recent. */
    private function capturedAt(mixed $ms): Carbon
    {
        if (is_numeric($ms)) {
            $at = Carbon::createFromTimestampMs((int) $ms)->setTimezone(config('app.timezone'));
            if ($at->between(now()->subHour(), now()->addMinutes(2))) {
                return $at;
            }
        }

        return now();
    }
}

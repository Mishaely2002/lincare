<?php

namespace App\Services;

use App\Models\DeliveryArea;
use App\Models\DeliveryCommunication;
use App\Models\DeliveryLocationConfirmation;
use App\Models\Order;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\NotificationCenter;
use App\Support\Phone;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Delivery location coordination by telephone (no maps, SMS or WhatsApp):
 * Customer Care confirms the location with the customer, the rider records
 * contact outcomes, and problems go back to Customer Care. Every step is kept
 * in delivery_communications and the audit log.
 */
class DeliveryCoordinator
{
    /** What Customer Care can ask the customer to send. */
    public const REQUEST_ITEMS = [
        'exact_location' => 'Exact location',
        'landmark' => 'Nearby landmark',
        'building' => 'House or building identification',
        'directions' => 'Additional delivery directions',
    ];

    /** Rider contact outcomes → [new rider status, report to Customer Care as delivery.issue reason]. */
    public const RIDER_OUTCOMES = [
        'reached' => ['contacted', null],
        'location_confirmed' => ['location_confirmed', null],
        'unreachable' => ['contact_pending', 'unreachable'],
        'location_unclear' => ['contacted', 'location_unclear'],
        'address_changed' => ['contacted', 'address_changed'],
    ];

    public function __construct(private NotificationCenter $center) {}

    /** Is a confirmed location required before dispatch? (Admin → Store settings; on by default.) */
    public static function confirmationRequired(): bool
    {
        $value = Setting::get('require_location_confirmation');

        return $value === null ? true : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /** Create the "awaiting confirmation" record for a new order (idempotent). */
    public function open(Order $order): DeliveryLocationConfirmation
    {
        return DeliveryLocationConfirmation::firstOrCreate(['order_id' => $order->id], [
            'customer_id' => $order->user_id,
            'delivery_area_id' => $order->delivery_area_id,
            'district' => $order->district,
            'ward' => $order->ward,
            'landmark' => $order->landmark,
        ]);
    }

    /** Throw unless the order's delivery location is confirmed (when the business rule is on). */
    public function ensureConfirmed(Order $order, string $action): void
    {
        if (self::confirmationRequired() && ! $order->locationConfirmed()) {
            throw new DomainException("Confirm the customer's delivery location with the customer before you {$action}.");
        }
    }

    /**
     * Customer Care records the result of a call.
     *
     * @param  array{status:string, confirmed_address?:?string, delivery_area_id?:?int, landmark?:?string,
     *     additional_directions?:?string, alternative_contact_number?:?string, contact_notes?:?string, confirmed_at?:mixed}  $data
     */
    public function recordConfirmation(Order $order, array $data, User $by): DeliveryLocationConfirmation
    {
        $status = $data['status'];
        if (! isset(DeliveryLocationConfirmation::STATUSES[$status]) || $status === 'awaiting') {
            throw new DomainException('Choose the result of the call.');
        }
        if (in_array($order->status, ['out_for_delivery', 'delivered', 'completed', 'cancelled'], true)) {
            throw new DomainException('This order is no longer waiting for delivery.');
        }
        $alt = trim((string) ($data['alternative_contact_number'] ?? ''));
        if ($alt !== '' && ! Phone::isValid($alt)) {
            throw new DomainException('The alternative telephone number is not valid.');
        }
        if ($status === 'location_confirmed' && blank($data['confirmed_address'] ?? null)) {
            throw new DomainException('Enter the confirmed address before marking the location as confirmed.');
        }

        $area = ! empty($data['delivery_area_id']) ? DeliveryArea::find($data['delivery_area_id']) : null;

        return DB::transaction(function () use ($order, $data, $by, $status, $alt, $area) {
            $record = $this->open($order);
            $before = $record->only(['location_confirmation_status', 'confirmed_address', 'landmark', 'additional_directions', 'alternative_contact_number']);

            $record->fill([
                'location_confirmation_status' => $status,
                'confirmed_address' => $this->clean($data['confirmed_address'] ?? null) ?? $record->confirmed_address,
                'delivery_area_id' => $area?->id ?? $record->delivery_area_id,
                'district' => $area?->district ?? $record->district,
                'ward' => $area?->ward ?? $record->ward,
                'landmark' => $this->clean($data['landmark'] ?? null) ?? $record->landmark,
                'additional_directions' => $this->clean($data['additional_directions'] ?? null) ?? $record->additional_directions,
                'alternative_contact_number' => $alt !== '' ? $alt : $record->alternative_contact_number,
                'contact_notes' => $this->clean($data['contact_notes'] ?? null) ?? $record->contact_notes,
                'confirmed_by' => $by->id,
                'confirmed_at' => ! empty($data['confirmed_at']) ? \Illuminate\Support\Carbon::parse($data['confirmed_at']) : now(),
            ])->save();

            $this->log($order, 'call', match ($status) {
                'location_confirmed' => 'location_confirmed',
                'unreachable' => 'unreachable',
                'needs_correction' => 'needs_correction',
                default => 'reached',
            }, $data['contact_notes'] ?? null, $by);

            AuditLogger::log('delivery.location_recorded', $order, $before,
                $record->only(['location_confirmation_status', 'confirmed_address', 'landmark', 'additional_directions', 'alternative_contact_number']));

            return $record;
        });
    }

    /**
     * Email the customer asking for more location details.
     *
     * @param  list<string>  $items  keys of REQUEST_ITEMS
     */
    public function requestDetails(Order $order, array $items, ?string $message, User $by): void
    {
        if (! $order->customer_email) {
            throw new DomainException('This order has no customer email address.');
        }
        $items = array_values(array_intersect($items, array_keys(self::REQUEST_ITEMS)));
        if ($items === [] && blank($message)) {
            throw new DomainException('Choose what to ask the customer for, or write a message.');
        }

        $communication = DB::transaction(function () use ($order, $items, $message, $by) {
            $this->open($order);

            return $this->log($order, 'email', 'details_requested',
                'Asked for: '.(implode(', ', array_map(fn ($k) => self::REQUEST_ITEMS[$k], $items)) ?: '—').($message ? "\n".$message : ''), $by);
        });

        AuditLogger::log('delivery.location_requested', $order, null, ['items' => $items]);
        $this->center->record('location.request', 'order:'.$order->id.':'.$communication->id, $order,
            data: ['items' => $items, 'message' => $message ? mb_substr($message, 0, 1000) : null], actor: $by);
    }

    /** The assigned rider records the outcome of contacting the customer. */
    public function riderContact(Order $order, Rider $rider, string $outcome, ?string $notes, ?string $directions, User $by): void
    {
        $this->assertRider($order, $rider);
        if (! isset(self::RIDER_OUTCOMES[$outcome])) {
            throw new DomainException('Choose what happened when you contacted the customer.');
        }
        if (! in_array($order->status, ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'], true)) {
            throw new DomainException('This delivery is not active.');
        }
        [$riderStatus, $issue] = self::RIDER_OUTCOMES[$outcome];
        if ($issue && blank($notes)) {
            throw new DomainException('Please describe the problem so Customer Care can help.');
        }

        $communication = DB::transaction(function () use ($order, $rider, $outcome, $notes, $directions, $by, $riderStatus) {
            // A delivery already on the road keeps its "out for delivery" status.
            if ($order->status !== 'out_for_delivery') {
                $order->forceFill(['rider_status' => $riderStatus])->save();
            }
            if (filled($directions)) {
                $record = $this->open($order);
                $record->forceFill(['additional_directions' => trim(($record->additional_directions ? $record->additional_directions."\n" : '').'Rider: '.trim($directions))])->save();
            }

            return $this->log($order, 'rider_report', $outcome, trim(($notes ?? '').(filled($directions) ? "\nDirections: ".$directions : '')) ?: null, $by, $rider);
        });

        AuditLogger::log('delivery.rider_contact', $order, null, ['outcome' => $outcome, 'rider_id' => $rider->id]);
        if ($issue) {
            $this->reportIssue($order, $rider, $issue, $notes, $communication->id);
        }
    }

    /** Delivery could not be completed (the order goes back to "ready for dispatch"). */
    public function riderFailed(Order $order, Rider $rider, string $notes, User $by): void
    {
        $this->assertRider($order, $rider);
        $order->forceFill(['rider_status' => 'failed'])->save();
        $communication = $this->log($order, 'rider_report', 'delivery_failed', $notes, $by, $rider);
        AuditLogger::log('delivery.failed', $order, null, ['rider_id' => $rider->id, 'note' => $notes]);
        $this->reportIssue($order, $rider, 'delivery_failed', $notes, $communication->id);
    }

    /** The rider brought the items back after a failed delivery. */
    public function riderReturned(Order $order, Rider $rider, ?string $notes, User $by): void
    {
        $this->assertRider($order, $rider);
        if ($order->rider_status !== 'failed') {
            throw new DomainException('Only a failed delivery can be returned to the store.');
        }
        $order->forceFill(['rider_status' => 'returned'])->save();
        $this->log($order, 'rider_report', 'returned_to_store', $notes, $by, $rider);
        AuditLogger::log('delivery.returned_to_store', $order, null, ['rider_id' => $rider->id]);
    }

    public function log(Order $order, string $type, string $status, ?string $notes, ?User $by, ?Rider $rider = null): DeliveryCommunication
    {
        return DeliveryCommunication::create([
            'order_id' => $order->id,
            'rider_id' => $rider?->id ?? ($type === 'rider_report' ? $order->rider_id : null),
            'customer_id' => $order->user_id,
            'communication_type' => $type,
            'communication_status' => $status,
            'notes' => $notes ? mb_substr(trim($notes), 0, 2000) : null,
            'created_by' => $by?->id,
        ]);
    }

    private function reportIssue(Order $order, Rider $rider, string $reason, ?string $notes, int $communicationId): void
    {
        $this->center->record('delivery.issue', 'order:'.$order->id.':'.$communicationId, $order,
            data: ['reason' => $reason, 'notes' => $notes ? mb_substr($notes, 0, 500) : null, 'rider_id' => $rider->id], actor: $rider->user);
    }

    private function assertRider(Order $order, Rider $rider): void
    {
        if (! $order->rider_id || $order->rider_id !== $rider->id) {
            throw new DomainException('This delivery is not assigned to you.');
        }
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

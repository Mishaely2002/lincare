<?php

namespace App\Services\Notifications;

final class NotificationCatalog
{
    public const AUDIENCES = [
        'customer_care' => 'Customer Care',
        'market_boss' => 'Market Boss',
        'rider' => 'Assigned rider',
        'previous_rider' => 'Previous rider',
        'customer' => 'Customer',
    ];

    public const EVENTS = [
        'customer.registered' => ['label' => 'New customer registration', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'cart.activity' => ['label' => 'Cart activity (first item a customer adds each day)', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => false, 'database' => true],
        'checkout.started' => ['label' => 'Customer started checkout', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'order.placed' => ['label' => 'New order — confirm delivery location', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'order.free_delivery' => ['label' => 'Order qualified for free delivery', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'payment.received' => ['label' => 'Payment received (verified by ClickPesa)', 'group' => 'Customer Care & Market Boss', 'audiences' => ['customer_care', 'market_boss'], 'mail' => true, 'database' => true, 'mail_toggle' => 'notify_care_payments'],
        'payment.late' => ['label' => 'Payment received after the payment window', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'order.flagged' => ['label' => 'Order flagged', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'order.escalated' => ['label' => 'Order escalated', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'order.ready_for_dispatch' => ['label' => 'Order ready for dispatch', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'order.cancelled' => ['label' => 'Order cancelled', 'group' => 'Customer Care & Market Boss', 'audiences' => ['customer_care', 'market_boss'], 'mail' => true, 'database' => true],
        'refund.recorded' => ['label' => 'Refund needed', 'group' => 'Customer Care & Market Boss', 'audiences' => ['customer_care', 'market_boss'], 'mail' => true, 'database' => true],
        'refund.completed' => ['label' => 'Refund completed', 'group' => 'Customer Care & Market Boss', 'audiences' => ['customer_care', 'market_boss'], 'mail' => true, 'database' => true],
        'delivery.issue' => ['label' => 'Rider reported a delivery problem', 'group' => 'Customer Care', 'audiences' => ['customer_care'], 'mail' => true, 'database' => true],
        'location.gps_shared' => ['label' => 'Customer shared a GPS delivery location (verify it)', 'group' => 'Customer Care', 'audiences' => ['customer_care', 'rider'], 'mail' => true, 'database' => true],
        'location.live_started' => ['label' => 'Customer started sharing live location', 'group' => 'Riders', 'audiences' => ['rider', 'customer_care'], 'mail' => false, 'database' => true],

        'order.delivered' => ['label' => 'Delivery completed', 'group' => 'Market Boss', 'audiences' => ['market_boss'], 'mail' => true, 'database' => true],
        'order.completed' => ['label' => 'Sale completed', 'group' => 'Market Boss', 'audiences' => ['market_boss'], 'mail' => true, 'database' => true],

        'rider.assigned' => ['label' => 'New delivery assigned → rider', 'group' => 'Riders', 'audiences' => ['rider'], 'mail' => true, 'database' => true, 'mail_toggle' => 'notify_rider_assigned'],
        'rider.unassigned' => ['label' => 'Delivery reassigned → previous rider', 'group' => 'Riders', 'audiences' => ['previous_rider'], 'mail' => true, 'database' => true, 'mail_toggle' => 'notify_rider_reassigned'],

        'customer.order_update' => ['label' => 'Order, payment and delivery updates → customer', 'group' => 'Customers', 'audiences' => ['customer'], 'mail' => true, 'database' => true],
        'location.gps_verified' => ['label' => 'GPS location verified → customer & rider', 'group' => 'Customers', 'audiences' => ['customer', 'rider'], 'mail' => false, 'database' => true],
        'location.gps_rejected' => ['label' => 'GPS location rejected — please share again → customer', 'group' => 'Customers', 'audiences' => ['customer'], 'mail' => true, 'database' => true],
        'location.request' => ['label' => 'Request for delivery location details → customer', 'group' => 'Customers', 'audiences' => ['customer'], 'mail' => true, 'database' => true],
    ];

    public const CUSTOMER_MAIL_TOGGLES = [
        'payment_verified' => 'notify_customer_payments',
        'payment_failed' => 'notify_customer_payments',
        'out_for_delivery' => 'notify_customer_delivery',
        'delivered' => 'notify_delivery_completed',
    ];

    public const ISSUES = [
        'unreachable' => 'Customer cannot be reached',
        'location_unclear' => 'Location is unclear',
        'address_changed' => 'Delivery address has changed',
        'delivery_failed' => 'Delivery cannot be completed',
    ];

    public static function has(string $type): bool
    {
        return isset(self::EVENTS[$type]);
    }

    public static function get(string $type): array
    {
        return self::EVENTS[$type];
    }

    public static function label(string $type): string
    {
        return self::EVENTS[$type]['label'] ?? $type;
    }

    public static function settingKey(string $type, string $channel): string
    {
        return 'ntf_'.str_replace('.', '_', $type).'_'.$channel;
    }

    public static function settingKeys(): array
    {
        $keys = [];
        foreach (array_keys(self::EVENTS) as $type) {
            $keys[] = self::settingKey($type, 'mail');
            $keys[] = self::settingKey($type, 'database');
        }

        return $keys;
    }
}

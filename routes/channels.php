<?php

use App\Models\Order;
use App\Models\User;
use App\Services\GpsLocationService;
use Illuminate\Support\Facades\Broadcast;

/*
 * Private live-location channel of one order: assigned rider (while the delivery is active)
 * and active Customer Care / order managers only. Customers never subscribe — they send.
 */
Broadcast::channel('orders.{orderId}.location', function (User $user, int $orderId) {
    $order = Order::find($orderId);
    $gps = app(GpsLocationService::class);
    if (! $order || ! $gps->canViewLocation($user, $order)) {
        return false;
    }
    $gps->logAccess($order, $user, 'channel_auth');

    return true;
});

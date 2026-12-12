<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Phone;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $notifications = $user->notifications()->latest()->paginate(20);

        $riderId = $user->rider?->id;
        $orderIds = $notifications->getCollection()->filter(fn ($n) => data_get($n->data, 'lc.live_contact'))
            ->pluck('data.lc.order_id')->filter()->unique();
        $live = $riderId && $orderIds->isNotEmpty()
            ? Order::whereIn('id', $orderIds)->where('rider_id', $riderId)->whereNotIn('status', ['delivered', 'completed', 'cancelled'])
                ->get(['id', 'customer_name', 'customer_phone'])->keyBy('id')
            : collect();

        return view('notifications.index', [
            'notifications' => $notifications,
            'live' => $live->map(fn (Order $o) => ['name' => $o->customer_name, 'phone' => $o->customer_phone, 'tel' => Phone::tel($o->customer_phone)]),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function open(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $url = (string) data_get($notification->data, 'lc.url', '');
        $safe = $url !== '' && str_starts_with($url, url('/')) ? $url : route('notifications.index');

        return redirect()->to($safe);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('status', 'All notifications marked as read.');
    }
}

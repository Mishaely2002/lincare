<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Rider;
use App\Services\OrderWorkflow;
use DomainException;
use Illuminate\Http\Request;

/**
 * Rider dashboard. A rider sees ONLY orders assigned to them, only the
 * delivery details they need (no payments, prices or admin data), and can
 * only start / complete their own deliveries.
 */
class RiderController extends Controller
{
    public function index(Request $request)
    {
        $rider = $this->rider($request);

        return view('rider.index', [
            'rider' => $rider,
            'active' => $rider->orders()->whereIn('status', ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'])
                ->withCount('items')->orderByRaw("FIELD(status, 'out_for_delivery', 'ready_for_dispatch', 'processing', 'confirmed')")->oldest('assigned_at')->get(),
        ]);
    }

    public function history(Request $request)
    {
        $rider = $this->rider($request);

        return view('rider.history', [
            'rider' => $rider,
            'orders' => $rider->orders()->whereIn('status', ['delivered', 'completed', 'cancelled'])
                ->latest('updated_at')->paginate(20),
        ]);
    }

    public function show(Request $request, Order $order)
    {
        $this->ownOrder($request, $order);

        return view('rider.show', ['order' => $order->load('items')]);
    }

    public function start(Request $request, Order $order, OrderWorkflow $workflow)
    {
        $this->ownOrder($request, $order);

        try {
            $workflow->transition($order, 'out_for_delivery', $request->user(), 'Rider started delivery');
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Delivery started. Ask the customer for their delivery code on arrival.');
    }

    public function deliver(Request $request, Order $order, OrderWorkflow $workflow)
    {
        $this->ownOrder($request, $order);

        $data = $request->validate([
            'otp' => ['nullable', 'digits:6'],
            'note' => ['required_without:otp', 'nullable', 'string', 'max:250'],
        ], ['note.required_without' => 'Enter the customer\'s delivery code, or explain why it is not available.']);

        $otp = $data['otp'] ?? null;
        if ($otp !== null && ! hash_equals((string) $order->delivery_otp, $otp)) {
            return back()->withErrors(['otp' => 'That delivery code is not correct.'])->withInput();
        }

        $note = $otp ? 'Delivered — code confirmed'.(! empty($data['note']) ? ': '.$data['note'] : '')
            : 'Delivered without code: '.$data['note'];

        try {
            $workflow->transition($order, 'delivered', $request->user(), $note, ['note' => $note]);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('rider.index')->with('status', 'Order #'.$order->order_number.' marked as delivered.');
    }

    public function failed(Request $request, Order $order, OrderWorkflow $workflow)
    {
        $this->ownOrder($request, $order);
        $data = $request->validate(['note' => ['required', 'string', 'max:250']]);

        try {
            $workflow->transition($order, 'ready_for_dispatch', $request->user(), 'Delivery attempt failed: '.$data['note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('rider.index')->with('status', 'Recorded. Return the items to the store.');
    }

    private function rider(Request $request): Rider
    {
        $rider = $request->user()->rider;
        abort_unless($rider && $rider->is_active, 403, 'Your rider account is not active.');

        return $rider;
    }

    private function ownOrder(Request $request, Order $order): void
    {
        abort_unless($order->rider_id && $order->rider_id === $this->rider($request)->id, 404);
    }
}

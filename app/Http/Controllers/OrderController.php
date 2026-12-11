<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderWorkflow;
use DomainException;
use Illuminate\Http\Request;

/** My Orders: history, real timeline, receipt confirmation, cancellation requests. */
class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = $request->user()->orders()
            ->with('items')
            ->paginate(15)
            ->withQueryString();

        return view('account.orders.index', ['orders' => $orders]);
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOwner($request, $order);

        return view('account.orders.show', [
            'order' => $order->load(['items.product.images', 'items.product.unit', 'histories', 'payments', 'refunds', 'rider.user', 'currentGpsLocation.verifications', 'liveSharingSession']),
        ]);
    }

    public function confirmReceipt(Request $request, Order $order, OrderWorkflow $workflow)
    {
        $this->authorizeOwner($request, $order);

        try {
            $workflow->transition($order, 'completed', $request->user(), 'Customer confirmed receipt');
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Thank you! Your order is complete.');
    }

    public function cancel(Request $request, Order $order, OrderWorkflow $workflow)
    {
        $this->authorizeOwner($request, $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:250']]);

        try {
            $result = $workflow->customerCancel($order, $data['reason']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $result === 'cancelled'
            ? 'Your order was cancelled.'
            : 'We received your cancellation request. Customer Care will contact you and arrange your refund.');
    }

    private function authorizeOwner(Request $request, Order $order): void
    {
        abort_unless($order->user_id && $order->user_id === $request->user()->id, 404);
    }
}

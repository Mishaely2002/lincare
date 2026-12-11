<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\GpsLocationService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GPS location endpoints (session-authenticated, CSRF-protected POSTs, JSON).
 * Coordinates travel only in request/response bodies — never in URLs.
 *  - Customer: share / replace a pin, start / update / stop live sharing (own orders only).
 *  - Rider: location feed of an assigned, active delivery.
 *  - Customer Care: location feed of any order.
 */
class DeliveryLocationController extends Controller
{
    public function __construct(private GpsLocationService $gps) {}

    // ── Customer ─────────────────────────────────────────────────

    public function share(Request $request, Order $order)
    {
        $this->ownOrder($request, $order);
        $data = $request->validate($this->pointRules() + [
            'landmark' => ['nullable', 'string', 'max:255'],
            'directions' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $location = $this->gps->share($order, $request->user(), $data, 'order_page');
        } catch (DomainException $e) {
            return $this->fail($request, $e->getMessage());
        }

        $message = 'Thank you! Your location was saved. Customer Care will check it'.($order->rider_id ? ' and your rider can now see it.' : '.');

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $message, 'pin' => $location->toMapPoint()])
            : back()->with('status', $message);
    }

    public function liveStart(Request $request, Order $order): JsonResponse
    {
        $this->ownOrder($request, $order);
        try {
            $session = $this->gps->startLive($order, $request->user());
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'live' => $this->gps->liveState($session),
            'min_interval_seconds' => (int) config('gps.live.min_interval_seconds', 5),
        ]);
    }

    public function liveUpdate(Request $request, Order $order): JsonResponse
    {
        $this->ownOrder($request, $order);
        $data = $request->validate($this->pointRules() + [
            'heading' => ['nullable', 'numeric'],
            'speed' => ['nullable', 'numeric'],
        ]);

        try {
            $result = $this->gps->pushLive($order, $request->user(), $data);
        } catch (DomainException $e) {
            // expired / stopped / ended → the page stops sharing; anything else is a bad point.
            $state = in_array($e->getMessage(), ['expired', 'stopped', 'ended'], true) ? $e->getMessage() : null;

            return response()->json([
                'ok' => false,
                'state' => $state,
                'message' => match ($state) {
                    'expired' => 'Live sharing ended after the time limit. Start it again if the rider still needs it.',
                    'ended' => 'This order is finished, so live sharing has stopped.',
                    'stopped' => 'Live sharing is off.',
                    default => $e->getMessage(),
                },
            ], $state ? 409 : 422);
        }

        return response()->json(['ok' => true, 'stored' => $result['stored'], 'reason' => $result['reason'], 'live' => $this->gps->liveState($result['session'])]);
    }

    public function liveStop(Request $request, Order $order): JsonResponse
    {
        $this->ownOrder($request, $order);
        try {
            $this->gps->stopLive($order, $request->user());
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    // ── Rider & Customer Care ────────────────────────────────────

    public function riderFeed(Request $request, Order $order): JsonResponse
    {
        abort_unless($this->gps->isAssignedRider($request->user(), $order), 404);

        return $this->feed($request, $order);
    }

    public function staffFeed(Request $request, Order $order): JsonResponse
    {
        abort_unless($this->gps->isCareStaff($request->user()), 403);

        return $this->feed($request, $order);
    }

    private function feed(Request $request, Order $order): JsonResponse
    {
        try {
            $data = $this->gps->feed($order, $request->user());
        } catch (DomainException) {
            abort(404);
        }

        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function pointRules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'captured_at' => ['nullable', 'integer'],
        ];
    }

    private function ownOrder(Request $request, Order $order): void
    {
        abort_unless($this->gps->isOwner($request->user(), $order), 404);
    }

    private function fail(Request $request, string $message)
    {
        return $request->expectsJson()
            ? response()->json(['ok' => false, 'message' => $message], 422)
            : back()->with('error', $message);
    }
}

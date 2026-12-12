<?php

namespace App\Http\Controllers;

use App\Models\DeliveryArea;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\CartService;
use App\Services\DeliveryPricing;
use App\Services\OrderNotifier;
use App\Services\OrderWorkflow;
use App\Services\Payments\ClickPesaException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Checkout (signed-in customers only): delivery details → review → place
 * order → ClickPesa hosted payment. All prices and fees are computed here
 * from MySQL; nothing price-related from the browser is used.
 */
class CheckoutController extends Controller
{
    private const DRAFT = 'checkout.draft';

    public function __construct(private CartService $cart, private DeliveryPricing $pricing) {}

    /** Step 1 — delivery details. */
    public function index(Request $request)
    {
        $result = $this->cart->revalidate();
        if ($result['items']->isEmpty()) {
            return redirect()->route('cart.show')->with('error', 'Your cart is empty. Add items before checking out.');
        }

        $user = $request->user();
        $draft = $request->session()->get(self::DRAFT, []);
        $areas = DeliveryArea::active()->ordered()->get(['id', 'region', 'district', 'ward', 'delivery_fee', 'free_delivery_eligible']);

        return view('shop.checkout', [
            'items' => $result['items'],
            'subtotal' => $result['subtotal'],
            'issues' => $result['issues'],
            'user' => $user,
            'draft' => $draft,
            // The default saved address's map pin, offered when nothing was shared in this checkout yet.
            'savedPin' => filled($draft['gps_latitude'] ?? null) ? null
                : $user?->addresses()->whereNotNull('latitude')->whereNotNull('longitude')->orderByDesc('is_default')->latest('updated_at')->first(),
            'areas' => $areas,
            'areaTree' => $this->areaTree($areas),
            'threshold' => Setting::int('free_delivery_threshold'),
            'defaultFee' => Setting::int('default_delivery_fee'),
            'deliveryInstructions' => Setting::get('delivery_instructions'),
            'deliveryHours' => Setting::get('delivery_hours'),
        ]);
    }

    /** Step 1 submit — validate and keep the details for the review step. */
    public function store(Request $request)
    {
        if ($this->cart->revalidate()['items']->isEmpty()) {
            return redirect()->route('cart.show')->with('error', 'Your cart is empty.');
        }

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/', \App\Support\Phone::rule()],
            'customer_email' => ['required', 'email', 'max:255'],
            'delivery_area_id' => ['required', 'integer'],
            'street' => ['required', 'string', 'max:160'],
            'house_number' => ['nullable', 'string', 'max:100'],
            'landmark' => ['nullable', 'string', 'max:160'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            // Optional GPS pin (filled by the browser only after the customer pressed "Share my location").
            'gps_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:gps_longitude'],
            'gps_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:gps_latitude'],
            'gps_accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'gps_captured_at' => ['nullable', 'integer'],
        ], [
            'customer_phone.regex' => 'Enter a valid phone number, e.g. 0712 345 678.',
            'delivery_area_id.required' => 'Choose your region, district and ward.',
            'street.required' => 'Enter your street or mtaa.',
        ]);

        $area = DeliveryArea::active()->find($data['delivery_area_id']);
        if (! $area) {
            return back()->withInput()->withErrors(['delivery_area_id' => 'Sorry, we do not deliver to that area yet. Please choose another ward.']);
        }

        if (filled($data['gps_latitude'] ?? null)) {
            try {
                app(\App\Services\GpsLocationService::class)->point(['latitude' => $data['gps_latitude'], 'longitude' => $data['gps_longitude'], 'accuracy' => $data['gps_accuracy'] ?? null]);
            } catch (\DomainException $e) {
                return back()->withInput()->withErrors(['gps_latitude' => $e->getMessage()]);
            }
        } else {
            $data = array_diff_key($data, array_flip(['gps_latitude', 'gps_longitude', 'gps_accuracy', 'gps_captured_at']));
        }

        $request->session()->put(self::DRAFT, $data);

        // Customer Care: customer reached checkout (once per customer per day).
        $quote = $this->pricing->quote($area, $this->cart->revalidate()['subtotal']);
        app(\App\Services\Notifications\NotificationCenter::class)->record('checkout.started', 'user:'.$request->user()->id.':'.now()->toDateString(),
            subject: $request->user(), data: [
                'phone' => $data['customer_phone'], 'delivery_area_id' => $area->id, 'street' => $data['street'],
                'subtotal' => $quote['subtotal'], 'delivery_fee' => $quote['delivery_fee'], 'free_delivery' => $quote['free_delivery'],
            ]);

        return redirect()->route('checkout.review');
    }

    /** Step 2 — review everything before paying. */
    public function review(Request $request, PaymentService $payments)
    {
        [$draft, $area, $redirect] = $this->draftOrRedirect($request);
        if ($redirect) {
            return $redirect;
        }

        $result = $this->cart->revalidate();
        if ($result['items']->isEmpty()) {
            return redirect()->route('cart.show')->with('error', 'Your cart is empty.');
        }

        $quote = $this->pricing->quote($area, $result['subtotal']);
        $request->session()->put(self::DRAFT.'.fingerprint', $this->fingerprint($result['items'], $quote));

        return view('shop.checkout-review', [
            'items' => $result['items'],
            'issues' => $result['issues'],
            'draft' => $draft,
            'area' => $area,
            'quote' => $quote,
            'paymentsAvailable' => $payments->available(),
            'paymentWindow' => Setting::int('payment_window_minutes'),
        ]);
    }

    /** Step 3 — create the order (stock reserved) and send the customer to ClickPesa. */
    public function place(Request $request, PaymentService $payments, OrderWorkflow $workflow, OrderNotifier $notifier)
    {
        [$draft, $area, $redirect] = $this->draftOrRedirect($request);
        if ($redirect) {
            return $redirect;
        }

        if (! $payments->available()) {
            return redirect()->route('checkout.review')->with('error', 'Online payment is not available right now, so orders cannot be placed. Please try again later or contact us.');
        }

        $user = $request->user();

        // One placement at a time per customer (double clicks, two tabs).
        $lock = Cache::lock('checkout:user:'.$user->id, 30);
        if (! $lock->get()) {
            return redirect()->route('checkout.review')->with('error', 'Your order is already being placed. Please wait a moment.');
        }

        try {
            $result = $this->cart->revalidate();
            if ($result['items']->isEmpty()) {
                return redirect()->route('cart.show')->with('error', 'Your cart is empty.');
            }

            $quote = $this->pricing->quote($area, $result['subtotal']);
            // Anything changed since the customer reviewed? Show the new totals first.
            if ($result['issues'] || $request->session()->get(self::DRAFT.'.fingerprint') !== $this->fingerprint($result['items'], $quote)) {
                return redirect()->route('checkout.review')->with('issues', $result['issues'] ?: ['Your order total changed. Please review it again before paying.']);
            }

            try {
                $order = DB::transaction(function () use ($user, $draft, $area, $result, $quote, $workflow) {
                    $order = Order::create([
                        'user_id' => $user->id,
                        'status' => 'pending_payment',
                        'customer_name' => $draft['customer_name'],
                        'customer_phone' => $draft['customer_phone'],
                        'customer_email' => $draft['customer_email'],
                        'delivery_area_id' => $area->id,
                        'region' => $area->region,
                        'district' => $area->district,
                        'ward' => $area->ward,
                        'street' => $draft['street'],
                        'house_number' => $draft['house_number'] ?? null,
                        'landmark' => $draft['landmark'] ?? null,
                        'delivery_instructions' => $draft['delivery_instructions'] ?? null,
                        'subtotal' => $quote['subtotal'],
                        'delivery_fee' => $quote['delivery_fee'],
                        'total' => $quote['total'],
                        'pricing_snapshot' => $quote,
                        'payment_method' => 'clickpesa',
                        'payment_status' => 'pending',
                        'payment_expires_at' => now()->addMinutes(max(10, Setting::int('payment_window_minutes'))),
                    ]);

                    foreach ($result['items'] as $item) {
                        OrderItem::create([
                            'order_id' => $order->id,
                            'product_id' => $item->product_id,
                            'product_name' => $item->product->name,
                            'sku' => $item->product->sku,
                            'unit_label' => $item->product->unit?->name,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price,
                            'line_total' => $item->unit_price * $item->quantity,
                        ]);
                    }

                    $workflow->reserveStock($order);           // row-locked; throws if stock ran out
                    app(\App\Services\DeliveryCoordinator::class)->open($order);   // location: awaiting confirmation
                    $workflow->history($order, null, 'pending_payment', 'Order placed; awaiting ClickPesa payment', $user);
                    $this->cart->current(create: false)?->items()->delete();

                    return $order;
                });
            } catch (InvalidArgumentException $e) {
                return redirect()->route('cart.show')->with('error', $e->getMessage().' Please update your cart.');
            }

            $request->session()->forget(self::DRAFT);
            // GPS pin shared at checkout is saved against the new order (never blocks the order).
            if (filled($draft['gps_latitude'] ?? null)) {
                rescue(fn () => app(\App\Services\GpsLocationService::class)->share($order, $user, [
                    'latitude' => $draft['gps_latitude'], 'longitude' => $draft['gps_longitude'],
                    'accuracy' => $draft['gps_accuracy'] ?? null, 'captured_at' => $draft['gps_captured_at'] ?? null,
                    'landmark' => $draft['landmark'] ?? null,
                ], 'checkout'));
            }
            AuditLogger::log('order.created', $order, null, ['order_number' => $order->order_number, 'total' => $order->total]);
            $notifier->customer($order, 'payment_pending');
            // Customer Care: new order → call the customer to confirm the delivery location.
            $center = app(\App\Services\Notifications\NotificationCenter::class);
            $center->record('order.placed', 'order:'.$order->id, $order);
            if ($quote['free_delivery']) {
                $center->record('order.free_delivery', 'order:'.$order->id, $order);
            }

            try {
                $payment = $payments->start($order);
            } catch (ClickPesaException $e) {
                return redirect()->route('account.orders.show', $order)
                    ->with('error', 'Your order #'.$order->order_number.' is saved, but we could not open the payment page: '.$e->getMessage().' Use "Pay now" to try again.');
            }

            return redirect()->away($payment->checkout_url);
        } finally {
            $lock->release();
        }
    }

    /** @return array{0: ?array, 1: ?DeliveryArea, 2: ?\Illuminate\Http\RedirectResponse} */
    private function draftOrRedirect(Request $request): array
    {
        $draft = $request->session()->get(self::DRAFT);
        if (! $draft || empty($draft['delivery_area_id'])) {
            return [null, null, redirect()->route('checkout')->with('error', 'Please enter your delivery details first.')];
        }

        $area = DeliveryArea::active()->find($draft['delivery_area_id']);
        if (! $area) {
            return [null, null, redirect()->route('checkout')->withErrors(['delivery_area_id' => 'We no longer deliver to that area. Please choose another ward.'])];
        }

        return [$draft, $area, null];
    }

    private function fingerprint($items, array $quote): string
    {
        return sha1(json_encode([
            $items->map(fn ($i) => [$i->product_id, $i->quantity, $i->unit_price])->values()->all(),
            $quote['delivery_fee'], $quote['total'], $quote['area_id'],
        ]));
    }

    /** region → district → [[id, ward, fee]] for the dependent dropdowns. */
    private function areaTree($areas): array
    {
        $tree = [];
        foreach ($areas as $a) {
            $tree[$a->region][$a->district][] = ['id' => $a->id, 'ward' => $a->ward];
        }

        return $tree;
    }
}

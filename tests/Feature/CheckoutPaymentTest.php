<?php

namespace Tests\Feature;

use App\Mail\OrderStatusMail;
use App\Mail\StaffOrderAlertMail;
use App\Models\Cart;
use App\Models\DeliveryArea;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Payments\ClickPesaClient;
use App\Services\Payments\PaymentService;
use App\Support\Access;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CheckoutPaymentTest extends TestCase
{
    /** What the faked ClickPesa status API reports. */
    private string $cpStatus = 'PENDING';

    private ?int $cpAmount = null;

    private string $cpCurrency = 'TZS';

    private DeliveryArea $area;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::put(['free_delivery_threshold' => 70000, 'default_delivery_fee' => 3000, 'payment_window_minutes' => 60, 'staff_alert_email' => 'ops@example.test']);
        $this->area = DeliveryArea::create(['region' => 'Dar es Salaam', 'district' => 'Kinondoni', 'ward' => 'Wazo']);
    }

    private function fakeClickPesa(): void
    {
        config(['services.clickpesa.client_id' => 'test-client', 'services.clickpesa.api_key' => 'test-key', 'services.clickpesa.checksum_key' => null]);

        Http::fake([
            '*/generate-token' => Http::response(['success' => true, 'token' => 'Bearer TEST-TOKEN']),
            '*/checkout-link/generate-checkout-url' => Http::response(['checkoutLink' => 'https://checkout.clickpesa.com/pay/abc', 'clientId' => 'test-client']),
            '*/payments/*' => function (Request $request) {
                $ref = basename(parse_url($request->url(), PHP_URL_PATH));
                $payment = Payment::where('reference', $ref)->first();

                return Http::response([[
                    'id' => 'CP-'.$ref,
                    'status' => $this->cpStatus,
                    'channel' => 'M-PESA',
                    'orderReference' => $ref,
                    'collectedAmount' => (string) ($this->cpAmount ?? $payment?->amount),
                    'collectedCurrency' => $this->cpCurrency,
                ]]);
            },
        ]);
    }

    private function details(array $overrides = []): array
    {
        return $overrides + [
            'customer_name' => 'Asha Juma',
            'customer_phone' => '0712345678',
            'customer_email' => 'asha@example.test',
            'delivery_area_id' => $this->area->id,
            'street' => 'Wazo Road',
            'house_number' => 'Plot 12',
            'landmark' => 'Near The Lux',
        ];
    }

    /** Signed-in customer with `qty` × product in the cart who has placed an order. */
    private function placeOrder(int $price = 10000, int $qty = 2, int $stock = 10): array
    {
        $this->fakeClickPesa();
        $customer = $this->userWithRole(Access::CUSTOMER);
        $product = Product::factory()->published()->withStock($stock)->create(['price' => $price]);

        $this->actingAs($customer)->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => $qty]);
        $this->post(route('checkout.store'), $this->details())->assertRedirect(route('checkout.review'));
        $this->get(route('checkout.review'))->assertOk();
        $this->post(route('checkout.place'))->assertRedirect('https://checkout.clickpesa.com/pay/abc');

        return [$customer, $product, Order::latest('id')->firstOrFail()];
    }

    // ── Cart / sign-in ─────────────────────────────────────────

    public function test_guest_must_sign_in_at_checkout_and_returns_with_cart(): void
    {
        $product = Product::factory()->published()->withStock(5)->create();
        $user = $this->userWithRole(Access::CUSTOMER, ['password' => 'secret123']);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);
        $this->get(route('checkout'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect(route('checkout'));

        $this->assertSame(2, Cart::where('user_id', $user->id)->firstOrFail()->items()->value('quantity'));
        $this->get(route('checkout'))->assertOk()->assertSee('Delivery details');
    }

    public function test_new_customer_registering_at_checkout_returns_to_checkout(): void
    {
        $product = Product::factory()->published()->withStock(5)->create();
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->get(route('checkout'))->assertRedirect(route('login'));

        $this->registerActivateAndSignIn([
            'name' => 'New Buyer', 'email' => 'new@example.test', 'phone' => '0712000111', 'password' => 'secret123',
        ])->assertRedirect(route('checkout'));
        $this->get(route('checkout'))->assertOk()->assertSee($product->name);
    }

    // ── Delivery pricing ───────────────────────────────────────

    public function test_delivery_fee_is_charged_below_threshold_and_free_from_threshold_in_dar(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);
        $cheap = Product::factory()->published()->withStock(20)->create(['price' => 30000]);

        $this->actingAs($customer)->post(route('cart.add'), ['product_id' => $cheap->id, 'quantity' => 2]); // 60,000 (< 70,000)
        $this->post(route('checkout.store'), $this->details(['delivery_fee' => 0, 'total' => 1]));
        $this->get(route('checkout.review'))->assertOk()->assertSee('TSh 3,000')->assertSee('TSh 63,000')->assertSee('TSh 10,000 more');

        $this->post(route('cart.add'), ['product_id' => $cheap->id, 'quantity' => 1]);                     // 90,000
        $this->get(route('checkout.review'))->assertOk()->assertSee('FREE')->assertSee('TSh 90,000');
    }

    public function test_free_delivery_starts_at_exactly_70000(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);
        $product = Product::factory()->published()->withStock(20)->create(['price' => 35000]);

        $this->actingAs($customer)->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]); // 70,000 exactly
        $this->post(route('checkout.store'), $this->details());
        $this->get(route('checkout.review'))->assertOk()->assertSee('FREE')->assertSee('TSh 70,000');

        // Orders placed with the shared location pay the standard fee from Settings below the threshold.
        $quote = app(\App\Services\DeliveryPricing::class)->quote(null, 69999);
        $this->assertFalse($quote['free_delivery']);
        $this->assertSame(3000, $quote['delivery_fee']);
        $this->assertSame(1, $quote['amount_to_free']);

        // Area pricing still works for areas Customer Care records (outside Dar es Salaam: area fee, never free).
        $pwani = DeliveryArea::create(['region' => 'Pwani', 'district' => 'Kibaha', 'ward' => 'Mailimoja', 'delivery_fee' => 9000]);
        $this->assertSame(9000, app(\App\Services\DeliveryPricing::class)->quote($pwani, 70000)['delivery_fee']);
    }

    public function test_checkout_needs_a_shared_location_or_a_landmark(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);
        $product = Product::factory()->published()->withStock(20)->create(['price' => 5000]);
        $this->actingAs($customer)->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);

        // No region, district, ward or street fields any more.
        $this->get(route('checkout'))->assertOk()->assertSee('Share my location')
            ->assertDontSee('name="delivery_area_id"', false)->assertDontSee('name="street"', false);

        // Neither a pin nor a landmark: asked to share the location.
        $this->post(route('checkout.store'), $this->details(['landmark' => '']))->assertSessionHasErrors(['gps_latitude', 'landmark']);

        // GPS pin only: accepted, standard fee.
        $this->post(route('checkout.store'), $this->details(['landmark' => '', 'gps_latitude' => '-6.6612', 'gps_longitude' => '39.2145', 'gps_accuracy' => '12']))
            ->assertRedirect(route('checkout.review'));
        $this->get(route('checkout.review'))->assertOk()->assertSee('GPS location shared')->assertSee('TSh 3,000')->assertSee('TSh 8,000');

        // Landmark only (location could not be shared): accepted; Customer Care confirms by phone.
        $this->post(route('checkout.store'), $this->details())->assertRedirect(route('checkout.review'));
        $this->get(route('checkout.review'))->assertOk()->assertSee('Customer Care will call you');
    }

    // ── Placing orders / ClickPesa ─────────────────────────────

    public function test_orders_cannot_be_placed_without_clickpesa_credentials(): void
    {
        config(['services.clickpesa.client_id' => null, 'services.clickpesa.api_key' => null]);
        $customer = $this->userWithRole(Access::CUSTOMER);
        $product = Product::factory()->published()->withStock(5)->create();

        $this->actingAs($customer)->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->post(route('checkout.store'), $this->details());
        $this->get(route('checkout.review'))->assertSee('Online payment is not available');
        $this->post(route('checkout.place'))->assertRedirect(route('checkout.review'));

        $this->assertSame(0, Order::count());
    }

    public function test_placing_order_reserves_stock_snapshots_prices_and_redirects_to_clickpesa(): void
    {
        [$customer, $product, $order] = $this->placeOrder(price: 10000, qty: 2);

        $this->assertSame('pending_payment', $order->status);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame([20000, 3000, 23000], [$order->subtotal, $order->delivery_fee, $order->total]);
        $this->assertSame([null, null, 'Near The Lux', 'Plot 12'], [$order->ward, $order->district, $order->landmark, $order->house_number]);
        $this->assertSame($product->name, $order->items->first()->product_name);
        $this->assertSame('reserved', $order->stock_state);
        $this->assertSame(2, $product->inventory()->value('quantity_reserved'));
        $this->assertSame(0, Cart::where('user_id', $customer->id)->first()->items()->count(), 'Cart cleared');

        $payment = $order->payments()->firstOrFail();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]+$/', $payment->reference, 'ClickPesa orderReference is alphanumeric');
        $this->assertSame(23000, $payment->amount);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/checkout-link/generate-checkout-url')
            && $r['totalPrice'] === '23000' && $r['orderCurrency'] === 'TZS' && $r['orderReference'] === $payment->reference
            && $r->hasHeader('Authorization', 'Bearer TEST-TOKEN'));
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'payment_pending');
    }

    public function test_returning_from_clickpesa_does_not_mark_order_paid(): void
    {
        [$customer, , $order] = $this->placeOrder();
        $this->cpStatus = 'PENDING';

        $this->get(route('payments.clickpesa.return'))->assertRedirect(route('account.orders.payment', $order));
        $this->get(route('account.orders.payment', $order))->assertOk()->assertSee('Checking your payment');

        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_webhook_payload_alone_is_never_trusted(): void
    {
        [, , $order] = $this->placeOrder();
        $payment = $order->payments()->first();
        $this->cpStatus = 'FAILED';    // what ClickPesa's API really says

        $this->postJson(route('payments.clickpesa.webhook'), [
            'event' => 'PAYMENT RECEIVED',
            'data' => ['orderReference' => $payment->reference, 'status' => 'SUCCESS', 'collectedAmount' => '23000'],
        ])->assertOk();

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertFalse($order->fresh()->isPaid());
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'payment_failed');
    }

    public function test_verified_payment_moves_order_to_customer_care_once(): void
    {
        [, , $order] = $this->placeOrder();
        $payment = $order->payments()->first();
        $this->cpStatus = 'SUCCESS';

        $this->postJson(route('payments.clickpesa.webhook'), ['event' => 'PAYMENT RECEIVED', 'data' => ['orderReference' => $payment->reference]])->assertOk();
        $this->postJson(route('payments.clickpesa.webhook'), ['event' => 'PAYMENT RECEIVED', 'data' => ['orderReference' => $payment->reference]])->assertOk();
        app(PaymentService::class)->verify($payment->fresh());

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('awaiting_customer_care_confirmation', $order->status);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('M-PESA', $payment->fresh()->channel);
        $this->assertSame(1, $order->histories()->where('to_status', 'awaiting_customer_care_confirmation')->count(), 'No duplicate transitions');
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'payment_verified');
        // Customer: payment_pending + payment_verified. Customer Care (ops@): checkout started, new order
        // (confirm location) and 1 payment alert. Repeated webhooks add nothing — no duplicates.
        Mail::assertQueued(\App\Mail\EventNotificationMail::class, fn ($m) => $m->event->type === 'order.placed' && $m->hasTo('ops@example.test'));
        Mail::assertQueued(\App\Mail\EventNotificationMail::class, fn ($m) => $m->event->type === 'checkout.started');
        Mail::assertQueuedCount(5);
        Mail::assertQueued(StaffOrderAlertMail::class, fn ($m) => $m->event === 'paid_order_needs_confirmation' && $m->hasTo('ops@example.test'));
    }

    public function test_wrong_amount_or_currency_is_not_accepted(): void
    {
        [, , $order] = $this->placeOrder();
        $this->cpStatus = 'SUCCESS';
        $this->cpAmount = 100;   // customer paid less

        app(PaymentService::class)->verifyOrder($order);

        $order->refresh();
        $this->assertFalse($order->isPaid());
        $this->assertSame('pending_payment', $order->status);
        $this->assertNotNull($order->flagged_at);
    }

    public function test_unpaid_orders_expire_and_release_stock(): void
    {
        [, $product, $order] = $this->placeOrder(qty: 3);
        $this->cpStatus = 'PENDING';
        $this->assertSame(3, $product->inventory()->value('quantity_reserved'));

        $this->travel(61)->minutes();
        $this->travel(31)->minutes();        // past the grace period for "processing" attempts
        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('released', $order->stock_state);
        $this->assertSame(0, $product->inventory()->value('quantity_reserved'));
        $this->assertSame(10, $product->inventory()->value('quantity_on_hand'));
        $this->post(route('account.orders.pay', $order))->assertSessionHas('error');
    }

    public function test_late_payment_after_expiry_reinstates_order(): void
    {
        [, $product, $order] = $this->placeOrder(qty: 1);
        $this->travel(2)->hours();
        $this->cpStatus = 'PENDING';
        $this->artisan('orders:expire-unpaid');
        $this->assertSame('cancelled', $order->fresh()->status);

        // The money arrives later; the open attempt was cancelled, so re-open it as ClickPesa would report it.
        $payment = $order->payments()->first();
        $payment->update(['status' => 'processing']);
        $this->cpStatus = 'SUCCESS';
        app(PaymentService::class)->verify($payment);

        $order->refresh();
        $this->assertTrue($order->isPaid());
        $this->assertSame('awaiting_customer_care_confirmation', $order->status);
        $this->assertSame(1, $product->inventory()->value('quantity_reserved'));
        Mail::assertQueued(StaffOrderAlertMail::class, fn ($m) => $m->event === 'late_payment');
    }

    public function test_customers_see_only_their_own_orders(): void
    {
        [, , $order] = $this->placeOrder();
        $other = $this->userWithRole(Access::CUSTOMER);

        $this->actingAs($other)->get(route('account.orders.show', $order))->assertNotFound();
        $this->actingAs($other)->post(route('account.orders.pay', $order))->assertNotFound();
        $this->actingAs($other)->get(route('account.orders.payment.poll', $order))->assertNotFound();
    }

    public function test_customer_can_cancel_unpaid_order_and_stock_is_released(): void
    {
        [$customer, $product, $order] = $this->placeOrder(qty: 2);

        $this->actingAs($customer)->post(route('account.orders.cancel', $order), ['reason' => 'Changed my mind'])->assertSessionHas('status');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, $product->inventory()->value('quantity_reserved'));
        $this->assertSame(0, $order->refunds()->count(), 'No refund for an unpaid order');
    }

    public function test_checksum_is_order_independent_hmac(): void
    {
        $a = ClickPesaClient::checksum(['b' => '2', 'a' => ['y' => 1, 'x' => 2], 'checksum' => 'ignored'], 'k');
        $b = ClickPesaClient::checksum(['a' => ['x' => 2, 'y' => 1], 'b' => '2'], 'k');

        $this->assertSame($a, $b);
        $this->assertSame(hash_hmac('sha256', '{"a":{"x":2,"y":1},"b":"2"}', 'k'), $a);
    }
}

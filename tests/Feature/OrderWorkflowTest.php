<?php

namespace Tests\Feature;

use App\Filament\Pages\StoreSettings;
use App\Filament\Resources\DeliveryAreas\DeliveryAreaResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Refunds\RefundResource;
use App\Filament\Resources\Riders\RiderResource;
use App\Mail\OrderStatusMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Rider;
use App\Models\Setting;
use App\Services\OrderWorkflow;
use App\Support\Access;
use DomainException;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    private OrderWorkflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::put(['staff_alert_email' => 'ops@example.test']);
        $this->workflow = app(OrderWorkflow::class);
    }

    /** A paid order awaiting Customer Care, with reserved stock. */
    private function paidOrder(int $qty = 2, int $stock = 10, ?Product $product = null): Order
    {
        $customer = $this->userWithRole(Access::CUSTOMER);
        $product ??= Product::factory()->published()->withStock($stock)->create(['price' => 5000]);

        $order = Order::create([
            'user_id' => $customer->id, 'customer_name' => 'Asha Juma', 'customer_phone' => '0712345678',
            'customer_email' => 'asha@example.test', 'region' => 'Dar es Salaam', 'district' => 'Kinondoni',
            'ward' => 'Wazo', 'street' => 'Wazo Road', 'subtotal' => 5000 * $qty, 'delivery_fee' => 3000,
            'total' => 5000 * $qty + 3000, 'payment_expires_at' => now()->addHour(),
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'quantity' => $qty, 'unit_price' => 5000, 'line_total' => 5000 * $qty]);
        $this->workflow->reserveStock($order);
        $order->payments()->create(['reference' => 'TESTREF'.$order->id, 'amount' => $order->total, 'status' => 'paid', 'verified_at' => now()]);
        $order->forceFill(['payment_status' => 'paid', 'paid_at' => now()])->save();

        return $this->workflow->transition($order, 'awaiting_customer_care_confirmation');
    }

    private function rider(): Rider
    {
        $user = $this->userWithRole(Access::RIDER);

        return Rider::create(['user_id' => $user->id, 'phone' => '0755000111']);
    }

    public function test_unpaid_orders_cannot_progress(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);
        $order = Order::create(['user_id' => $customer->id, 'customer_name' => 'X', 'customer_phone' => '0712345678', 'subtotal' => 1, 'total' => 1]);

        $this->expectException(DomainException::class);
        $this->workflow->transition($order, 'awaiting_customer_care_confirmation');
    }

    public function test_invalid_transitions_are_rejected(): void
    {
        $order = $this->paidOrder();

        $this->expectException(DomainException::class);
        $this->workflow->transition($order, 'out_for_delivery');
    }

    public function test_full_delivery_flow_deducts_stock_once_and_requires_correct_code(): void
    {
        $order = $this->paidOrder(qty: 2, stock: 10);
        $product = $order->items->first()->product;
        $care = $this->userWithRole(Access::CUSTOMER_CARE);
        $admin = $this->userWithRole(Access::SUPER_ADMIN);
        $rider = $this->rider();

        $this->workflow->transition($order, 'confirmed', $care);
        $this->workflow->transition($order, 'processing', $admin);
        $this->confirmLocation($order);
        $this->workflow->transition($order, 'ready_for_dispatch', $admin);
        $this->workflow->assignRider($order->refresh(), $rider, $admin);

        // Rider starts → stock leaves the store, customer gets a code.
        $this->actingAs($rider->user)->post(route('rider.start', $order))->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('out_for_delivery', $order->status);
        $this->assertSame('deducted', $order->stock_state);
        $this->assertSame([8, 0], [$product->inventory()->value('quantity_on_hand'), $product->inventory()->value('quantity_reserved')]);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $order->delivery_otp);
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'out_for_delivery');

        // Failed attempt and re-dispatch: no second deduction.
        $this->post(route('rider.failed', $order), ['note' => 'Customer not home'])->assertRedirect(route('rider.show', $order));
        $this->post(route('rider.start', $order->refresh()));
        $this->assertSame(8, $product->inventory()->value('quantity_on_hand'));
        $otp = $order->refresh()->delivery_otp;

        $wrong = $otp === '000000' ? '111111' : '000000';
        $this->post(route('rider.deliver', $order), ['otp' => $wrong])->assertSessionHasErrors('otp');
        $this->assertSame('out_for_delivery', $order->fresh()->status);

        $this->post(route('rider.deliver', $order), ['otp' => $otp])->assertRedirect(route('rider.index'));
        $this->assertSame('delivered', $order->fresh()->status);

        // Customer confirms receipt.
        $this->actingAs($order->user)->get(route('account.orders.show', $order))->assertOk()->assertSee('Did you receive everything?');
        $this->post(route('account.orders.received', $order))->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertSame(1, \App\Models\InventoryMovement::where('reference', $order->order_number)->where('type', 'sold')->count());
    }

    public function test_rider_delivery_without_code_requires_a_note(): void
    {
        $order = $this->paidOrder();
        $rider = $this->rider();
        $this->confirmLocation($order);
        foreach (['confirmed', 'processing', 'ready_for_dispatch'] as $s) {
            $this->workflow->transition($order->refresh(), $s);
        }
        $this->workflow->assignRider($order->refresh(), $rider);
        $this->workflow->transition($order->refresh(), 'out_for_delivery');

        $this->actingAs($rider->user)->post(route('rider.deliver', $order), [])->assertSessionHasErrors('note');
        $this->post(route('rider.deliver', $order), ['note' => 'Customer lost phone; confirmed ID at gate'])->assertRedirect();
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertStringContainsString('without code', $order->fresh()->delivery_note);
    }

    public function test_riders_only_see_their_own_assigned_orders(): void
    {
        $order = $this->paidOrder();
        $mine = $this->rider();
        $other = $this->rider();
        $this->workflow->transition($order, 'confirmed');
        $this->confirmLocation($order);
        $this->workflow->assignRider($order->refresh(), $mine);

        $this->actingAs($other->user)->get(route('rider.show', $order))->assertNotFound();
        $this->actingAs($other->user)->post(route('rider.start', $order))->assertNotFound();
        $this->actingAs($mine->user)->get(route('rider.show', $order))->assertOk()
            ->assertSee('Wazo Road')->assertDontSee('TSh');           // no prices for riders

        $customer = $this->userWithRole(Access::CUSTOMER);
        $this->actingAs($customer)->get(route('rider.index'))->assertForbidden();
        $this->actingAs($mine->user)->get('/admin')->assertForbidden();
    }

    public function test_cancelling_a_paid_order_releases_stock_and_records_refund(): void
    {
        $order = $this->paidOrder(qty: 3);
        $product = $order->items->first()->product;
        $admin = $this->userWithRole(Access::SUPER_ADMIN);

        $this->workflow->transition($order, 'cancelled', $admin, 'Out of stock', ['reason' => 'Item damaged']);

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('paid', $order->payment_status, 'Still paid until the refund is completed');
        $this->assertSame(0, $product->inventory()->value('quantity_reserved'));
        $refund = $order->refunds()->firstOrFail();
        $this->assertSame(['pending', $order->total], [$refund->status, $refund->amount]);

        $this->workflow->completeRefund($refund, 'MPESA-RF123', $admin);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame('refunded', $order->payments()->first()->status);
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'refund_completed');
    }

    public function test_paid_customer_cancellation_becomes_a_flagged_request(): void
    {
        $order = $this->paidOrder();

        $this->actingAs($order->user)->post(route('account.orders.cancel', $order), ['reason' => 'Wrong address'])->assertSessionHas('status');

        $order->refresh();
        $this->assertSame('awaiting_customer_care_confirmation', $order->status);
        $this->assertNotNull($order->cancellation_requested_at);
        $this->assertNotNull($order->flagged_at);
        $this->expectException(DomainException::class);
        $this->workflow->transition($order, 'confirmed');   // must resolve the flag first
    }

    // ── Admin panel & permissions ─────────────────────────────

    public function test_admin_pages_render(): void
    {
        $order = $this->paidOrder();
        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN));

        $this->get(OrderResource::getUrl('index'))->assertOk();
        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk()->assertSee($order->order_number);
        $this->get(DeliveryAreaResource::getUrl('index'))->assertOk();
        $this->get(RiderResource::getUrl('index'))->assertOk();
        $this->get(PaymentResource::getUrl('index'))->assertOk();
        $this->get(RefundResource::getUrl('index'))->assertOk();
        $this->get(StoreSettings::getUrl())->assertOk();
        $this->get('/admin')->assertOk();
    }

    public function test_customer_care_confirms_but_cannot_cancel_or_change_settings(): void
    {
        $order = $this->paidOrder();
        $care = $this->userWithRole(Access::CUSTOMER_CARE);
        $this->actingAs($care);

        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk();
        $this->get(StoreSettings::getUrl())->assertForbidden();
        $this->get(RiderResource::getUrl('index'))->assertForbidden();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionVisible('confirm')
            ->assertActionHidden('cancel')
            ->assertActionHidden('assignRider')
            ->callAction('confirm');

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame($care->id, $order->fresh()->confirmed_by);
    }

    public function test_settings_page_saves_values_used_for_pricing(): void
    {
        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN));

        Livewire::test(StoreSettings::class)
            ->fillForm(['free_delivery_threshold' => 80000, 'default_delivery_fee' => 4500, 'payment_window_minutes' => 30, 'support_email' => 'help@example.test'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(80000, Setting::int('free_delivery_threshold'));
        $this->assertSame(4500, Setting::int('default_delivery_fee'));
        $this->assertSame('help@example.test', \App\Support\Contact::email());
    }

    public function test_admin_registers_a_rider_who_can_sign_in_to_rider_dashboard(): void
    {
        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN));

        Livewire::test(\App\Filament\Resources\Riders\Pages\ManageRiders::class)
            ->callAction('create', ['name' => 'Juma Rider', 'email' => 'juma@example.test', 'phone' => '0755123456',
                'password' => 'secret123', 'vehicle' => 'motorbike', 'is_active' => true])
            ->assertHasNoActionErrors();

        $rider = Rider::firstOrFail();
        $this->assertTrue($rider->user->hasRole(Access::RIDER));

        auth()->logout();
        $this->post(route('login'), ['email' => 'juma@example.test', 'password' => 'secret123'])->assertRedirect(route('rider.index'));
        $this->get(route('rider.index'))->assertOk()->assertSee('My deliveries');
    }
}

<?php

namespace Tests\Feature;

use App\Events\OrderLocationChanged;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Mail\EventNotificationMail;
use App\Models\DeliveryArea;
use App\Models\DeliveryGpsLocation;
use App\Models\LocationAccessLog;
use App\Models\LocationSharingSession;
use App\Models\LocationUpdate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpsLocationService;
use App\Services\OrderWorkflow;
use App\Support\Access;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Customer GPS delivery location: sharing, Customer Care verification, assigned-rider access,
 * optional live sharing, privacy and audit.
 */
class GpsDeliveryLocationTest extends TestCase
{
    private const DAR = ['latitude' => -6.7924, 'longitude' => 39.2083, 'accuracy' => 12];

    private OrderWorkflow $workflow;

    private User $care;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Event::fake([OrderLocationChanged::class]);
        Setting::put(['support_phone' => '0717998873', 'support_email' => 'care@lincare.test']);
        $this->care = $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'care@example.test', 'name' => 'Neema Care']);
        $this->customer = $this->userWithRole(Access::CUSTOMER, ['email' => 'asha@example.test', 'phone' => '0712345678']);
        $this->workflow = app(OrderWorkflow::class);
    }

    private function paidOrder(?User $customer = null, string $status = 'confirmed'): Order
    {
        $customer ??= $this->customer;
        $area = DeliveryArea::firstOrCreate(['region' => 'Dar es Salaam', 'district' => 'Kinondoni', 'ward' => 'Wazo'], ['delivery_fee' => 3000]);
        $product = Product::factory()->published()->withStock(20)->create(['price' => 5000]);
        $order = Order::create([
            'user_id' => $customer->id, 'customer_name' => 'Asha Juma', 'customer_phone' => '0712345678',
            'customer_email' => $customer->email, 'delivery_area_id' => $area->id, 'region' => 'Dar es Salaam',
            'district' => 'Kinondoni', 'ward' => 'Wazo', 'street' => 'Wazo Road', 'house_number' => 'House 7',
            'subtotal' => 10000, 'delivery_fee' => 3000, 'total' => 13000, 'payment_expires_at' => now()->addHour(),
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2, 'unit_price' => 5000, 'line_total' => 10000]);
        $this->workflow->reserveStock($order);
        $order->payments()->create(['reference' => 'REF'.$order->id, 'amount' => 13000, 'status' => 'paid', 'verified_at' => now(), 'channel' => 'M-PESA']);
        $order->forceFill(['payment_status' => 'paid', 'paid_at' => now()])->save();
        $this->workflow->transition($order, 'awaiting_customer_care_confirmation');
        if ($status !== 'awaiting_customer_care_confirmation') {
            $this->workflow->transition($order->refresh(), 'confirmed', $this->care);
        }

        return $order->refresh();
    }

    private function rider(string $email = 'rider@example.test'): Rider
    {
        $user = $this->userWithRole(Access::RIDER, ['email' => $email, 'name' => 'Juma Rider']);

        return Rider::create(['user_id' => $user->id, 'phone' => '0755000111']);
    }

    private function assigned(Rider $rider): Order
    {
        $order = $this->paidOrder();
        $this->confirmLocation($order);
        $this->workflow->assignRider($order->refresh(), $rider);

        return $order->refresh();
    }

    // 1. Customer shares GPS (with permission: only on explicit POST from their own order page)

    public function test_customer_shares_gps_for_own_order_and_customer_care_is_notified(): void
    {
        $order = $this->paidOrder();

        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), self::DAR + ['landmark' => 'Opposite the mosque', 'directions' => 'Blue gate'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('pin.status', 'pending');

        $pin = $order->currentGpsLocation()->first();
        $this->assertSame(-6.7924, $pin->latitude);
        $this->assertSame(39.2083, $pin->longitude);
        $this->assertSame(12.0, $pin->accuracy_m);
        $this->assertSame('Opposite the mosque', $pin->landmark);
        $this->assertSame('order_page', $pin->source);

        // Customer Care: dashboard + email, with the clickable phone but WITHOUT coordinates.
        $n = $this->care->notifications()->where('type', 'lincare.location.gps_shared')->first();
        $this->assertNotNull($n);
        $this->assertSame('tel:+255712345678', $n->data['lc']['phone_tel']);
        $this->assertStringNotContainsString('39.2083', json_encode($n->data));
        Mail::assertQueued(EventNotificationMail::class, function ($m) {
            if ($m->event->type !== 'location.gps_shared' || ! $m->hasTo('care@example.test')) {
                return false;
            }
            $html = $m->render();
            $this->assertStringNotContainsString('39.2083', $html);
            $this->assertStringContainsString('tel:+255712345678', $html);

            return true;
        });

        $this->assertDatabaseHas('location_access_logs', ['order_id' => $order->id, 'user_id' => $this->customer->id, 'action' => 'share']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery.gps_shared', 'auditable_id' => $order->id]);
        Event::assertDispatched(OrderLocationChanged::class, fn ($e) => $e->orderId === $order->id && $e->kind === 'pin'
            && $e->broadcastOn()[0]->name === 'private-orders.'.$order->id.'.location');
    }

    public function test_browser_capture_time_is_stored_in_the_app_timezone(): void
    {
        $order = $this->paidOrder();
        $takenAt = now()->subMinutes(3)->startOfSecond();

        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), self::DAR + ['captured_at' => $takenAt->getTimestampMs()])
            ->assertOk();

        $pin = $order->currentGpsLocation()->first();
        $this->assertTrue($pin->captured_at->equalTo($takenAt), 'Stored '.$pin->captured_at.' expected '.$takenAt);
    }

    public function test_sharing_again_replaces_the_previous_location(): void
    {
        $order = $this->paidOrder();
        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), self::DAR)->assertOk();
        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), ['latitude' => -6.80, 'longitude' => 39.25, 'accuracy' => 8])->assertOk();

        $this->assertSame(2, DeliveryGpsLocation::where('order_id', $order->id)->count());
        $this->assertSame(1, DeliveryGpsLocation::where('order_id', $order->id)->where('is_current', true)->count());
        $this->assertSame('superseded', DeliveryGpsLocation::where('order_id', $order->id)->oldest('id')->first()->verification_status);
        $this->assertSame(-6.80, $order->currentGpsLocation()->first()->latitude);
    }

    public function test_invalid_or_foreign_locations_are_refused(): void
    {
        $order = $this->paidOrder();
        $other = $this->userWithRole(Access::CUSTOMER, ['email' => 'other@example.test']);

        $this->actingAs($other)->postJson(route('account.orders.location.share', $order), self::DAR)->assertNotFound();
        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), ['latitude' => 51.5, 'longitude' => -0.12])
            ->assertStatus(422)->assertJsonPath('ok', false);                                          // outside Tanzania
        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), ['latitude' => 'abc', 'longitude' => 39.2])->assertStatus(422);
        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), ['accuracy' => 9000] + self::DAR)->assertStatus(422);
        $this->assertSame(0, DeliveryGpsLocation::count());

        auth()->logout();
        $this->post(route('account.orders.location.share', $order), self::DAR)->assertRedirect(route('login'));

        $this->workflow->transition($order, 'cancelled', $this->care, 'test', ['reason' => 'test']);
        $this->actingAs($this->customer)->postJson(route('account.orders.location.share', $order), self::DAR)->assertStatus(422);
    }

    public function test_checkout_keeps_the_optional_gps_pin_and_saves_it_on_the_order(): void
    {
        $product = Product::factory()->published()->withStock(10)->create(['price' => 2500]);
        $area = DeliveryArea::firstOrCreate(['region' => 'Dar es Salaam', 'district' => 'Kinondoni', 'ward' => 'Wazo'], ['delivery_fee' => 3000, 'is_active' => true]);
        $this->actingAs($this->customer)->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);

        $details = ['customer_name' => 'Asha Juma', 'customer_phone' => '0712345678', 'customer_email' => 'asha@example.test',
            'delivery_area_id' => $area->id, 'street' => 'Wazo Road'];
        $this->actingAs($this->customer)->post(route('checkout.store'), $details + ['gps_latitude' => 51.5, 'gps_longitude' => -0.1])
            ->assertSessionHasErrors('gps_latitude');
        $this->actingAs($this->customer)->post(route('checkout.store'), $details + ['gps_latitude' => -6.7924, 'gps_longitude' => 39.2083, 'gps_accuracy' => 15])
            ->assertRedirect(route('checkout.review'));
        $this->assertSame('-6.7924', (string) session('checkout.draft.gps_latitude'));

        // The order is created by place(); the pin is then saved with source "checkout" and no separate alert.
        $order = $this->paidOrder();
        app(GpsLocationService::class)->share($order, $this->customer, self::DAR, 'checkout');
        $this->assertSame('checkout', $order->currentGpsLocation()->first()->source);
        $this->assertSame(0, $this->care->notifications()->where('type', 'lincare.location.gps_shared')->count());

        $this->actingAs($this->customer)->get(route('checkout'))->assertOk()->assertSee('Share your exact location')->assertSee('Update my location')->assertSee('data-gps-share', false);
    }

    // 2. Customer Care verification

    public function test_customer_care_approves_location_and_completes_the_confirmation(): void
    {
        $rider = $this->rider();
        $order = $this->paidOrder();
        $this->confirmLocation($order);                 // phone confirmation first (assignment rule), GPS added afterwards
        $this->workflow->assignRider($order->refresh(), $rider);
        $pin = app(GpsLocationService::class)->share($order->refresh(), $this->customer, self::DAR + ['landmark' => 'Mosque'], 'order_page');

        app(GpsLocationService::class)->verify($pin, $this->care, 'approved', [
            'confirm_location' => true, 'confirmed_address' => 'Plot 7, Wazo Road', 'additional_directions' => 'Blue gate', 'notes' => 'Checked by phone',
        ]);

        $this->assertSame('approved', $pin->fresh()->verification_status);
        $order->refresh();
        $this->assertTrue($order->locationConfirmed());
        $this->assertSame('Plot 7, Wazo Road', $order->locationConfirmation->confirmed_address);
        $this->assertSame('Blue gate', $order->locationConfirmation->additional_directions);
        $this->assertDatabaseHas('delivery_location_verifications', ['gps_location_id' => $pin->id, 'decision' => 'approved', 'verified_by' => $this->care->id]);
        $this->assertSame(1, $this->customer->notifications()->where('type', 'lincare.location.gps_verified')->count());
        $this->assertSame(1, $rider->user->notifications()->where('type', 'lincare.location.gps_verified')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery.gps_approved', 'auditable_id' => $order->id]);
    }

    public function test_customer_care_rejects_location_and_the_customer_is_asked_again(): void
    {
        $order = $this->paidOrder();
        $pin = app(GpsLocationService::class)->share($order, $this->customer, self::DAR, 'order_page');

        try {
            app(GpsLocationService::class)->verify($pin, $this->care, 'rejected', []);
            $this->fail('A rejection needs a reason');
        } catch (\DomainException) {
        }
        app(GpsLocationService::class)->verify($pin, $this->care, 'rejected', ['notes' => 'The pin is in the sea — please share again from home.']);

        $this->assertSame('rejected', $pin->fresh()->verification_status);
        $this->assertFalse($order->refresh()->locationConfirmed());
        Mail::assertQueued(EventNotificationMail::class, fn ($m) => $m->event->type === 'location.gps_rejected' && $m->hasTo('asha@example.test'));
        $this->actingAs($this->customer)->get(route('account.orders.show', $order))->assertOk()
            ->assertSee('Customer Care needs a new location')->assertSee('The pin is in the sea');

        // Riders and customers cannot verify.
        $this->expectException(\DomainException::class);
        app(GpsLocationService::class)->verify($pin->fresh(), $this->customer, 'approved');
    }

    public function test_customer_care_verifies_from_the_admin_order_page(): void
    {
        $order = $this->paidOrder();
        app(GpsLocationService::class)->share($order, $this->customer, self::DAR, 'order_page');

        $this->actingAs($this->care);
        $this->get('/admin/orders/'.$order->order_number)->assertOk()->assertSee('GPS delivery location')->assertSee('data-live-map', false)
            ->assertSee('leaflet.js', false);
        Livewire::test(ViewOrder::class, ['record' => $order->order_number])
            ->callAction('verifyGps', ['decision' => 'approved', 'confirm_location' => true, 'confirmed_address' => 'Plot 7, Wazo Road'])
            ->assertHasNoActionErrors();
        $this->assertSame('approved', $order->currentGpsLocation()->first()->verification_status);
        $this->assertTrue($order->refresh()->locationConfirmed());

        Livewire::test(ViewOrder::class, ['record' => $order->order_number])
            ->callAction('setGps', ['latitude' => -6.75, 'longitude' => 39.22, 'landmark' => 'Shell station'])->assertHasNoActionErrors();
        $this->assertSame('care', $order->currentGpsLocation()->first()->source);
        $this->assertSame('approved', $order->currentGpsLocation()->first()->verification_status);
    }

    // 3. Rider access: assigned rider only, active delivery only

    public function test_only_the_assigned_rider_sees_the_customer_location(): void
    {
        $rider = $this->rider();
        $other = $this->rider('other.rider@example.test');
        $order = $this->assigned($rider);
        app(GpsLocationService::class)->share($order, $this->customer, self::DAR, 'order_page');

        $this->actingAs($rider->user)->getJson(route('rider.location', $order))->assertOk()
            ->assertJsonPath('pin.lat', -6.7924)->assertJsonPath('pin.accuracy', 12)->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($rider->user)->get(route('rider.show', $order))->assertOk()->assertSee('data-live-map', false)->assertSee('Open navigation');
        $this->actingAs($other->user)->getJson(route('rider.location', $order))->assertNotFound();
        $this->actingAs($this->customer)->getJson(route('rider.location', $order))->assertForbidden();
        $this->actingAs($rider->user)->getJson(route('staff.orders.location', $order))->assertForbidden();
        $this->actingAs($this->care)->getJson(route('staff.orders.location', $order))->assertOk()->assertJsonPath('pin.lat', -6.7924);

        // Access is logged, polling at most once per 10 minutes per person.
        $this->actingAs($rider->user)->getJson(route('rider.location', $order))->assertOk();
        $this->assertSame(1, LocationAccessLog::where('order_id', $order->id)->where('user_id', $rider->user_id)->where('action', 'live_feed')->count());
        $this->assertSame(1, LocationAccessLog::where('order_id', $order->id)->where('user_id', $rider->user_id)->where('action', 'view_page')->count());

        // Reassigned → the previous rider loses access.
        $this->workflow->assignRider($order->refresh(), $other);
        $this->actingAs($rider->user)->getJson(route('rider.location', $order))->assertNotFound();
        $this->actingAs($other->user)->getJson(route('rider.location', $order))->assertOk();
    }

    public function test_private_channel_authorises_only_the_assigned_rider_and_customer_care(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'testkey',
            'broadcasting.connections.reverb.secret' => 'testsecret', 'broadcasting.connections.reverb.app_id' => '1']);
        app()->forgetInstance(\Illuminate\Broadcasting\BroadcastManager::class);
        \Illuminate\Support\Facades\Broadcast::clearResolvedInstances();
        require base_path('routes/channels.php');

        $rider = $this->rider();
        $other = $this->rider('other.rider@example.test');
        $order = $this->assigned($rider);
        $body = ['channel_name' => 'private-orders.'.$order->id.'.location', 'socket_id' => '1234.5678'];

        $this->actingAs($rider->user)->post('/broadcasting/auth', $body)->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs($this->care)->post('/broadcasting/auth', $body)->assertOk();
        $this->actingAs($other->user)->post('/broadcasting/auth', $body)->assertForbidden();
        $this->actingAs($this->customer)->post('/broadcasting/auth', $body)->assertForbidden();
        $this->assertDatabaseHas('location_access_logs', ['order_id' => $order->id, 'user_id' => $rider->user_id, 'action' => 'channel_auth']);
    }

    // 4. Optional live sharing

    public function test_live_sharing_updates_are_rate_limited_deduplicated_and_expire(): void
    {
        $rider = $this->rider();
        $order = $this->assigned($rider);
        $start = Carbon::parse('2026-12-11 10:00:00');
        Carbon::setTestNow($start);

        $this->actingAs($this->customer)->postJson(route('account.orders.live.start', $order))->assertOk()->assertJsonPath('live.status', 'active');
        $this->assertSame(1, $rider->user->notifications()->where('type', 'lincare.location.live_started')->count());

        $url = route('account.orders.live.update', $order);
        $this->actingAs($this->customer)->postJson($url, self::DAR)->assertOk()->assertJsonPath('stored', true);
        $this->actingAs($this->customer)->postJson($url, ['latitude' => -6.7930, 'longitude' => 39.2090])->assertOk()
            ->assertJsonPath('stored', false)->assertJsonPath('reason', 'too_soon');
        Carbon::setTestNow($start->copy()->addSeconds(10));
        $this->actingAs($this->customer)->postJson($url, ['latitude' => -6.79241, 'longitude' => 39.20831])->assertOk()
            ->assertJsonPath('reason', 'unchanged');                                                    // ~1 m: duplicate
        Carbon::setTestNow($start->copy()->addSeconds(20));
        $this->actingAs($this->customer)->postJson($url, ['latitude' => -6.7950, 'longitude' => 39.2100, 'accuracy' => 9])->assertOk()
            ->assertJsonPath('stored', true);
        $this->assertSame(2, LocationUpdate::where('order_id', $order->id)->count());
        Event::assertDispatched(OrderLocationChanged::class, fn ($e) => $e->kind === 'live' && $e->payload['point']['lat'] === -6.795);

        // Rider feed shows the live point.
        $this->actingAs($rider->user)->getJson(route('rider.location', $order))->assertJsonPath('live.status', 'active')->assertJsonPath('live.point.lat', -6.795);

        // Another customer cannot push into this session.
        $other = $this->userWithRole(Access::CUSTOMER, ['email' => 'x@example.test']);
        $this->actingAs($other)->postJson($url, self::DAR)->assertNotFound();

        // Time limit.
        Carbon::setTestNow($start->copy()->addMinutes((int) config('gps.live.session_minutes') + 1));
        $this->actingAs($this->customer)->postJson($url, self::DAR)->assertStatus(409)->assertJsonPath('state', 'expired');
        $this->assertSame('expired', LocationSharingSession::where('order_id', $order->id)->first()->status);
        Carbon::setTestNow();
    }

    public function test_live_sharing_stops_on_request_and_when_the_delivery_finishes(): void
    {
        $order = $this->paidOrder(status: 'awaiting_customer_care_confirmation');
        $this->actingAs($this->customer)->postJson(route('account.orders.live.start', $order))->assertStatus(422);  // not confirmed yet

        $rider = $this->rider();
        $this->workflow->transition($order, 'confirmed', $this->care);
        $this->confirmLocation($order);
        $this->workflow->assignRider($order->refresh(), $rider);

        $this->actingAs($this->customer)->postJson(route('account.orders.live.start', $order))->assertOk();
        $this->actingAs($this->customer)->postJson(route('account.orders.live.stop', $order))->assertOk();
        $this->assertSame('stopped', LocationSharingSession::where('order_id', $order->id)->latest('id')->first()->status);
        $this->actingAs($this->customer)->postJson(route('account.orders.live.update', $order), self::DAR)->assertStatus(409)->assertJsonPath('state', 'stopped');

        $this->actingAs($this->customer)->postJson(route('account.orders.live.start', $order))->assertOk();
        $admin = $this->userWithRole(Access::SUPER_ADMIN, ['email' => 'boss.admin@example.test']);
        $this->workflow->transition($order->refresh(), 'processing', $admin);
        $this->workflow->transition($order->refresh(), 'ready_for_dispatch', $admin);
        $this->workflow->transition($order->refresh(), 'out_for_delivery', $rider->user);
        $this->workflow->transition($order->refresh(), 'delivered', $rider->user, 'Delivered', ['note' => 'ok']);

        $this->assertSame('ended', LocationSharingSession::where('order_id', $order->id)->latest('id')->first()->status);
        $this->actingAs($this->customer)->postJson(route('account.orders.live.update', $order), self::DAR)->assertStatus(409);
        // After delivery the rider no longer sees the customer's location.
        $this->actingAs($rider->user)->getJson(route('rider.location', $order))->assertNotFound();
    }

    public function test_sessions_expire_on_schedule_and_old_points_are_pruned(): void
    {
        $order = $this->assigned($this->rider());
        $session = app(GpsLocationService::class)->startLive($order, $this->customer);
        LocationUpdate::create(['session_id' => $session->id, 'order_id' => $order->id, 'latitude' => -6.79, 'longitude' => 39.2]);
        LocationUpdate::where('session_id', $session->id)->update(['created_at' => now()->subDays(40)]);

        $this->travel((int) config('gps.live.session_minutes') + 2)->minutes();
        $this->artisan('gps:maintain --prune')->assertSuccessful();

        $this->assertSame('expired', $session->fresh()->status);
        $this->assertSame(0, LocationUpdate::count());
    }

    // 5. Privacy & security

    public function test_coordinates_never_appear_in_urls_and_location_is_allowed_by_the_browser_policy(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/\{(lat|lng|latitude|longitude|coords?)\}/i', $route->uri());
        }
        $this->get('/')->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), usb=(), magnetometer=(), gyroscope=(), accelerometer=()');

        $order = $this->paidOrder();
        $this->actingAs($this->customer)->get(route('account.orders.show', $order))->assertOk()
            ->assertSee('Share my location')->assertSee('Start live sharing')->assertSee('this page stays open', false);
    }
}

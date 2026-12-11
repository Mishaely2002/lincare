<?php

namespace Tests\Feature;

use App\Filament\Pages\LocationConfirmations;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Widgets\MarketBossOverview;
use App\Mail\DeliveryAssignmentMail;
use App\Mail\EventNotificationMail;
use App\Mail\StaffOrderAlertMail;
use App\Models\DeliveryArea;
use App\Models\DeliveryCommunication;
use App\Models\DeliveryLocationConfirmation;
use App\Models\NotificationEvent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationCenter;
use App\Services\OrderWorkflow;
use App\Support\Access;
use App\Support\Phone;
use DomainException;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Centralised notification engine (email + dashboard), click-to-call and
 * customer → Customer Care → rider delivery location coordination.
 */
class NotificationEngineTest extends TestCase
{
    private OrderWorkflow $workflow;

    private User $care;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::put(['support_phone' => '0717998873', 'support_email' => 'care@lincare.test']);
        $this->care = $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'care@example.test', 'name' => 'Neema Care']);
        $this->workflow = app(OrderWorkflow::class);
    }

    private function paidOrder(?User $customer = null): Order
    {
        $customer ??= $this->userWithRole(Access::CUSTOMER, ['email' => User::where('email', 'asha@example.test')->exists() ? 'asha'.uniqid().'@example.test' : 'asha@example.test', 'phone' => '0712345678']);
        $area = DeliveryArea::firstOrCreate(['region' => 'Dar es Salaam', 'district' => 'Kinondoni', 'ward' => 'Wazo'], ['delivery_fee' => 3000]);
        $product = Product::factory()->published()->withStock(20)->create(['price' => 5000, 'name' => 'Sundrop Oil 1L']);

        $order = Order::create([
            'user_id' => $customer->id, 'customer_name' => 'Asha Juma', 'customer_phone' => '0712345678',
            'customer_email' => 'asha@example.test', 'delivery_area_id' => $area->id, 'region' => 'Dar es Salaam',
            'district' => 'Kinondoni', 'ward' => 'Wazo', 'street' => 'Wazo Road', 'house_number' => 'House 7',
            'landmark' => 'Near Wazo market', 'delivery_instructions' => 'Call at the gate',
            'subtotal' => 10000, 'delivery_fee' => 3000, 'total' => 13000, 'payment_expires_at' => now()->addHour(),
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'quantity' => 2, 'unit_price' => 5000, 'line_total' => 10000]);
        $this->workflow->reserveStock($order);
        $order->payments()->create(['reference' => 'REF'.$order->id, 'amount' => 13000, 'status' => 'paid', 'verified_at' => now(), 'channel' => 'M-PESA']);
        $order->forceFill(['payment_status' => 'paid', 'paid_at' => now()])->save();

        return $this->workflow->transition($order, 'awaiting_customer_care_confirmation');
    }

    private function rider(string $email = 'rider@example.test'): Rider
    {
        $user = $this->userWithRole(Access::RIDER, ['email' => $email, 'name' => 'Juma Rider']);

        return Rider::create(['user_id' => $user->id, 'phone' => '0755000111']);
    }

    /** Paid, confirmed, location confirmed and assigned to $rider. */
    private function assignedOrder(Rider $rider): Order
    {
        $order = $this->paidOrder();
        $this->workflow->transition($order, 'confirmed', $this->care);
        $this->confirmLocation($order);
        $this->workflow->assignRider($order->refresh(), $rider);

        return $order->refresh();
    }

    private function dbNotifications(User $user, string $type)
    {
        return $user->notifications()->where('type', 'lincare.'.$type)->get();
    }

    // 1 ─ Customer Care receives customer activity notifications ─────────

    public function test_customer_care_receives_customer_activity_notifications(): void
    {
        $this->post(route('register'), [
            'name' => 'Baraka Mushi', 'email' => 'baraka@example.test', 'phone' => '0754 111 222',
            'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
        ])->assertRedirect();
        // Customer Care hears about the new customer once the account is activated.
        $this->assertCount(0, $this->dbNotifications($this->care, 'customer.registered'));
        $this->get(\App\Models\User::where('email', 'baraka@example.test')->firstOrFail()->activationUrl());
        $this->post(route('login'), ['email' => 'baraka@example.test', 'password' => 'Secret-pass-123'])->assertRedirect();

        $registered = $this->dbNotifications($this->care, 'customer.registered');
        $this->assertCount(1, $registered);
        $this->assertSame('tel:+255754111222', $registered->first()->data['lc']['phone_tel']);
        Mail::assertQueued(EventNotificationMail::class, fn ($m) => $m->event->type === 'customer.registered' && $m->hasTo('care@example.test'));

        // Cart activity: dashboard only by default, once per customer per day.
        $product = Product::factory()->published()->withStock(10)->create(['price' => 2500]);
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->assertCount(1, $this->dbNotifications($this->care, 'cart.activity'));
        Mail::assertNotQueued(EventNotificationMail::class, fn ($m) => $m->event->type === 'cart.activity');

        // New order → "confirm location" alert with eligibility details.
        $order = $this->paidOrder();
        app(NotificationCenter::class)->record('order.placed', 'order:'.$order->id, $order);
        $placed = $this->dbNotifications($this->care, 'order.placed')->first();
        $this->assertSame('New order — confirm the delivery location', $placed->data['title']);
        $this->assertStringContainsString('Kinondoni', $placed->data['body']);

        // Successful payment reached Customer Care too.
        $this->assertCount(1, $this->dbNotifications($this->care, 'payment.received'));
    }

    // 2 ─ Clickable telephone numbers in emails ──────────────────────────

    public function test_customer_telephone_numbers_are_clickable_in_emails(): void
    {
        $order = $this->paidOrder();
        $event = app(NotificationCenter::class)->record('order.placed', 'order:'.$order->id, $order);

        (new EventNotificationMail($event, 'customer_care'))
            ->assertSeeInHtml('href="tel:+255712345678"', false)
            ->assertSeeInHtml('CALL CUSTOMER TO CONFIRM LOCATION')
            ->assertSeeInHtml('0712345678')                 // the customer's number as registered
            ->assertSeeInHtml('Wazo Road')
            ->assertSeeInHtml('Delivery fee');

        (new StaffOrderAlertMail($order, 'paid_order_needs_confirmation'))
            ->assertSeeInHtml('href="tel:+255712345678"', false)
            ->assertSeeInHtml('Awaiting Location Confirmation');

        $this->assertSame('0712345678', $order->fresh()->customer_phone, 'Original number is preserved');
    }

    // 3 ─ Clickable telephone numbers in internal notifications ──────────

    public function test_customer_telephone_numbers_are_clickable_in_internal_notifications(): void
    {
        $this->paidOrder();
        $notification = $this->dbNotifications($this->care, 'payment.received')->first();

        $this->assertSame('filament', $notification->data['format']);
        $urls = collect($notification->data['actions'])->pluck('url');
        $this->assertContains('tel:+255712345678', $urls);
        $this->assertTrue($urls->contains(fn ($u) => str_contains((string) $u, '/admin/orders/')));

        // The admin bell renders the stored notification with a working tel: link.
        $html = \Filament\Notifications\Notification::fromDatabase($notification)->toHtml();
        $this->assertStringContainsString('href="tel:+255712345678"', $html);
        $this->assertStringContainsString('Call 0712345678', $html);
    }

    // 4 ─ Tanzanian number normalisation ─────────────────────────────────

    public function test_tanzanian_telephone_numbers_are_normalised(): void
    {
        foreach ([
            '0712345678' => '+255712345678',
            '0712 345 678' => '+255712345678',
            '712345678' => '+255712345678',
            '255712345678' => '+255712345678',
            '+255 712 345 678' => '+255712345678',
            '00255712345678' => '+255712345678',
            '0754-111-222' => '+255754111222',
            '0222123456' => '+255222123456',
            '+44 20 7946 0958' => '+442079460958',
        ] as $raw => $e164) {
            $this->assertSame($e164, Phone::e164($raw), $raw);
            $this->assertSame('tel:'.$e164, Phone::tel($raw));
        }
        foreach (['', 'abc', '07123', '0012', '25501234567', '071234567890', '+255 012 345 678', 'call me'] as $bad) {
            $this->assertNull(Phone::e164($bad), $bad);
            $this->assertNull(Phone::tel($bad));
        }
        $this->assertSame('0712 345 678', Phone::display('+255712345678'));
    }

    // 5 ─ Customer Care records the location confirmation ────────────────

    public function test_customer_care_records_location_confirmation_before_dispatch(): void
    {
        $order = $this->paidOrder();
        $rider = $this->rider();
        $this->workflow->transition($order, 'confirmed', $this->care);
        $this->actingAs($this->care);

        try {
            $this->workflow->assignRider($order->refresh(), $rider);
            $this->fail('A rider must not be assigned before the location is confirmed.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('delivery location', $e->getMessage());
        }
        $this->assertSame(1, LocationConfirmations::queue()->whereKey($order->id)->count());

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionVisible('callCustomer')
            ->callAction('recordLocation', data: [
                'status' => 'location_confirmed',
                'confirmed_address' => 'House 7, Wazo Road',
                'delivery_area_id' => $order->delivery_area_id,
                'landmark' => 'Blue gate opposite Wazo market',
                'additional_directions' => 'Turn left after the petrol station',
                'alternative_contact_number' => '0688 000 111',
                'contact_notes' => 'Customer at home after 5 pm',
                'confirmed_at' => now()->format('Y-m-d H:i'),
            ])->assertHasNoActionErrors();

        $loc = $order->fresh()->locationConfirmation;
        $this->assertSame('location_confirmed', $loc->location_confirmation_status);
        $this->assertSame($this->care->id, $loc->confirmed_by);
        $this->assertSame('Blue gate opposite Wazo market', $loc->landmark);
        $this->assertSame('0688 000 111', $loc->alternative_contact_number);
        $this->assertSame('Kinondoni', $loc->district);
        $this->assertNotNull($loc->confirmed_at);
        $this->assertDatabaseHas('delivery_communications', ['order_id' => $order->id, 'communication_type' => 'call', 'communication_status' => 'location_confirmed', 'created_by' => $this->care->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery.location_recorded', 'auditable_id' => $order->id]);
        $this->assertSame(0, LocationConfirmations::queue()->whereKey($order->id)->count());

        $this->workflow->assignRider($order->refresh(), $rider);
        $this->assertSame($rider->id, $order->fresh()->rider_id);
        $this->assertSame('assigned', $order->fresh()->rider_status);

        // Unreachable / invalid alternative numbers are recorded or rejected properly.
        $other = $this->paidOrder();
        $this->expectException(DomainException::class);
        app(\App\Services\DeliveryCoordinator::class)->recordConfirmation($other, ['status' => 'unreachable', 'alternative_contact_number' => 'not-a-number'], $this->care);
    }

    // 6 ─ Location clarification request to the customer ─────────────────

    public function test_customers_receive_location_clarification_requests(): void
    {
        $order = $this->paidOrder();
        $this->actingAs($this->care);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('requestLocation', data: ['items' => ['exact_location', 'landmark'], 'message' => 'Which floor is your office on?'])
            ->assertHasNoActionErrors();

        Mail::assertQueued(EventNotificationMail::class, function ($m) use ($order) {
            if ($m->event->type !== 'location.request' || ! $m->hasTo('asha@example.test')) {
                return false;
            }
            $m->assertSeeInHtml($order->order_number)
                ->assertSeeInHtml('href="tel:+255717998873"', false)   // configured Customer Care number, clickable
                ->assertSeeInHtml('A nearby landmark')
                ->assertSeeInHtml('Which floor is your office on?')
                ->assertDontSeeInHtml('0755000111');

            return true;
        });
        $this->assertDatabaseHas('delivery_communications', ['order_id' => $order->id, 'communication_type' => 'email', 'communication_status' => 'details_requested']);

        $customer = $order->user;
        $this->assertCount(1, $this->dbNotifications($customer, 'location.request'));
        $this->actingAs($customer)->get(route('notifications.index'))->assertOk()
            ->assertSee('Help us find you for delivery')->assertSee('tel:+255717998873', false);
    }

    // 7 + 11 ─ Rider gets clickable phone + confirmed location ───────────

    public function test_riders_receive_clickable_customer_phone_and_confirmed_location(): void
    {
        $rider = $this->rider();
        $order = $this->assignedOrder($rider);

        Mail::assertQueued(DeliveryAssignmentMail::class, function ($m) use ($rider) {
            if (! $m->hasTo('rider@example.test') || $m->kind !== 'assigned') {
                return false;
            }
            $this->assertSame('NEW DELIVERY ASSIGNED – LINCARE SUPERMARKET', $m->envelope()->subject);
            $m->assertSeeInHtml('href="tel:+255712345678"', false)
                ->assertSeeInHtml('CALL CUSTOMER')
                ->assertSeeInHtml('Asha Juma')
                ->assertSeeInHtml('Kinondoni')->assertSeeInHtml('Wazo')
                ->assertSeeInHtml('Opposite the blue mosque')          // confirmed landmark
                ->assertSeeInHtml('Second gate on the left')            // confirmed directions
                ->assertSeeInHtml('Call at the gate')                   // customer instructions
                ->assertSeeInHtml('Sundrop Oil 1L')->assertSeeInHtml('× 2')
                ->assertSeeInHtml('DA-')                                // assignment reference
                ->assertSeeInHtml(route('rider.show', $m->order))
                ->assertDontSeeInHtml('M-PESA');

            return true;
        });

        // Dashboard notification stores no customer details; the page shows them live.
        $notification = $this->dbNotifications($rider->user, 'rider.assigned')->first();
        $this->assertNull($notification->data['lc']['phone_tel']);
        $this->assertStringNotContainsString('0712345678', json_encode($notification->data));

        $this->actingAs($rider->user)->get(route('notifications.index'))->assertOk()->assertSee('tel:+255712345678', false);
        $this->get(route('rider.show', $order))->assertOk()
            ->assertSee('tel:+255712345678', false)->assertSee('CALL CUSTOMER')
            ->assertSee('Opposite the blue mosque')->assertSee('Second gate on the left');
    }

    // 8 ─ Riders only access their own deliveries ────────────────────────

    public function test_riders_only_access_assigned_deliveries_and_lose_access_on_reassignment(): void
    {
        $first = $this->rider('first@example.test');
        $other = $this->rider('other@example.test');
        $order = $this->assignedOrder($first);

        $this->actingAs($other->user);
        $this->get(route('rider.show', $order))->assertNotFound();
        $this->post(route('rider.contact', $order), ['outcome' => 'reached'])->assertNotFound();
        $this->get(route('notifications.index'))->assertDontSee('0712345678');

        $this->travel(1)->minutes();
        $this->workflow->assignRider($order->refresh(), $other);

        $this->actingAs($first->user);
        $this->get(route('rider.show', $order))->assertNotFound();
        $this->get(route('notifications.index'))->assertOk()->assertSee('Delivery reassigned')->assertDontSee('tel:+255712345678', false);
        $this->assertCount(1, $this->dbNotifications($first->user, 'rider.unassigned'));
    }

    // 9 ─ Riders record contact outcomes ─────────────────────────────────

    public function test_riders_record_customer_contact_outcomes(): void
    {
        $rider = $this->rider();
        $order = $this->assignedOrder($rider);
        $this->actingAs($rider->user);

        $this->post(route('rider.contact', $order), ['outcome' => 'reached', 'notes' => 'Customer answered'])->assertRedirect();
        $this->assertSame('contacted', $order->fresh()->rider_status);

        $this->post(route('rider.contact', $order), ['outcome' => 'location_confirmed', 'directions' => 'Red door behind the school'])->assertRedirect();
        $this->assertSame('location_confirmed', $order->fresh()->rider_status);
        $this->assertStringContainsString('Red door behind the school', $order->fresh()->locationConfirmation->additional_directions);
        $this->assertSame(2, DeliveryCommunication::where('order_id', $order->id)->where('communication_type', 'rider_report')->where('rider_id', $rider->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery.rider_contact', 'auditable_id' => $order->id]);

        // The rider can never change payment or delivery fee.
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(3000, $order->fresh()->delivery_fee);
    }

    // 10 ─ Customer Care alerted when the rider cannot reach the customer ─

    public function test_customer_care_is_alerted_when_rider_cannot_reach_customer(): void
    {
        $rider = $this->rider();
        $order = $this->assignedOrder($rider);
        $this->actingAs($rider->user);

        $this->post(route('rider.contact', $order), ['outcome' => 'unreachable'])->assertSessionHas('error');   // notes required
        $this->post(route('rider.contact', $order), ['outcome' => 'unreachable', 'notes' => 'Phone switched off, tried 3 times'])->assertRedirect();

        $this->assertSame('contact_pending', $order->fresh()->rider_status);
        $alert = $this->dbNotifications($this->care, 'delivery.issue')->first();
        $this->assertNotNull($alert);
        $this->assertSame('Rider report: Customer cannot be reached', $alert->data['title']);
        $this->assertSame('tel:+255712345678', $alert->data['lc']['phone_tel']);
        Mail::assertQueued(EventNotificationMail::class, function ($m) {
            if ($m->event->type !== 'delivery.issue' || ! $m->hasTo('care@example.test')) {
                return false;
            }
            $m->assertSeeInHtml('Phone switched off, tried 3 times')->assertSeeInHtml('href="tel:+255712345678"', false)
                ->assertSeeInHtml('href="tel:+255755000111"', false);   // rider's number too

            return true;
        });
    }

    // 12 ─ Channels are independent ──────────────────────────────────────

    public function test_email_and_dashboard_channels_work_independently(): void
    {
        $order = $this->paidOrder();
        $center = app(NotificationCenter::class);

        Setting::put([NotificationCatalog::settingKey('order.placed', 'mail') => false]);
        $center->record('order.placed', 'a', $order);
        $this->assertCount(1, $this->dbNotifications($this->care, 'order.placed'));
        Mail::assertNotQueued(EventNotificationMail::class, fn ($m) => $m->event->type === 'order.placed');

        Setting::put([NotificationCatalog::settingKey('order.placed', 'mail') => true, NotificationCatalog::settingKey('order.placed', 'database') => false]);
        $center->record('order.placed', 'b', $order);
        $this->assertCount(1, $this->dbNotifications($this->care, 'order.placed'));
        Mail::assertQueued(EventNotificationMail::class, fn ($m) => $m->event->type === 'order.placed' && $m->hasTo('care@example.test'));

        // Logged-out recipients still get email; the dashboard record waits for their next sign-in.
        $this->assertGuest();
        $this->assertTrue($this->care->unreadNotifications()->exists());
    }

    // 13 ─ Retries never duplicate business events ───────────────────────

    public function test_retries_do_not_duplicate_events_or_notifications(): void
    {
        $order = $this->paidOrder();
        $center = app(NotificationCenter::class);

        $event = $center->record('order.placed', 'order:'.$order->id, $order);
        $this->assertNotNull($event);
        $this->assertNull($center->record('order.placed', 'order:'.$order->id, $order), 'Same business event is ignored');

        // Queue retry of the fan-out (e.g. the worker crashed after sending).
        $center->deliver($event->fresh());
        (new \App\Listeners\DeliverBusinessNotifications($center))->handle(new \App\Events\BusinessEventRecorded($event->id));

        $this->assertSame(1, NotificationEvent::where('type', 'order.placed')->count());
        $this->assertCount(1, $this->dbNotifications($this->care, 'order.placed'));
        Mail::assertQueued(EventNotificationMail::class, fn ($m) => $m->event->type === 'order.placed' && $m->hasTo('care@example.test'));
        $this->assertSame(1, \App\Models\EmailLog::where('notification_event_id', $event->id)->count());

        // Payment webhook delivered twice → one payment alert.
        app(\App\Services\OrderNotifier::class)->staff($order, 'paid_order_needs_confirmation');
        $this->assertCount(1, $this->dbNotifications($this->care, 'payment.received'));
    }

    // 14 ─ Permissions and privacy ───────────────────────────────────────

    public function test_permissions_and_privacy(): void
    {
        $boss = $this->userWithRole(Access::MARKET_BOSS, ['email' => 'boss@example.test']);
        $order = $this->paidOrder();

        // Market Boss: payment confirmation without customer contact details.
        $bossNote = $this->dbNotifications($boss, 'payment.received')->first();
        $this->assertSame('Payment confirmed', $bossNote->data['title']);
        $this->assertStringNotContainsString('0712345678', json_encode($bossNote->data));
        Mail::assertQueued(EventNotificationMail::class, function ($m) {
            if ($m->event->type !== 'payment.received' || ! $m->hasTo('boss@example.test')) {
                return false;
            }
            // No customer contact details or address (the footer shows the store's own branches).
            $m->assertDontSeeInHtml('0712345678')->assertDontSeeInHtml('House 7')->assertDontSeeInHtml('Near Wazo market')->assertSeeInHtml('REF');

            return true;
        });
        $this->actingAs($boss);
        $this->assertTrue(MarketBossOverview::canView());
        $this->get(LocationConfirmations::getUrl())->assertForbidden();
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('callCustomer')->assertActionHidden('recordLocation');

        // Product managers have no customer-contact tools.
        $this->actingAs($this->userWithRole(Access::PRODUCT_MANAGER));
        $this->get(LocationConfirmations::getUrl())->assertForbidden();

        // Customers only see their own notifications.
        $customer = $order->user;
        $careNotification = $this->care->notifications()->first();
        $this->actingAs($customer)->post(route('notifications.open', $careNotification->id))->assertNotFound();
        $this->get(route('notifications.index'))->assertOk()->assertDontSee('New Payment Received')->assertDontSee('confirm the delivery location');

        // Riders cannot reach rider pages for unassigned orders; guests are sent to sign in.
        $rider = $this->rider();
        $this->actingAs($rider->user)->get(route('rider.show', $order))->assertNotFound();
        auth()->logout();
        $this->get(route('notifications.index'))->assertRedirect(route('login'));

        // Notification links never redirect off-site.
        $this->actingAs($this->care);
        $note = $this->care->notifications()->first();
        $note->forceFill(['data' => array_replace_recursive($note->data, ['lc' => ['url' => 'https://evil.example/phish']])])->save();
        $this->post(route('notifications.open', $note->id))->assertRedirect(route('notifications.index'));

        // Location confirmation can be switched off by an administrator.
        Setting::put(['require_location_confirmation' => false]);
        $this->workflow->transition($order->refresh(), 'confirmed', $this->care);
        $this->workflow->assignRider($order->refresh(), $rider);
        $this->assertSame($rider->id, $order->fresh()->rider_id);
        $this->assertSame('awaiting', $order->fresh()->locationStatus());
        $this->assertArrayHasKey('location_confirmed', DeliveryLocationConfirmation::STATUSES);
    }

    public function test_admin_pages_render_with_new_sections(): void
    {
        $rider = $this->rider();
        $order = $this->assignedOrder($rider);
        $this->actingAs($rider->user)->post(route('rider.contact', $order), ['outcome' => 'address_changed', 'notes' => 'Moved to Mbezi']);

        $admin = $this->userWithRole(Access::SUPER_ADMIN);
        $this->actingAs($admin);
        $this->get('/admin/orders/'.$order->order_number)->assertOk()
            ->assertSee('Delivery location')->assertSee('Delivery communication history')->assertSee('Moved to Mbezi');
        $this->get(LocationConfirmations::getUrl())->assertOk();
        $this->get(\App\Filament\Pages\EmailNotifications::getUrl())->assertOk()->assertSee('Notification channels per event');
        $this->get(\App\Filament\Pages\StoreSettings::getUrl())->assertOk()->assertSee('Customer Care telephone');
        $this->get('/admin')->assertOk();
    }
}

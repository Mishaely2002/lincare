<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailNotifications;
use App\Filament\Resources\EmailLogs\EmailLogResource;
use App\Mail\DailyBusinessReportMail;
use App\Mail\DeliveryAssignmentMail;
use App\Mail\NotificationTestMail;
use App\Mail\OrderStatusMail;
use App\Mail\StaffOrderAlertMail;
use App\Models\Category;
use App\Models\DailyReport;
use App\Models\EmailLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmailDispatcher;
use App\Services\OrderNotifier;
use App\Services\OrderWorkflow;
use App\Services\Payments\PaymentService;
use App\Services\Reports\DailyBusinessReport;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

class EmailNotificationsTest extends TestCase
{
    private function order(array $attrs = [], int $qty = 2, int $price = 10000, ?Product $product = null): Order
    {
        $product ??= Product::factory()->published()->withStock(50)->create(['price' => $price]);
        $order = Order::create($attrs + [
            'customer_name' => 'Asha Juma', 'customer_phone' => '0712345678', 'customer_email' => 'asha@example.test',
            'district' => 'Kinondoni', 'ward' => 'Wazo', 'region' => 'Dar es Salaam', 'street' => 'Wazo Road',
            'subtotal' => $qty * $price, 'total' => $qty * $price,
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => $qty, 'unit_price' => $price, 'line_total' => $qty * $price]);

        return $order;
    }

    private function payment(Order $order, string $status, array $attrs = []): Payment
    {
        static $n = 0;
        $n++;

        return Payment::forceCreate($attrs + [
            'order_id' => $order->id, 'reference' => 'LC'.str_pad((string) $n, 8, '0', STR_PAD_LEFT).random_int(100, 999),
            'status' => $status, 'amount' => $order->total, 'channel' => 'M-PESA',
            'verified_at' => in_array($status, ['paid', 'failed'], true) ? now() : null,
        ]);
    }

    /** A verified ClickPesa payment moving the order to Customer Care (the real trigger path). */
    private function verifiedPayment(?Order $order = null): Order
    {
        $order ??= $this->order();
        $this->payment($order, 'paid');
        $order->forceFill(['payment_status' => 'paid', 'paid_at' => now()])->save();
        app(OrderWorkflow::class)->transition($order, 'awaiting_customer_care_confirmation', null, 'Payment verified with ClickPesa');

        return $order->refresh();
    }

    private function rider(string $email): Rider
    {
        $user = $this->userWithRole(Access::RIDER, ['email' => $email, 'name' => 'Rider '.strtok($email, '@')]);

        return Rider::create(['user_id' => $user->id, 'phone' => '0712'.random_int(100000, 999999)]);
    }

    private function useFailingMailer(): void
    {
        Mail::extend('failing', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Connection to smtp.example:587 refused (password=S3cretSmtp)');
            }

            public function __toString(): string
            {
                return 'failing://';
            }
        });
        config(['mail.mailers.failing' => ['transport' => 'failing'], 'mail.default' => 'failing', 'mail.mailers.smtp.password' => 'S3cretSmtp']);
        Mail::purge('failing');
    }

    // ── Customer Care ──────────────────────────────────────────────

    public function test_verified_payment_notifies_every_active_customer_care_account_once(): void
    {
        Mail::fake();
        $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'care1@example.test']);
        $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'care2@example.test']);
        $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'off@example.test', 'is_active' => false]);
        $this->userWithRole(Access::PRODUCT_MANAGER, ['email' => 'pm@example.test']);

        $order = $this->verifiedPayment();

        foreach (['care1@example.test', 'care2@example.test'] as $to) {
            Mail::assertQueued(StaffOrderAlertMail::class, fn ($m) => $m->event === 'paid_order_needs_confirmation' && $m->hasTo($to));
        }
        Mail::assertNotQueued(StaffOrderAlertMail::class, fn ($m) => $m->hasTo('off@example.test') || $m->hasTo('pm@example.test'));

        // Duplicate trigger → still one email per person.
        app(OrderNotifier::class)->staff($order, 'paid_order_needs_confirmation');
        Mail::assertQueued(StaffOrderAlertMail::class, 2);

        $log = EmailLog::where('notification_type', 'care_payment')->where('recipient_email', 'care1@example.test')->firstOrFail();
        $this->assertSame($order->id, $log->order_id);
        $this->assertNotNull($log->payment_id);
        $this->assertSame('awaiting_customer_care_confirmation', $order->status);   // emails never change status
        $this->assertSame('paid', $order->payment_status);

        $subject = (new StaffOrderAlertMail($order, 'paid_order_needs_confirmation'))->envelope()->subject;
        $this->assertSame('New Payment Received – '.$order->order_number, $subject);
        (new StaffOrderAlertMail($order, 'paid_order_needs_confirmation'))->assertSeeInHtml('Asha Juma')
            ->assertSeeInHtml('M-PESA')->assertSeeInHtml('Verified by ClickPesa');
    }

    public function test_failed_payment_does_not_notify_customer_care(): void
    {
        Mail::fake();
        $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'care@example.test']);
        config(['services.clickpesa.client_id' => 'cid', 'services.clickpesa.api_key' => 'key', 'services.clickpesa.checksum_key' => null]);
        Http::fake([
            '*/generate-token' => Http::response(['success' => true, 'token' => 'Bearer T']),
            '*/payments/*' => fn ($request) => Http::response([['id' => 'X', 'status' => 'FAILED', 'orderReference' => basename(parse_url($request->url(), PHP_URL_PATH)), 'collectedAmount' => '0', 'collectedCurrency' => 'TZS']]),
        ]);
        $order = $this->order();
        $payment = $this->payment($order, 'pending');

        app(PaymentService::class)->verify($payment);

        Mail::assertNotQueued(StaffOrderAlertMail::class);
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'payment_failed' && $m->hasTo('asha@example.test'));
        $this->assertSame('Payment Requires Attention – '.$order->order_number, (new OrderStatusMail($order, 'payment_failed'))->envelope()->subject);
        $this->assertSame('pending_payment', $order->refresh()->status);
    }

    public function test_care_payment_alerts_can_be_switched_off(): void
    {
        Mail::fake();
        $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'care@example.test']);
        Setting::put(['notify_care_payments' => false]);

        $this->verifiedPayment();

        Mail::assertNotQueued(StaffOrderAlertMail::class);
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'payment_verified');   // customer still told
    }

    // ── Daily report ───────────────────────────────────────────────

    public function test_daily_report_counts_only_verified_payments_and_is_accurate(): void
    {
        $cat = Category::factory()->create(['name' => 'Cooking & Pantry']);
        $rice = Product::factory()->published()->withStock(100)->create(['name' => 'Pishori Rice 5kg', 'price' => 20000, 'category_id' => $cat->id]);
        $oil = Product::factory()->published()->withStock(100)->create(['name' => 'Sundrop Oil 3L', 'price' => 15000, 'category_id' => $cat->id]);

        $paid1 = $this->order(['delivery_fee' => 3000, 'total' => 63000], 3, 20000, $rice);
        $this->payment($paid1, 'paid', ['amount' => 63000]);
        $paid1->forceFill(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'confirmed', 'confirmed_at' => now()])->save();

        $paid2 = $this->order([], 1, 15000, $oil);
        $this->payment($paid2, 'paid', ['channel' => 'TIGO-PESA']);
        $paid2->forceFill(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'awaiting_customer_care_confirmation'])->save();

        $pending = $this->order([], 1, 50000);
        $this->payment($pending, 'pending');                                    // still at ClickPesa

        $failed = $this->order([], 1, 40000);
        $this->payment($failed, 'failed');                                      // rejected

        $r = app(DailyBusinessReport::class)->build(DailyBusinessReport::today());

        $this->assertSame(4, $r['summary']['orders_received']);
        $this->assertSame(63000 + 15000 + 50000 + 40000, $r['summary']['orders_value']);
        $this->assertSame(78000, $r['summary']['verified_revenue']);            // pending & failed excluded
        $this->assertSame(2, $r['summary']['payments_verified']);
        $this->assertSame(1, $r['summary']['payments_failed']);
        $this->assertSame(1, $r['summary']['payments_pending']);
        $this->assertSame(50000, $r['summary']['payments_pending_amount']);
        $this->assertSame(2, $r['summary']['outstanding_orders']);              // pending + failed orders still unpaid
        $this->assertSame(3000, $r['sales']['delivery_fees']);
        $this->assertNull($r['sales']['discounts']);                            // not tracked → not invented
        $this->assertSame(78000, $r['sales']['net_revenue']);

        $methods = collect($r['payment_methods'])->keyBy('method');
        $this->assertSame(63000 + 50000 + 40000, $methods['CLICKPESA · M-PESA']['submitted']);
        $this->assertSame(63000, $methods['CLICKPESA · M-PESA']['verified']);
        $this->assertSame(40000, $methods['CLICKPESA · M-PESA']['rejected']);
        $this->assertSame(50000, $methods['CLICKPESA · M-PESA']['pending']);
        $this->assertSame(15000, $methods['CLICKPESA · TIGO-PESA']['verified']);

        $this->assertSame(['Pishori Rice 5kg', 3, 60000], array_values($r['top_products'][0]));
        $this->assertSame('Cooking & Pantry', $r['top_categories'][0]['name']);
        $this->assertSame(100.0, (float) $r['top_categories'][0]['share']);
        $this->assertStringContainsString('Best-selling product: Pishori Rice 5kg', implode(' ', $r['insights']));
    }

    public function test_low_stock_section_uses_existing_inventory_thresholds(): void
    {
        $low = Product::factory()->published()->withStock(2)->create(['name' => 'Low Item']);
        $low->inventory->update(['low_stock_threshold' => 5]);
        $ok = Product::factory()->published()->withStock(50)->create(['name' => 'Plenty Item']);
        $ok->inventory->update(['low_stock_threshold' => 5]);

        $names = collect(app(DailyBusinessReport::class)->build(DailyBusinessReport::today())['low_stock'])->pluck('name');

        $this->assertTrue($names->contains('Low Item'));
        $this->assertFalse($names->contains('Plenty Item'));
    }

    public function test_report_uses_tanzania_business_day_boundaries(): void
    {
        config(['app.timezone' => 'UTC']);                                     // server stores UTC
        $order = $this->order();
        // 22:30 UTC on 3 Dec = 01:30 EAT on 4 Dec.
        $this->payment($order, 'paid', ['verified_at' => CarbonImmutable::parse('2026-12-03 22:30:00', 'UTC')]);

        $report = app(DailyBusinessReport::class);
        $this->assertSame(0, $report->build('2026-12-03')['summary']['payments_verified']);
        $this->assertSame(1, $report->build('2026-12-04')['summary']['payments_verified']);
    }

    public function test_daily_report_is_sent_once_per_recipient_and_can_be_forced(): void
    {
        Mail::fake();
        Setting::put(['management_report_emails' => 'owner@example.test, manager@example.test']);
        $this->verifiedPayment();
        $today = DailyBusinessReport::today();

        $this->artisan('reports:daily')->assertSuccessful();
        $this->artisan('reports:daily')->assertSuccessful();                    // duplicate run
        Mail::assertQueued(DailyBusinessReportMail::class, 2);
        Mail::assertQueued(DailyBusinessReportMail::class, fn ($m) => $m->hasTo('owner@example.test') && $m->reportDate === $today);
        $this->assertSame(1, DailyReport::count());

        $this->artisan('reports:daily', ['--force' => true])->assertSuccessful(); // manual resend
        Mail::assertQueued(DailyBusinessReportMail::class, 4);

        $mail = new DailyBusinessReportMail($today);
        $this->assertStringStartsWith('Lin Care Supermarket – Daily Business Report – ', $mail->envelope()->subject);
        $mail->assertSeeInHtml('Business performance')->assertSeeInHtml('Payment summary')->assertSeeInHtml('Top-selling products')
            ->assertSeeInHtml('Inventory alerts')->assertSeeInHtml('Not tracked');
    }

    public function test_manual_report_to_override_address_and_missing_recipients(): void
    {
        Mail::fake();
        config(['notifications.management_emails' => null]);

        $this->artisan('reports:daily')->assertFailed();                        // nobody configured → visible failure
        $this->assertSame(1, DailyReport::count());                             // but the report is still saved

        $this->artisan('reports:daily', ['date' => '2026-12-01', '--to' => ['qa@example.test']])->assertSuccessful();
        Mail::assertQueued(DailyBusinessReportMail::class, fn ($m) => $m->hasTo('qa@example.test') && $m->reportDate === '2026-12-01');
        $this->artisan('reports:daily', ['date' => '2026-13-45'])->assertFailed();
    }

    // ── Delivery ───────────────────────────────────────────────────

    public function test_rider_assignment_reassignment_and_completion_emails(): void
    {
        Mail::fake();
        $first = $this->rider('rider1@example.test');
        $second = $this->rider('rider2@example.test');
        $other = $this->rider('rider3@example.test');
        $order = $this->verifiedPayment();
        $workflow = app(OrderWorkflow::class);
        $workflow->transition($order, 'confirmed');
        $this->confirmLocation($order);

        $workflow->assignRider($order->refresh(), $first);
        Mail::assertQueued(DeliveryAssignmentMail::class, fn ($m) => $m->hasTo('rider1@example.test') && $m->kind === 'assigned');
        Mail::assertNotQueued(DeliveryAssignmentMail::class, fn ($m) => $m->hasTo('rider3@example.test') || $m->hasTo('rider2@example.test'));

        // Same rider again → no duplicate.
        $workflow->assignRider($order->refresh(), $first);
        Mail::assertQueued(DeliveryAssignmentMail::class, 1);

        $this->travel(1)->minutes();
        $workflow->assignRider($order->refresh(), $second);
        Mail::assertQueued(DeliveryAssignmentMail::class, fn ($m) => $m->hasTo('rider2@example.test') && $m->kind === 'assigned');
        Mail::assertQueued(DeliveryAssignmentMail::class, fn ($m) => $m->hasTo('rider1@example.test') && $m->kind === 'removed');
        Mail::assertQueued(DeliveryAssignmentMail::class, 3);

        $new = new DeliveryAssignmentMail($order->refresh(), $second);
        $this->assertSame('NEW DELIVERY ASSIGNED – LINCARE SUPERMARKET', $new->envelope()->subject);
        $new->assertSeeInHtml('Asha Juma')->assertSeeInHtml('Kinondoni')->assertSeeInHtml('0712345678')->assertDontSeeInHtml('M-PESA');
        $removed = new DeliveryAssignmentMail($order, $first, 'removed');
        $this->assertSame('Delivery Assignment Updated – '.$order->order_number, $removed->envelope()->subject);
        $removed->assertDontSeeInHtml('0712345678')->assertDontSeeInHtml('Asha Juma')->assertDontSeeInHtml('Kinondoni');

        // Previous rider can no longer open the order.
        $this->actingAs($first->user)->get(route('rider.show', $order))->assertNotFound();

        // Completion → customer delivery email, once.
        $workflow->transition($order->refresh(), 'processing');
        $workflow->transition($order->refresh(), 'ready_for_dispatch');
        $workflow->transition($order->refresh(), 'out_for_delivery');
        $workflow->transition($order->refresh(), 'delivered');
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'out_for_delivery');
        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'delivered' && $m->hasTo('asha@example.test'));
        $this->assertSame('Your Order Has Been Delivered – '.$order->order_number, (new OrderStatusMail($order, 'delivered'))->envelope()->subject);
        $this->assertSame('Your Order Is On Its Way – '.$order->order_number, (new OrderStatusMail($order, 'out_for_delivery'))->envelope()->subject);
    }

    // ── Customers ──────────────────────────────────────────────────

    public function test_customer_subjects_and_payment_verified_email(): void
    {
        Mail::fake();
        $order = $this->verifiedPayment();

        Mail::assertQueued(OrderStatusMail::class, fn ($m) => $m->event === 'payment_verified' && $m->hasTo('asha@example.test'));
        $this->assertSame('Payment Verified – '.$order->order_number, (new OrderStatusMail($order, 'payment_verified'))->envelope()->subject);
        $this->assertSame('Your Lin Care Order Has Been Received – '.$order->order_number, (new OrderStatusMail($order, 'payment_pending'))->envelope()->subject);
        $this->assertSame(1, EmailLog::where('notification_type', 'customer_payment')->count());
    }

    // ── Reliability & security ─────────────────────────────────────

    public function test_failed_email_is_logged_without_secrets_and_does_not_roll_back_the_order(): void
    {
        $this->useFailingMailer();
        $order = $this->verifiedPayment();                                      // sync queue → send fails

        $this->assertSame('awaiting_customer_care_confirmation', $order->status);
        $this->assertSame('paid', $order->payment_status);

        $log = EmailLog::where('notification_type', 'customer_payment')->firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertGreaterThanOrEqual(1, $log->attempts);
        $this->assertStringContainsString('refused', $log->error_message);
        $this->assertStringNotContainsString('S3cretSmtp', $log->error_message);

        // Retry once the mail server works again → new log row, sent.
        config(['mail.default' => 'array']);
        $retry = app(EmailDispatcher::class)->retry($log);
        $this->assertNotNull($retry);
        $this->assertSame($log->id, $retry->retry_of_id);
        $this->assertSame('sent', $retry->status);
        $this->assertNotNull($retry->sent_at);
        $this->assertStringStartsWith('Payment Verified – ', $retry->subject);
        $this->assertFalse($log->refresh()->canRetry());                        // no double retry
    }

    public function test_invalid_or_injected_recipients_are_rejected(): void
    {
        Mail::fake();
        $d = app(EmailDispatcher::class);

        $this->assertNull($d->queue(new NotificationTestMail, "bad\r\nBcc: evil@example.test", 'test'));
        $this->assertNull($d->queue(new NotificationTestMail, 'not-an-email', 'test'));
        $this->assertSame(['a@example.test', 'b@example.test'], EmailDispatcher::parseList("A@example.test; b@example.test, junk, a@example.test"));
        Mail::assertNothingQueued();
    }

    public function test_only_administrators_can_open_email_settings_and_logs_and_no_credentials_are_shown(): void
    {
        config(['mail.mailers.smtp.password' => 'TopSecretSmtpPass', 'mail.mailers.smtp.username' => 'smtp-user-xyz']);

        $this->actingAs($this->userWithRole(Access::CUSTOMER_CARE));
        $this->get(EmailNotifications::getUrl())->assertForbidden();
        $this->get(EmailLogResource::getUrl('index'))->assertForbidden();
        $this->get(route('reports.daily.preview', '2026-12-01'))->assertForbidden();

        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN));
        $this->get(EmailNotifications::getUrl())->assertOk()->assertSee('Email activity')
            ->assertDontSee('TopSecretSmtpPass')->assertDontSee('smtp-user-xyz');
        $this->get(EmailLogResource::getUrl('index'))->assertOk();
    }

    public function test_admin_can_save_settings_send_test_email_and_preview_report(): void
    {
        Mail::fake();
        $admin = $this->userWithRole(Access::SUPER_ADMIN, ['email' => 'admin@example.test']);
        $this->actingAs($admin);

        \Livewire\Livewire::test(EmailNotifications::class)
            ->set('data.management_report_emails', 'Owner@Example.test, bad-address')
            ->call('save')->assertHasErrors();

        \Livewire\Livewire::test(EmailNotifications::class)
            ->set('data.management_report_emails', 'Owner@Example.test')
            ->set('data.notify_rider_assigned', false)
            ->call('save')->assertHasNoErrors();
        $this->assertSame('owner@example.test', Setting::get('management_report_emails'));
        $this->assertFalse(EmailDispatcher::enabled('notify_rider_assigned'));
        $this->assertTrue(EmailDispatcher::enabled('notify_daily_report'));

        \Livewire\Livewire::test(EmailNotifications::class)->callAction('testEmail', ['email' => 'qa@example.test']);
        Mail::assertQueued(NotificationTestMail::class, fn ($m) => $m->hasTo('qa@example.test'));

        $this->artisan('reports:daily')->assertSuccessful();
        $this->get(route('reports.daily.preview', DailyBusinessReport::today()))->assertOk()->assertSee('Daily Business Report');
    }

    public function test_mr_test_simulator_refuses_outside_local_development(): void
    {
        $this->assertFalse(app()->environment('local'));                       // tests run as "testing"
        $this->artisan('lincare:test-notifications', ['email' => 'qa@example.test'])->assertFailed();
        $this->assertSame(0, Order::count());
        $this->assertSame(0, EmailLog::count());
    }

    public function test_admin_can_preview_logged_emails_in_the_browser(): void
    {
        Mail::fake();
        $this->userWithRole(Access::CUSTOMER_CARE, ['email' => 'care@example.test']);
        $order = $this->verifiedPayment();
        $care = EmailLog::where('notification_type', 'care_payment')->firstOrFail();
        $customer = EmailLog::where('notification_type', 'customer_payment')->firstOrFail();

        $this->actingAs($this->userWithRole(Access::CUSTOMER_CARE));
        $this->get(route('emails.preview', $care))->assertForbidden();

        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN));
        $this->get(route('emails.preview', $care))->assertOk()
            ->assertSee('Preview only — not sent.')->assertSee('New Payment Received – '.$order->order_number)->assertSee('Asha Juma');
        $this->get(route('emails.preview', $customer))->assertOk()->assertSee('Payment received — thank you!');
        Mail::assertNothingSent();

        $order->delete();                                                        // e.g. demo data cleaned up
        $this->get(route('emails.preview', $customer))->assertNotFound()->assertSee("can't be previewed", false);
    }
}
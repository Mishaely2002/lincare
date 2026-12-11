<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\EmailLog;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Rider;
use App\Models\User;
use App\Services\OrderNotifier;
use App\Services\OrderWorkflow;
use App\Services\Payments\PaymentService;
use App\Services\Reports\DailyBusinessReport;
use App\Services\Reports\DailyReportSender;
use App\Support\Access;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Mr Test" — LOCAL DEVELOPMENT ONLY.
 *
 * Runs one demo order through the real workflow so every notification email
 * fires exactly as it would in production. ClickPesa's API answers are faked
 * INSIDE THIS COMMAND ONLY (Http::fake), and the payment still goes through
 * PaymentService::verify() — the same code path as a real payment. The web
 * shop is unaffected: nothing can mark an order paid from the browser.
 *
 * All emails are redirected to the address you give (Mail::alwaysTo), so no
 * real customer, staff member or rider is contacted. Demo data is labelled
 * "[DEMO]" and removed with --cleanup.
 */
class TestNotifications extends Command
{
    protected $signature = 'lincare:test-notifications
        {email? : Address that receives ALL demo emails (e.g. your Mailtrap account email)}
        {--log : Do not send; write the emails to storage/logs/laravel.log instead}
        {--cleanup : Remove all Mr Test demo orders, product and accounts}';

    protected $description = 'LOCAL ONLY: simulate a "Mr Test" order (place → ClickPesa paid → delivery) to see every notification email';

    private const TAG = '[DEMO] Mr Test notification test';

    private const SKU = 'DEMO-MRTEST';

    private const DOMAIN = '@demo.lincare.test';

    public function handle(OrderWorkflow $workflow, OrderNotifier $notifier): int
    {
        if (! app()->environment('local')) {
            $this->error('Refused: this simulator only runs when APP_ENV=local. It is never available in production.');

            return self::FAILURE;
        }

        // Demo product is a draft; keep it out of Meilisearch entirely.
        Product::disableSearchSyncing();

        if ($this->option('cleanup')) {
            return $this->cleanup();
        }

        $email = $this->argument('email');
        if (! $this->option('log') && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give the address that should receive the demo emails, e.g.  php artisan lincare:test-notifications you@example.com');
            $this->line('Or add --log to write the emails to storage/logs/laravel.log without sending.');

            return self::FAILURE;
        }
        $inbox = $email ?: 'mr.test'.self::DOMAIN;

        // Send in this process (no worker needed) and redirect every recipient to the tester.
        config(['queue.default' => 'sync']);
        if ($this->option('log')) {
            config(['mail.default' => 'log']);
        }
        Mail::purge();
        Mail::alwaysTo($inbox);

        $startId = (int) EmailLog::max('id');
        $this->info('Mr Test notification simulator');
        $this->line('All emails go to: '.($this->option('log') ? 'storage/logs/laravel.log (not sent)' : $inbox));
        $this->line('Mailer: '.config('mail.default').' · ClickPesa: simulated inside this command only');
        $this->newLine();

        try {
            [$product, $care, $riderA, $riderB] = $this->demoData();

            // 1. Order placed (same steps as checkout).
            $order = $this->placeOrder($product, $inbox, $workflow, $notifier);
            $this->step("1. Order #{$order->order_number} placed by Mr Test (TSh 70,000, free delivery) → customer email");

            // 2. A failed ClickPesa attempt, then a successful one — via the real verification code.
            $this->fakeClickPesa();
            $failed = $order->payments()->create(['reference' => Payment::newReference($order), 'amount' => $order->total, 'currency' => 'TZS', 'status' => 'pending']);
            app(PaymentService::class)->verify($failed);
            $this->step('2. ClickPesa reports the first attempt FAILED → "Payment Requires Attention" to customer');

            $paid = $order->payments()->create(['reference' => Payment::newReference($order), 'amount' => $order->total, 'currency' => 'TZS', 'status' => 'pending']);
            app(PaymentService::class)->verify($paid);
            $this->step('3. ClickPesa confirms payment → "New Payment Received" to Customer Care + "Payment Verified" to customer');

            // 3. Customer Care and fulfilment.
            $workflow->transition($order->refresh(), 'confirmed', $care, 'Confirmed by demo Customer Care');
            $workflow->transition($order->refresh(), 'processing', $care);
            $this->step('4. Customer Care confirms, order prepared → customer updates');

            $workflow->assignRider($order->refresh(), $riderA, $care);
            $this->step('5. Rider A assigned → "New Delivery Assignment" to Rider A');
            $this->travel();
            $workflow->assignRider($order->refresh(), $riderB, $care);
            $this->step('6. Reassigned to Rider B → assignment to Rider B + "Delivery Assignment Updated" to Rider A');

            $workflow->transition($order->refresh(), 'ready_for_dispatch', $care);
            $workflow->transition($order->refresh(), 'out_for_delivery', $care);
            $this->step('7. Out for delivery → "Your Order Is On Its Way" (with delivery code) to customer');
            $workflow->transition($order->refresh(), 'delivered', $riderB->user, 'Delivered (demo)');
            $this->step('8. Delivered → "Your Order Has Been Delivered" to customer');

            // 4. Management report for today (forced, only to the tester).
            app(DailyReportSender::class)->send(DailyBusinessReport::today(), force: true, to: [$inbox]);
            $this->step('9. Daily business report generated and sent');
        } catch (Throwable $e) {
            $this->error('Simulation stopped: '.$e->getMessage());
            $this->line('Partial demo data can be removed with: php artisan lincare:test-notifications --cleanup');

            return self::FAILURE;
        } finally {
            Http::fake();                                     // keep fakes contained (no-op after the command)
        }

        $this->newLine();
        $logs = EmailLog::where('id', '>', $startId)->orderBy('id')->get();
        $this->table(['#', 'Type', 'Would go to (real recipient)', 'Status', 'Subject'], $logs->map(fn (EmailLog $l) => [
            $l->id, $l->typeLabel(), $l->recipient_email, $l->status, Str::limit((string) $l->subject, 55),
        ])->all());

        $failedCount = $logs->where('status', 'failed')->count();
        if ($failedCount) {
            $this->warn("{$failedCount} email(s) failed. See Admin → Email log for the error.");
            $this->line('With the Mailtrap demo domain, only the Mailtrap account owner\'s address can receive mail — use that address, or --log.');
        } else {
            $this->info($logs->count().' email(s) '.($this->option('log') ? 'written to storage/logs/laravel.log' : "accepted by the mail server for {$inbox}").'.');
        }
        $this->line('Also visible in Admin → Email log and Admin → Daily reports.');
        $this->line('Remove the demo order, product and accounts:  php artisan lincare:test-notifications --cleanup');

        return self::SUCCESS;
    }

    private function step(string $text): void
    {
        $this->line('  <fg=green>✓</> '.$text);
    }

    /** Assignment timestamps must differ so the reassignment counts as a new event. */
    private function travel(): void
    {
        sleep(1);
    }

    /** Fake ClickPesa: first verification FAILED, every later one SUCCESS with the exact amount. */
    private function fakeClickPesa(): void
    {
        if (! config('services.clickpesa.client_id') || ! config('services.clickpesa.api_key')) {
            config(['services.clickpesa.client_id' => 'demo-client', 'services.clickpesa.api_key' => 'demo-key']);
        }
        config(['services.clickpesa.checksum_key' => null]);

        $calls = 0;
        Http::fake([
            '*/generate-token' => Http::response(['success' => true, 'token' => 'Bearer DEMO']),
            '*/payments/*' => function (HttpRequest $request) use (&$calls) {
                $ref = basename(parse_url($request->url(), PHP_URL_PATH));
                $payment = Payment::where('reference', $ref)->first();
                $calls++;

                return Http::response([[
                    'id' => 'DEMO-'.$ref,
                    'status' => $calls === 1 ? 'FAILED' : 'SUCCESS',
                    'channel' => 'M-PESA',
                    'orderReference' => $ref,
                    'collectedAmount' => (string) ($payment?->amount ?? 0),
                    'collectedCurrency' => 'TZS',
                ]]);
            },
            '*' => Http::response(['message' => 'Blocked by demo simulator'], 500),   // never reach a real API
        ]);
    }

    /** @return array{0: Product, 1: User, 2: Rider, 3: Rider} */
    private function demoData(): array
    {
        $category = Category::query()->orderBy('id')->firstOrFail();
        $product = Product::withTrashed()->firstOrCreate(['sku' => self::SKU], [
            'name' => 'Mr Test Demo Basket', 'slug' => 'mr-test-demo-basket', 'category_id' => $category->id,
            'unit_id' => \App\Models\Unit::query()->orderBy('id')->value('id'),
            'price' => 35000, 'status' => 'draft',                // never shown in the shop
        ]);
        if ($product->trashed()) {
            $product->restore();
        }
        Inventory::updateOrCreate(['product_id' => $product->id], ['quantity_on_hand' => 1000, 'low_stock_threshold' => 0]);

        $care = $this->demoUser('care'.self::DOMAIN, 'Demo Customer Care', Access::CUSTOMER_CARE);
        $riderA = Rider::firstOrCreate(['user_id' => $this->demoUser('rider.a'.self::DOMAIN, 'Demo Rider A', Access::RIDER)->id], ['phone' => '0700000001']);
        $riderB = Rider::firstOrCreate(['user_id' => $this->demoUser('rider.b'.self::DOMAIN, 'Demo Rider B', Access::RIDER)->id], ['phone' => '0700000002']);

        return [$product->refresh(), $care, $riderA->load('user'), $riderB->load('user')];
    }

    private function demoUser(string $email, string $name, string $role): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make(Str::random(40))]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        $user->syncRoles([$role]);

        return $user;
    }

    private function placeOrder(Product $product, string $inbox, OrderWorkflow $workflow, OrderNotifier $notifier): Order
    {
        $order = DB::transaction(function () use ($product, $inbox, $workflow) {
            $order = Order::create([
                'status' => 'pending_payment',
                'customer_name' => 'Mr Test', 'customer_phone' => '0700000000', 'customer_email' => $inbox,
                'region' => 'Dar es Salaam', 'district' => 'Kinondoni', 'ward' => 'Wazo',
                'street' => 'Demo Street', 'house_number' => 'Plot 1', 'landmark' => 'Demo landmark',
                'delivery_instructions' => 'Demo order — not a real delivery.',
                'subtotal' => 70000, 'delivery_fee' => 0, 'total' => 70000,
                'notes' => self::TAG, 'payment_method' => 'clickpesa', 'payment_status' => 'pending',
                'payment_expires_at' => now()->addHour(),
            ]);
            OrderItem::create([
                'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name, 'sku' => $product->sku,
                'quantity' => 2, 'unit_price' => 35000, 'line_total' => 70000,
            ]);
            $workflow->reserveStock($order);
            $workflow->history($order, null, 'pending_payment', 'Demo order placed (Mr Test)');

            return $order;
        });
        $notifier->customer($order, 'payment_pending');

        return $order;
    }

    private function cleanup(): int
    {
        $orders = Order::where('notes', self::TAG)->pluck('id');
        $users = User::where('email', 'like', '%'.self::DOMAIN)->get();

        DB::transaction(function () use ($orders, $users) {
            Order::whereIn('id', $orders)->delete();               // cascades items, payments, history, refunds
            Product::withTrashed()->where('sku', self::SKU)->get()->each->forceDelete(); // cascades inventory + movements
            foreach ($users as $user) {
                $user->syncRoles([]);
                $user->delete();                                   // cascades the rider profiles
            }
        });

        $this->info("Removed {$orders->count()} demo order(s), the demo product and {$users->count()} demo account(s).");
        $this->line('Email log entries are kept for reference (their order link is cleared). Re-generate today\'s report in Admin → Daily reports if needed.');

        return self::SUCCESS;
    }
}

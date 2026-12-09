<?php

namespace App\Services\Reports;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Builds the management report for ONE business day in Africa/Dar_es_Salaam.
 *
 * Definitions (aligned with the payment-first ClickPesa workflow):
 * - Orders received        orders created that day (any status)
 * - Payment attempts       ClickPesa payment attempts started that day
 * - Verified payments      attempts ClickPesa confirmed as paid that day (amount checked)
 * - Verified revenue       sum of verified payments — never order totals, never pending attempts
 * - Net revenue            verified revenue − refunds completed that day
 * - Outstanding            value of that day's orders still waiting for payment
 * Discounts are not tracked by this system (prices are final at checkout), so
 * they are reported as "not tracked" rather than invented.
 * All numbers are aggregated in MySQL; nothing loads full history into memory.
 */
class DailyBusinessReport
{
    public static function timezone(): string
    {
        return config('notifications.report_timezone', 'Africa/Dar_es_Salaam');
    }

    /** Today's business date in Tanzania. */
    public static function today(): string
    {
        return CarbonImmutable::now(self::timezone())->toDateString();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} day bounds in the app timezone (how timestamps are stored) */
    public static function bounds(string $date): array
    {
        $day = CarbonImmutable::parse($date, self::timezone());
        $appTz = config('app.timezone');

        return [$day->startOfDay()->setTimezone($appTz), $day->endOfDay()->setTimezone($appTz)];
    }

    public function build(string $date): array
    {
        [$from, $to] = self::bounds($date);
        $between = fn ($query, string $column) => $query->whereBetween($column, [$from, $to]);

        // ── A. Business summary ────────────────────────────────────
        $received = $between(Order::query(), 'created_at');
        $ordersReceived = (clone $received)->count();
        $ordersValue = (int) (clone $received)->sum('total');
        $customers = (int) (clone $received)->selectRaw('COUNT(DISTINCT COALESCE(CAST(user_id AS CHAR), customer_email, customer_phone)) AS c')->value('c');

        $confirmed = $between(Order::query(), 'confirmed_at')->count();
        $cancelled = $between(Order::query(), 'cancelled_at')->count();
        $delivered = $between(Order::query(), 'delivered_at')->count();
        $completed = $between(Order::query(), 'completed_at')->count();
        $openNow = Order::whereNotIn('status', ['delivered', 'completed', 'cancelled'])->count();
        $needsConfirmation = Order::where('status', 'awaiting_customer_care_confirmation')->count();
        $flagged = Order::whereNotNull('flagged_at')->whereNotIn('status', ['completed', 'cancelled'])->count();

        // ── Payments (ClickPesa attempts) ──────────────────────────
        $attempts = $between(Payment::query(), 'created_at');
        $paymentsSubmitted = (clone $attempts)->count();
        $paymentsSubmittedAmount = (int) (clone $attempts)->sum('amount');

        $verifiedQ = $between(Payment::query()->whereIn('status', ['paid', 'refunded']), 'verified_at');
        $verifiedCount = (clone $verifiedQ)->count();
        $verifiedRevenue = (int) (clone $verifiedQ)->sum('amount');

        $failedQ = $between(Payment::query()->where('status', 'failed'), 'verified_at');
        $failedCount = (clone $failedQ)->count();
        $failedAmount = (int) (clone $failedQ)->sum('amount');

        $pendingQ = (clone $attempts)->whereIn('status', ['pending', 'processing']);
        $pendingCount = (clone $pendingQ)->count();
        $pendingAmount = (int) (clone $pendingQ)->sum('amount');

        $outstandingQ = (clone $received)->where('status', 'pending_payment')->where('payment_status', '!=', 'paid');
        $outstandingCount = (clone $outstandingQ)->count();
        $outstandingAmount = (int) (clone $outstandingQ)->sum('total');

        // ── B. Sales ───────────────────────────────────────────────
        $paidOrders = $between(Order::query()->whereIn('payment_status', ['paid', 'refunded']), 'paid_at');
        $deliveryFees = (int) (clone $paidOrders)->sum('delivery_fee');
        $verifiedProductSales = (int) (clone $paidOrders)->sum('subtotal');
        $refundsQ = $between(DB::table('refunds')->where('status', 'completed'), 'completed_at');
        $refunds = (int) (clone $refundsQ)->sum('amount');
        $refundCount = (clone $refundsQ)->count();

        // ── C. Payment methods (ClickPesa channel, e.g. M-PESA) ────
        $methods = DB::table('payments')
            ->whereBetween('created_at', [$from, $to])
            ->orWhere(fn ($q) => $q->whereBetween('verified_at', [$from, $to]))
            ->selectRaw("CONCAT(UPPER(provider), IF(channel IS NULL OR channel = '', '', CONCAT(' · ', channel))) AS method")
            ->selectRaw('COUNT(*) AS transactions')
            ->selectRaw('SUM(amount) AS submitted')
            ->selectRaw("SUM(CASE WHEN status IN ('paid','refunded') THEN amount ELSE 0 END) AS verified")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN amount ELSE 0 END) AS rejected")
            ->selectRaw("SUM(CASE WHEN status IN ('pending','processing') THEN amount ELSE 0 END) AS pending")
            ->groupBy('method')->orderByDesc('transactions')->get()
            ->map(fn ($r) => [
                'method' => $r->method, 'transactions' => (int) $r->transactions, 'submitted' => (int) $r->submitted,
                'verified' => (int) $r->verified, 'rejected' => (int) $r->rejected, 'pending' => (int) $r->pending,
            ])->all();

        // ── D. Order statuses of the day's orders (existing statuses only) ──
        $statusCounts = (clone $received)->groupBy('status')->selectRaw('status, COUNT(*) AS c')->pluck('c', 'status');
        $statuses = collect(Order::STATUSES)->map(fn ($label, $key) => ['status' => $key, 'label' => $label, 'count' => (int) ($statusCounts[$key] ?? 0)])->values()->all();

        // ── E. Delivery ────────────────────────────────────────────
        $assigned = $between(Order::query()->whereNotNull('rider_id'), 'assigned_at')->count();
        $pendingDeliveries = Order::whereNotNull('rider_id')->whereIn('status', ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'])->count();
        $awaitingRider = Order::whereNull('rider_id')->whereIn('status', ['confirmed', 'processing', 'ready_for_dispatch'])->count();
        // A failed attempt = the order came back from "out for delivery" to the store.
        $failedAttempts = DB::table('order_status_histories')->where('from_status', 'out_for_delivery')->where('to_status', 'ready_for_dispatch')
            ->whereBetween('created_at', [$from, $to])->count();

        $riders = DB::table('riders')->join('users', 'users.id', '=', 'riders.user_id')
            ->leftJoin('orders', 'orders.rider_id', '=', 'riders.id')
            ->groupBy('riders.id', 'users.name')
            ->selectRaw('users.name AS rider')
            ->selectRaw('SUM(CASE WHEN orders.assigned_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS assigned', [$from, $to])
            ->selectRaw('SUM(CASE WHEN orders.delivered_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS delivered', [$from, $to])
            ->selectRaw("SUM(CASE WHEN orders.status IN ('confirmed','processing','ready_for_dispatch','out_for_delivery') THEN 1 ELSE 0 END) AS open_now")
            ->get()
            ->filter(fn ($r) => $r->assigned + $r->delivered + $r->open_now > 0)
            ->map(fn ($r) => ['rider' => $r->rider, 'assigned' => (int) $r->assigned, 'delivered' => (int) $r->delivered, 'open' => (int) $r->open_now])
            ->values()->all();

        // ── F. Top products (verified sales that day) ──────────────
        $soldItems = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.payment_status', ['paid', 'refunded'])->whereBetween('orders.paid_at', [$from, $to]);

        $topProducts = (clone $soldItems)
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->selectRaw('order_items.product_name AS name, SUM(order_items.quantity) AS qty, SUM(order_items.line_total) AS value')
            ->orderByDesc('qty')->orderByDesc('value')->limit(10)->get()
            ->map(fn ($r) => ['name' => $r->name ?: 'Unnamed product', 'qty' => (int) $r->qty, 'value' => (int) $r->value])->all();

        // ── G. Top categories (sub-categories roll up to their parent) ──
        $catRows = (clone $soldItems)
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories as c', 'c.id', '=', 'products.category_id')
            ->leftJoin('categories as p', 'p.id', '=', 'c.parent_id')
            ->groupBy(DB::raw('COALESCE(p.id, c.id)'), DB::raw('COALESCE(p.name, c.name)'))
            ->selectRaw('COALESCE(p.name, c.name) AS name, SUM(order_items.quantity) AS qty, SUM(order_items.line_total) AS value')
            ->orderByDesc('value')->limit(8)->get();
        $catTotal = max(1, (int) $catRows->sum('value'));
        $topCategories = $catRows->map(fn ($r) => [
            'name' => $r->name, 'qty' => (int) $r->qty, 'value' => (int) $r->value,
            'share' => round((int) $r->value / $catTotal * 100, 1),
        ])->all();

        // ── H. Low stock (same rule as the admin inventory alerts) ──
        $lowStock = Inventory::query()
            ->whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold')
            ->whereHas('product', fn ($q) => $q->where('status', 'published'))
            ->with('product:id,name')
            ->orderByRaw('quantity_on_hand - quantity_reserved')->limit(25)->get()
            ->map(fn (Inventory $i) => [
                'name' => $i->product?->name, 'available' => (int) $i->available(), 'threshold' => (int) $i->low_stock_threshold,
                'state' => $i->available() <= 0 ? 'Out of stock' : 'Low stock',
            ])->all();

        // ── I. Insights (plain rules over the figures above) ───────
        $insights = array_values(array_filter([
            $topProducts ? "Best-selling product: {$topProducts[0]['name']} ({$topProducts[0]['qty']} sold)." : 'No verified product sales were recorded today.',
            $topCategories ? "Best-performing category: {$topCategories[0]['name']} ({$topCategories[0]['share']}% of verified product sales)." : null,
            $methods ? "Most used payment method: {$methods[0]['method']} ({$methods[0]['transactions']} attempts)." : null,
            'Verified revenue: TZS '.number_format($verifiedRevenue).($refunds ? ' (net TZS '.number_format($verifiedRevenue - $refunds).' after refunds).' : '.'),
            ($needsConfirmation + $flagged + $awaitingRider) > 0
                ? ($needsConfirmation + $flagged + $awaitingRider).' order(s) need attention: '.$needsConfirmation.' awaiting confirmation, '.$flagged.' flagged, '.$awaitingRider.' without a rider.'
                : 'No orders are waiting for staff action.',
            $lowStock ? count($lowStock).' product(s) at or below their low-stock level, e.g. '.collect($lowStock)->take(3)->pluck('name')->implode(', ').'.' : 'No low-stock alerts.',
        ]));

        return [
            'date' => $date,
            'timezone' => self::timezone(),
            'generated_at' => CarbonImmutable::now(self::timezone())->toIso8601String(),
            'summary' => [
                'orders_received' => $ordersReceived,
                'orders_value' => $ordersValue,
                'orders_confirmed' => $confirmed,
                'orders_cancelled' => $cancelled,
                'orders_delivered' => $delivered,
                'orders_completed' => $completed,
                'orders_open_now' => $openNow,
                'customers' => $customers,
                'verified_revenue' => $verifiedRevenue,
                'payments_submitted' => $paymentsSubmitted,
                'payments_submitted_amount' => $paymentsSubmittedAmount,
                'payments_verified' => $verifiedCount,
                'payments_failed' => $failedCount,
                'payments_failed_amount' => $failedAmount,
                'payments_pending' => $pendingCount,
                'payments_pending_amount' => $pendingAmount,
                'outstanding_orders' => $outstandingCount,
                'outstanding_amount' => $outstandingAmount,
                'needs_confirmation' => $needsConfirmation,
                'flagged' => $flagged,
            ],
            'sales' => [
                'gross_order_value' => $ordersValue,
                'verified_sales' => $verifiedRevenue,
                'verified_product_sales' => $verifiedProductSales,
                'discounts' => null,                                   // not tracked by the system
                'delivery_fees' => $deliveryFees,
                'refunds' => $refunds,
                'refund_count' => $refundCount,
                'net_revenue' => $verifiedRevenue - $refunds,
            ],
            'payment_methods' => $methods,
            'order_statuses' => $statuses,
            'delivery' => [
                'assigned' => $assigned,
                'delivered' => $delivered,
                'pending' => $pendingDeliveries,
                'failed_attempts' => $failedAttempts,
                'awaiting_rider' => $awaitingRider,
                'riders' => $riders,
            ],
            'top_products' => $topProducts,
            'top_categories' => $topCategories,
            'low_stock' => $lowStock,
            'insights' => $insights,
        ];
    }
}

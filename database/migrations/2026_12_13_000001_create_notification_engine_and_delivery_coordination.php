<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Centralised notification engine + delivery location coordination.
 *
 * Reuses existing structures wherever possible:
 * - notifications (Laravel standard) = the internal dashboard channel
 *   (recipient, content, read/unread; also drives the Filament bell)
 * - email_logs = the email channel (recipient, delivery status, retries)
 * - notification_events = one row per business event; its unique event_key
 *   makes every event idempotent (queue retries never repeat an event)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('notification_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 191)->unique();          // idempotency key
            $table->string('type', 60);                          // e.g. order.placed
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('data')->nullable();                    // ids and short texts only — no secrets
            $table->timestamp('delivered_at')->nullable();       // listener finished fan-out
            $table->timestamp('created_at')->useCurrent();
            $table->index(['type', 'created_at']);
            $table->index('order_id');
        });

        Schema::table('email_logs', function (Blueprint $table) {
            $table->foreignId('notification_event_id')->nullable()->after('payment_id')->constrained()->nullOnDelete();
        });

        // One location confirmation record per order (Customer Care, by telephone).
        Schema::create('delivery_location_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('location_confirmation_status', 30)->default('awaiting');
            $table->string('confirmed_address')->nullable();
            // Delivery areas are stored one row per district + ward, so this one id
            // identifies both the confirmed district and ward (names copied below).
            $table->foreignId('delivery_area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('district', 100)->nullable();
            $table->string('ward', 100)->nullable();
            $table->string('landmark')->nullable();
            $table->text('additional_directions')->nullable();
            $table->string('alternative_contact_number', 20)->nullable();
            $table->text('contact_notes')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index('location_confirmation_status', 'dlc_status_index');
        });

        // Every call / email / rider report about a delivery.
        Schema::create('delivery_communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rider_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('communication_type', 30);            // call | email | rider_report | note
            $table->string('communication_status', 40);          // reached | unreachable | location_confirmed …
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'id']);
        });

        // Rider-side delivery progress (separate from the order status machine).
        Schema::table('orders', function (Blueprint $table) {
            $table->string('rider_status', 30)->nullable()->after('assigned_at');
        });

        // Existing orders: anything already packed or further along keeps moving
        // (marked confirmed as legacy); earlier active orders need a confirmation.
        $now = now();
        DB::table('orders')->whereNotIn('status', ['cancelled'])->orderBy('id')
            ->select(['id', 'user_id', 'status', 'delivery_area_id', 'district', 'ward', 'landmark', 'street', 'house_number', 'rider_id'])
            ->chunk(200, function ($orders) use ($now) {
                $rows = [];
                foreach ($orders as $o) {
                    $legacy = ! in_array($o->status, ['pending_payment', 'awaiting_customer_care_confirmation', 'confirmed', 'processing'], true);
                    $rows[] = [
                        'order_id' => $o->id,
                        'customer_id' => $o->user_id,
                        'location_confirmation_status' => $legacy ? 'location_confirmed' : 'awaiting',
                        'confirmed_address' => $legacy ? trim(implode(', ', array_filter([$o->house_number, $o->street]))) ?: null : null,
                        'delivery_area_id' => $o->delivery_area_id,
                        'district' => $o->district,
                        'ward' => $o->ward,
                        'landmark' => $o->landmark,
                        'contact_notes' => $legacy ? 'Order was already in delivery when location confirmation was introduced.' : null,
                        'confirmed_at' => $legacy ? $now : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                DB::table('delivery_location_confirmations')->insertOrIgnore($rows);
            });

        DB::table('orders')->whereNotNull('rider_id')->whereNull('rider_status')->update([
            'rider_status' => DB::raw("CASE status WHEN 'out_for_delivery' THEN 'out_for_delivery' WHEN 'delivered' THEN 'delivered' WHEN 'completed' THEN 'delivered' ELSE 'assigned' END"),
        ]);
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('rider_status'));
        Schema::dropIfExists('delivery_communications');
        Schema::dropIfExists('delivery_location_confirmations');
        Schema::table('email_logs', fn (Blueprint $t) => $t->dropConstrainedForeignId('notification_event_id'));
        Schema::dropIfExists('notification_events');
        // The notifications table is Laravel's standard one; it is left in place.
    }
};

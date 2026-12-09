<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Complete checkout → ClickPesa payment → Customer Care → preparation →
 * rider delivery workflow. Extends the existing orders / order_items tables.
 * Money = whole TZS integers.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Admin-editable business settings (fees, threshold, support contacts …).
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        // Configured delivery coverage: region → district → ward / service area.
        Schema::create('delivery_areas', function (Blueprint $table) {
            $table->id();
            $table->string('region', 100)->default('Dar es Salaam');
            $table->string('district', 100);
            $table->string('ward', 100);
            $table->unsignedInteger('delivery_fee')->nullable();      // null = default fee
            $table->boolean('free_delivery_eligible')->default(true);  // free above the threshold
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['region', 'district', 'ward']);
            $table->index(['is_active', 'region', 'district']);
        });

        Schema::create('riders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('vehicle', 30)->default('motorbike');
            $table->string('plate_number', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            // Delivery address snapshot (later profile edits never change past orders).
            $table->foreignId('delivery_area_id')->nullable()->after('customer_email')->constrained()->nullOnDelete();
            $table->string('region', 100)->nullable()->after('delivery_area_id');
            $table->string('district', 100)->nullable()->after('region');
            $table->string('ward', 100)->nullable()->after('district');
            $table->string('street')->nullable()->after('ward');
            $table->string('house_number', 100)->nullable()->after('street');
            $table->string('landmark')->nullable()->after('house_number');
            $table->text('delivery_instructions')->nullable()->after('landmark');

            $table->unsignedInteger('delivery_fee')->default(0)->after('subtotal');
            $table->json('pricing_snapshot')->nullable()->after('total');

            $table->timestamp('payment_expires_at')->nullable()->after('payment_status');
            $table->timestamp('paid_at')->nullable()->after('payment_expires_at');

            $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('flagged_at')->nullable()->after('confirmed_by');
            $table->string('flag_reason')->nullable()->after('flagged_at');

            $table->foreignId('rider_id')->nullable()->after('flag_reason')->constrained()->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('rider_id');
            $table->timestamp('dispatched_at')->nullable()->after('assigned_at');
            $table->timestamp('delivered_at')->nullable()->after('dispatched_at');
            $table->text('delivery_otp')->nullable()->after('delivered_at');          // encrypted
            $table->string('delivery_note')->nullable()->after('delivery_otp');
            $table->timestamp('completed_at')->nullable()->after('delivery_note');
            $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            $table->string('cancel_reason')->nullable()->after('cancelled_at');
            $table->timestamp('cancellation_requested_at')->nullable()->after('cancel_reason');

            $table->index(['payment_status', 'status']);
            $table->index('rider_id');
        });

        // Price/name snapshot so history survives product edits.
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('product_name')->nullable()->after('product_id');
            $table->string('sku', 64)->nullable()->after('product_name');
            $table->string('unit_label', 60)->nullable()->after('sku');
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30)->default('clickpesa');
            $table->string('reference', 40)->unique();                // our alphanumeric ClickPesa orderReference
            $table->string('status', 20)->default('pending');         // pending|processing|paid|failed|cancelled|refunded
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('TZS');
            $table->string('provider_payment_id')->nullable()->unique();
            $table->string('provider_status', 30)->nullable();
            $table->string('channel', 60)->nullable();
            $table->text('checkout_url')->nullable();
            $table->unsignedBigInteger('collected_amount')->nullable();
            $table->json('provider_response')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status']);
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30);
            $table->string('event', 60)->nullable();
            $table->string('reference', 40)->nullable()->index();
            $table->json('payload');
            $table->boolean('checksum_valid')->nullable();
            $table->string('result', 60)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_care_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->default('note'); // note|call|flag|escalation|resolved
            $table->text('note');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'id']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('reason');
            $table->string('status', 20)->default('pending');   // pending|completed|rejected
            $table->string('provider_reference')->nullable();    // proof recorded by staff
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('customer_care_notes');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_status_histories');
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['product_name', 'sku', 'unit_label']));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_area_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropConstrainedForeignId('rider_id');
            $table->dropIndex(['payment_status', 'status']);
            $table->dropColumn(['region', 'district', 'ward', 'street', 'house_number', 'landmark', 'delivery_instructions',
                'delivery_fee', 'pricing_snapshot', 'payment_expires_at', 'paid_at', 'flagged_at', 'flag_reason',
                'assigned_at', 'dispatched_at', 'delivered_at', 'delivery_otp', 'delivery_note', 'completed_at',
                'cancelled_at', 'cancel_reason', 'cancellation_requested_at']);
        });
        Schema::dropIfExists('riders');
        Schema::dropIfExists('delivery_areas');
        Schema::dropIfExists('settings');
    }
};

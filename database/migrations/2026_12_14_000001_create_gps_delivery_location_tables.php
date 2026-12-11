<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer GPS delivery location, Customer Care verification, live sharing and location access audit.
 * Purely additive: existing tables (orders, delivery_location_confirmations, audit_logs, notifications)
 * are reused unchanged; telephone-based confirmation keeps working exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Every pin a customer (or Customer Care) submitted for an order; the newest is "current".
        Schema::create('delivery_gps_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();      // who submitted it
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 1)->nullable();
            $table->string('landmark', 255)->nullable();
            $table->text('directions')->nullable();
            $table->string('source', 20)->default('order_page');                            // checkout | order_page | care
            $table->string('verification_status', 20)->default('pending');                 // pending | approved | rejected | superseded
            $table->boolean('is_current')->default(true);
            $table->timestamp('captured_at')->nullable();                                   // device time of the fix
            $table->timestamps();
            $table->index(['order_id', 'is_current'], 'dgl_order_current_index');
            $table->index('verification_status', 'dgl_status_index');
        });

        // Customer Care decisions on a submitted pin (history, never overwritten).
        Schema::create('delivery_location_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gps_location_id')->constrained('delivery_gps_locations')->cascadeOnDelete();
            $table->string('decision', 20);                                                 // approved | rejected
            $table->text('notes')->nullable();
            $table->json('corrections')->nullable();                                        // address/landmark/directions recorded with the decision
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'created_at'], 'dlv_order_index');
        });

        // Customer-controlled live sharing sessions (browser open only; expire automatically).
        Schema::create('location_sharing_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active');                                // active | stopped | expired | ended
            $table->string('stop_reason', 60)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('stopped_at')->nullable();
            $table->decimal('last_latitude', 10, 7)->nullable();
            $table->decimal('last_longitude', 10, 7)->nullable();
            $table->decimal('last_accuracy_m', 8, 1)->nullable();
            $table->timestamp('last_update_at')->nullable();
            $table->unsignedInteger('update_count')->default(0);
            $table->timestamps();
            $table->index(['order_id', 'status'], 'lss_order_status_index');
            $table->index(['status', 'expires_at'], 'lss_expiry_index');
        });

        // Points received during live sharing (pruned after config('gps.retention_days')).
        Schema::create('location_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('location_sharing_sessions')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 1)->nullable();
            $table->decimal('heading', 5, 1)->nullable();
            $table->decimal('speed_mps', 6, 2)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['session_id', 'id'], 'lu_session_index');
            $table->index('created_at', 'lu_created_index');
        });

        // Who looked at a customer's location (separate from audit_logs so admin change history stays readable).
        Schema::create('location_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 40)->nullable();
            $table->string('action', 40);                                                   // view_page | live_feed | channel_auth | verify | share ...
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'created_at'], 'lal_order_index');
            $table->index(['user_id', 'created_at'], 'lal_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_access_logs');
        Schema::dropIfExists('location_updates');
        Schema::dropIfExists('location_sharing_sessions');
        Schema::dropIfExists('delivery_location_verifications');
        Schema::dropIfExists('delivery_gps_locations');
    }
};

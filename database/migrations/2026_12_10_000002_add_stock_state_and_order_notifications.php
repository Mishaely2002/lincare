<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // none → reserved (checkout) → deducted (left the store) | released (cancelled/expired).
        // Guarantees stock is never deducted or released twice for one order.
        Schema::table('orders', function (Blueprint $table) {
            $table->string('stock_state', 12)->default('none')->after('pricing_snapshot');
            $table->string('status')->default('pending_payment')->change();
            $table->string('payment_method')->default('clickpesa')->change();
        });

        // One row per (order, event, recipient): stops duplicate emails.
        Schema::create('order_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('event', 60);
            $table->string('recipient');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['order_id', 'event', 'recipient']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_notifications');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('stock_state');
            $table->string('status')->default('pending')->change();
            $table->string('payment_method')->default('cod')->change();
        });
    }
};

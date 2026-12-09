<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('delivery_districts');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('settings');

        if (Schema::hasTable('customer_addresses') && Schema::hasColumn('customer_addresses', 'delivery_instructions')) {
            Schema::table('customer_addresses', function (Blueprint $table) {
                $table->dropColumn('delivery_instructions');
            });
        }
    }

    public function down(): void
    {
        // The removed ordering and delivery features are not recreated by rollback.
    }
};

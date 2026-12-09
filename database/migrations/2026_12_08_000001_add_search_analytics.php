<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Search conversion analytics (no personal data).
 *  - search_terms gains lifetime click / add-to-cart totals.
 *  - search_daily_stats keeps one row per day + term (+ product for clicks and
 *    cart adds), which powers trends, CTR, search-to-cart conversion and
 *    "most found products". product_id 0 = the term itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_terms', function (Blueprint $table) {
            $table->unsignedInteger('clicks')->default(0)->after('zero_result_searches');
            $table->unsignedInteger('cart_adds')->default(0)->after('clicks');
        });

        Schema::create('search_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('term', 100);
            $table->unsignedBigInteger('product_id')->default(0);
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedInteger('zero_results')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('cart_adds')->default(0);
            $table->timestamps();
            $table->unique(['date', 'term', 'product_id']);
            $table->index(['product_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_daily_stats');
        Schema::table('search_terms', function (Blueprint $table) {
            $table->dropColumn(['clicks', 'cart_adds']);
        });
    }
};

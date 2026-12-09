<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aggregated customer search terms (no personal data): what people search
 * for and which searches find nothing — used to add synonyms and products.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_terms', function (Blueprint $table) {
            $table->id();
            $table->string('term', 100)->unique();
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedInteger('zero_result_searches')->default(0);
            $table->unsignedInteger('last_result_count')->default(0);
            $table->timestamp('last_searched_at')->nullable();
            $table->timestamps();
            $table->index(['zero_result_searches', 'searches']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_terms');
    }
};

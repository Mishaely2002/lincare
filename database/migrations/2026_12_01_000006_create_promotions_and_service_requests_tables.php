<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admin-configured promotional areas on the supermarket homepage.
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('image_path')->nullable();
            $table->string('link_url')->nullable();
            $table->string('link_label', 60)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Requests sent from the Lin Care Home landing page (car wash, barber, supermarket).
        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->enum('service', ['car_wash', 'barber', 'supermarket', 'general']);
            $table->string('name');
            $table->string('phone', 20);
            $table->string('email')->nullable();
            $table->date('preferred_date')->nullable();
            $table->string('preferred_time', 20)->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['new', 'contacted', 'confirmed', 'closed'])->default('new');
            $table->text('staff_notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'service']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
        Schema::dropIfExists('promotions');
    }
};

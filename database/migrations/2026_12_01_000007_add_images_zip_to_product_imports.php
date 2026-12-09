<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_imports', function (Blueprint $table) {
            // Optional ZIP of product photos uploaded together with the spreadsheet.
            $table->string('images_zip_path')->nullable()->after('path');
            $table->string('images_zip_filename')->nullable()->after('images_zip_path');
            $table->unsignedInteger('images_added')->default(0)->after('updated_count');
        });
    }

    public function down(): void
    {
        Schema::table('product_imports', function (Blueprint $table) {
            $table->dropColumn(['images_zip_path', 'images_zip_filename', 'images_added']);
        });
    }
};

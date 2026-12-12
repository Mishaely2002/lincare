<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->swap('60000', '70000');
    }

    public function down(): void
    {
        $this->swap('70000', '60000');
    }

    private function swap(string $from, string $to): void
    {
        DB::table('settings')->where('key', 'free_delivery_threshold')->where('value', $from)->update(['value' => $to, 'updated_at' => now()]);
        Cache::forget('settings.all');
    }
};

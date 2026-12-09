<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        $roleIds = DB::table('roles')->whereIn('name', ['order_manager', 'delivery_personnel'])->pluck('id');

        if ($roleIds->isEmpty()) {
            return;
        }

        if (Schema::hasTable('model_has_roles')) {
            DB::table('model_has_roles')->whereIn('role_id', $roleIds)->delete();
        }
        if (Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->whereIn('role_id', $roleIds)->delete();
        }
        DB::table('roles')->whereIn('id', $roleIds)->delete();
    }

    public function down(): void
    {
        // Legacy roles are intentionally not recreated.
    }
};

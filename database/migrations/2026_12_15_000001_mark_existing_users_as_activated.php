<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New customer accounts must be activated from an emailed link before signing in.
 * Accounts that existed before this rule (customers and staff) are treated as
 * already activated, so nobody is locked out by the change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Nothing to undo: activation dates are kept.
    }
};

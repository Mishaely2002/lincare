<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email audit log (every queued email, its attempts and final SMTP outcome)
 * and one stored snapshot per daily management report. Additive only — the
 * existing order_notifications table keeps doing per-order de-duplication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('notification_type', 60);
            $table->string('mailable');                          // class used to (re)build the email
            $table->json('payload')->nullable();                 // ids needed to rebuild it — never secrets
            $table->string('recipient_email');
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->date('reporting_date')->nullable();
            $table->string('subject')->nullable();
            $table->string('status', 20)->default('queued');     // queued | sent | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->foreignId('retry_of_id')->nullable()->constrained('email_logs')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();            // accepted by the SMTP server (not "read")
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['notification_type', 'created_at']);
            $table->index('reporting_date');
        });

        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->date('report_date')->unique();               // Africa/Dar_es_Salaam business day
            $table->json('data');
            $table->timestamp('generated_at');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_reports');
        Schema::dropIfExists('email_logs');
    }
};

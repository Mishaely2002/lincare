<?php

namespace App\Console\Commands;

use App\Services\EmailDispatcher;
use App\Services\Reports\DailyBusinessReport;
use App\Services\Reports\DailyReportSender;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generates the daily management report for a Tanzania business day and
 * emails it once to each management recipient (scheduled 23:59 EAT).
 */
class SendDailyReport extends Command
{
    protected $signature = 'reports:daily
        {date? : Business date YYYY-MM-DD (default: today in Africa/Dar_es_Salaam)}
        {--force : Send again even if this date was already emailed}
        {--to=* : Send only to these addresses (testing)}';

    protected $description = 'Generate and email the daily business report to management';

    public function handle(DailyReportSender $sender): int
    {
        $date = $this->argument('date') ?: DailyBusinessReport::today();
        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $date, DailyBusinessReport::timezone())->toDateString();
        } catch (Throwable) {
            $this->error('Use the date format YYYY-MM-DD.');

            return self::FAILURE;
        }

        $manual = $this->option('force') || $this->option('to');
        if (! $manual && ! EmailDispatcher::enabled('notify_daily_report')) {
            $this->warn('Daily reports are switched off in Admin → Email notifications.');

            return self::SUCCESS;
        }

        try {
            $result = $sender->send($date, (bool) $this->option('force'), $this->option('to') ?: null);
        } catch (Throwable $e) {
            Log::error('Daily report failed', ['date' => $date, 'error' => $e->getMessage()]);
            report($e);
            $this->error('Report generation failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($result['recipients'] === []) {
            Log::warning('Daily report generated but no management email is configured', ['date' => $date]);
            $this->warn("Report for {$date} saved, but no management email is configured (Admin → Email notifications or MANAGEMENT_REPORT_EMAILS).");

            return self::FAILURE;
        }

        Log::info('Daily report queued', ['date' => $date, 'queued' => $result['queued'], 'skipped_duplicates' => $result['skipped']]);
        $this->info("Report for {$date}: {$result['queued']} email(s) queued, {$result['skipped']} already sent (use --force to resend).");

        return self::SUCCESS;
    }
}

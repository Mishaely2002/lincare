<?php

namespace App\Services\Reports;

use App\Mail\DailyBusinessReportMail;
use App\Models\DailyReport;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmailDispatcher;

class DailyReportSender
{
    public function __construct(private DailyBusinessReport $builder, private EmailDispatcher $mailer) {}

    public static function recipients(): array
    {
        return EmailDispatcher::parseList(Setting::get('management_report_emails') ?: config('notifications.management_emails'));
    }

    public function generate(string $date, ?User $by = null): DailyReport
    {
        return DailyReport::updateOrCreate(
            ['report_date' => $date],
            ['data' => $this->builder->build($date), 'generated_at' => now(), 'generated_by' => $by?->id],
        );
    }

    public function send(string $date, bool $force = false, ?array $to = null, ?User $by = null): array
    {
        $report = $this->generate($date, $by);
        $recipients = $to !== null ? EmailDispatcher::parseList(implode(',', $to)) : self::recipients();

        $queued = 0;
        foreach ($recipients as $email) {
            $log = $this->mailer->queue(
                new DailyBusinessReportMail($date),
                $email,
                'daily_report',
                ['reporting_date' => $date],
                $force ? null : "daily_report:{$date}:{$email}",
            );
            $queued += $log ? 1 : 0;
        }

        return ['report' => $report, 'queued' => $queued, 'skipped' => count($recipients) - $queued, 'recipients' => $recipients];
    }
}

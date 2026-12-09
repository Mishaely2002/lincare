<?php

namespace App\Mail;

use App\Mail\Concerns\TracksEmailLog;
use App\Models\DailyReport;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/** Consolidated daily management report, rendered from the stored snapshot. */
class DailyBusinessReportMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksEmailLog;

    public int $tries = 4;

    public array $backoff = [60, 300, 900];

    public function __construct(public string $reportDate) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Lin Care Supermarket – Daily Business Report – '.CarbonImmutable::parse($this->reportDate)->format('d M Y'));
    }

    public function content(): Content
    {
        $report = DailyReport::whereDate('report_date', $this->reportDate)->first()
            ?? throw new RuntimeException("No stored daily report for {$this->reportDate}.");

        return new Content(view: 'emails.daily-report', with: [
            'r' => $report->data,
            'dateLabel' => CarbonImmutable::parse($this->reportDate)->format('l, d F Y'),
            'adminUrl' => url('/admin'),
        ]);
    }

    public function rebuildPayload(): array
    {
        return ['date' => $this->reportDate];
    }

    public static function rebuild(array $payload): ?static
    {
        $date = (string) ($payload['date'] ?? '');

        return DailyReport::whereDate('report_date', $date)->exists() ? new static($date) : null;
    }
}

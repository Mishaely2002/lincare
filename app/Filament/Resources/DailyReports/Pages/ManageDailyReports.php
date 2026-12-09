<?php

namespace App\Filament\Resources\DailyReports\Pages;

use App\Filament\Resources\DailyReports\DailyReportResource;
use App\Services\AuditLogger;
use App\Services\Reports\DailyBusinessReport;
use App\Services\Reports\DailyReportSender;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageDailyReports extends ManageRecords
{
    protected static string $resource = DailyReportResource::class;

    public function getSubheading(): ?string
    {
        $to = DailyReportSender::recipients();

        return 'Sent automatically at '.config('notifications.daily_report_time').' East Africa Time to: '
            .($to ? implode(', ', $to) : 'nobody yet — add a management email in Email notifications').'.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')->label('Generate report')->icon(Heroicon::OutlinedDocumentChartBar)
                ->visible(fn () => auth()->user()?->can('settings.manage'))
                ->schema([
                    DatePicker::make('date')->label('Business day')->required()->native(false)
                        ->default(DailyBusinessReport::today())->maxDate(DailyBusinessReport::today()),
                    Toggle::make('email')->label('Email it to management now')->default(false),
                    Toggle::make('force')->label('Send even if this day was already emailed')->default(false)
                        ->visible(fn ($get) => (bool) $get('email')),
                ])
                ->action(function (array $data) {
                    abort_unless(auth()->user()?->can('settings.manage'), 403);
                    $date = \Carbon\CarbonImmutable::parse($data['date'])->toDateString();
                    $sender = app(DailyReportSender::class);

                    if (! empty($data['email'])) {
                        $r = $sender->send($date, (bool) ($data['force'] ?? false), by: auth()->user());
                        AuditLogger::log('report.daily_generated', null, null, ['date' => $date, 'queued' => $r['queued']]);
                        Notification::make()->success()->title("Report for {$date} saved")
                            ->body($r['recipients'] ? "{$r['queued']} email(s) queued, {$r['skipped']} already sent before." : 'No management email is configured, so nothing was sent.')->send();
                    } else {
                        $sender->generate($date, auth()->user());
                        AuditLogger::log('report.daily_generated', null, null, ['date' => $date, 'queued' => 0]);
                        Notification::make()->success()->title("Report for {$date} generated")->body('Use “View” to open it.')->send();
                    }
                }),
        ];
    }
}

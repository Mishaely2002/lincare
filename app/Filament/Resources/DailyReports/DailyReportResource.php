<?php

namespace App\Filament\Resources\DailyReports;

use App\Models\DailyReport;
use App\Services\AuditLogger;
use App\Services\Reports\DailyReportSender;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** History of daily management reports (one stored snapshot per Tanzania business day). */
class DailyReportResource extends Resource
{
    protected static ?string $model = DailyReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Daily reports';

    protected static ?int $navigationSort = 8;

    public static function table(Table $table): Table
    {
        $money = fn ($v) => 'TSh '.number_format((int) $v);

        return $table
            ->defaultSort('report_date', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('generator')->withCount([
                'emails as sent_count' => fn ($q) => $q->where('status', 'sent'),
                'emails as failed_count' => fn ($q) => $q->where('status', 'failed'),
            ]))
            ->columns([
                TextColumn::make('report_date')->label('Business day')->date('D, d M Y')->sortable(),
                TextColumn::make('verified')->label('Verified revenue')->alignEnd()
                    ->state(fn (DailyReport $r) => $money($r->data['summary']['verified_revenue'] ?? 0)),
                TextColumn::make('orders')->label('Orders')->alignEnd()
                    ->state(fn (DailyReport $r) => $r->data['summary']['orders_received'] ?? 0),
                TextColumn::make('net')->label('Net revenue')->alignEnd()
                    ->state(fn (DailyReport $r) => $money($r->data['sales']['net_revenue'] ?? 0)),
                TextColumn::make('sent_count')->label('Emails sent')->alignEnd(),
                TextColumn::make('failed_count')->label('Failed')->alignEnd()->color(fn ($state) => $state ? 'danger' : null),
                TextColumn::make('generated_at')->label('Generated')->dateTime('d M Y H:i'),
                TextColumn::make('generator.name')->label('By')->placeholder('Scheduler'),
            ])
            ->recordActions([
                Action::make('preview')->label('View')->icon(Heroicon::OutlinedEye)
                    ->url(fn (DailyReport $r) => route('reports.daily.preview', $r->report_date->toDateString()))
                    ->openUrlInNewTab(),
                Action::make('resend')->label('Resend')->icon(Heroicon::OutlinedPaperAirplane)->color('warning')
                    ->visible(fn () => auth()->user()?->can('settings.manage'))
                    ->requiresConfirmation()
                    ->modalDescription(fn () => 'Regenerates the figures from current records and emails it again to: '.(implode(', ', DailyReportSender::recipients()) ?: 'nobody — set a management email first').'.')
                    ->action(function (DailyReport $record) {
                        abort_unless(auth()->user()?->can('settings.manage'), 403);
                        $result = app(DailyReportSender::class)->send($record->report_date->toDateString(), force: true, by: auth()->user());
                        AuditLogger::log('report.daily_resent', null, null, ['date' => $record->report_date->toDateString(), 'queued' => $result['queued']]);
                        $result['queued']
                            ? Notification::make()->success()->title("Report queued for {$result['queued']} recipient(s)")->send()
                            : Notification::make()->warning()->title('No management email is configured')->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDailyReports::route('/')];
    }
}

<?php

namespace App\Filament\Resources\EmailLogs\Pages;

use App\Filament\Resources\EmailLogs\EmailLogResource;
use App\Models\EmailLog;
use App\Services\AuditLogger;
use App\Services\EmailDispatcher;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageEmailLogs extends ManageRecords
{
    protected static string $resource = EmailLogResource::class;

    public function getSubheading(): ?string
    {
        return '"Sent" means the mail server accepted the email — it does not prove the recipient received or opened it. Emails stay "Queued" until the queue worker runs.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retryFailed')->label('Retry all failed')->icon(Heroicon::OutlinedArrowPath)->color('warning')
                ->visible(fn () => auth()->user()?->can('settings.manage') && EmailLog::where('status', 'failed')->exists())
                ->requiresConfirmation()
                ->action(function () {
                    abort_unless(auth()->user()?->can('settings.manage'), 403);
                    $dispatcher = app(EmailDispatcher::class);
                    $count = 0;
                    EmailLog::where('status', 'failed')->orderBy('id')->limit(200)->get()
                        ->each(function (EmailLog $log) use ($dispatcher, &$count) {
                            if ($log->canRetry() && $dispatcher->retry($log)) {
                                $count++;
                            }
                        });
                    AuditLogger::log('email.retried_bulk', null, null, ['count' => $count]);
                    Notification::make()->success()->title("{$count} email(s) queued again")->send();
                }),
        ];
    }
}

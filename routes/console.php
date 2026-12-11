<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('queue:prune-failed --hours=168')->daily();

// Search: keep "best selling / popular" ranking fresh, and rebuild the whole index nightly from MySQL.
Schedule::command('lincare:search-rebuild --ranking')->hourly()->withoutOverlapping();
Schedule::job(new \App\Jobs\RebuildSearchIndexJob)->dailyAt('03:15')->timezone('Africa/Dar_es_Salaam');

// Catch missed ClickPesa webhooks and release stock held by unpaid orders.
Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping();

// One consolidated management report per Tanzania business day (default 23:59 EAT).
// Duplicate emails for the same date + recipient are blocked in email_logs.
Schedule::command('reports:daily')
    ->dailyAt(config('notifications.daily_report_time', '23:59'))
    ->timezone(config('notifications.report_timezone', 'Africa/Dar_es_Salaam'))
    ->withoutOverlapping()
    ->onSuccess(fn () => \Illuminate\Support\Facades\Log::info('Scheduled daily report finished'))
    ->onFailure(fn () => \Illuminate\Support\Facades\Log::error('Scheduled daily report failed — see the reports:daily output / email logs'));

// GPS: expire live location sessions past their time limit; delete old live trail points (privacy).
Artisan::command('gps:maintain {--prune : Also delete live points older than the retention period}', function () {
    $gps = app(\App\Services\GpsLocationService::class);
    $this->info('Expired sessions: '.$gps->expireStale());
    if ($this->option('prune')) {
        $this->info('Deleted live points: '.$gps->prune());
    }
})->purpose('Expire live location sharing sessions and prune old live points');
Schedule::command('gps:maintain')->everyMinute()->withoutOverlapping();
Schedule::command('gps:maintain --prune')->dailyAt('02:30')->timezone('Africa/Dar_es_Salaam');

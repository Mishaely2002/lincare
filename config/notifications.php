<?php

/*
 * Email notification defaults. Everything here can be overridden from
 * Admin → Email notifications (stored in the settings table), so business
 * addresses can change without touching code.
 */
return [
    // Management / owner recipients for the daily business report (comma separated).
    'management_emails' => env('MANAGEMENT_REPORT_EMAILS'),

    // Business day + send time for the daily report (Tanzania local time).
    'report_timezone' => 'Africa/Dar_es_Salaam',
    'daily_report_time' => env('DAILY_REPORT_TIME', '23:59'),
];

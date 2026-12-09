<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\DailyBusinessReportMail;
use App\Models\DailyReport;
use Carbon\CarbonImmutable;
use Throwable;

/** Shows a stored daily report exactly as emailed (administrators only). */
class DailyReportPreviewController extends Controller
{
    public function __invoke(string $date)
    {
        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $date)->toDateString();
        } catch (Throwable) {
            abort(404);
        }
        abort_unless(DailyReport::whereDate('report_date', $date)->exists(), 404);

        return response((new DailyBusinessReportMail($date))->render())
            ->header('X-Robots-Tag', 'noindex')
            ->header('Cache-Control', 'no-store, private');
    }
}

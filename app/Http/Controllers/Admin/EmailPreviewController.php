<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;

/**
 * Shows a logged email in the browser exactly as it is (or would be) sent —
 * rebuilt from current records. Administrators only. Nothing is sent.
 */
class EmailPreviewController extends Controller
{
    public function __invoke(EmailLog $log)
    {
        $class = $log->mailable;
        $mail = null;

        if (class_exists($class)) {
            $payload = $log->payload ?? [];
            $mail = method_exists($class, 'rebuildForPreview') ? $class::rebuildForPreview($payload)
                : (method_exists($class, 'rebuild') ? $class::rebuild($payload) : null);
        }

        if (! $mail) {
            return response()->view('emails.preview-missing', ['log' => $log], 404);
        }

        $html = $mail->render();
        $banner = '<div style="position:sticky;top:0;z-index:9;background:#08085A;color:#fff;font:14px/1.5 Segoe UI,Arial,sans-serif;padding:10px 16px;">'
            .'<strong>Preview only — not sent.</strong> To: '.e($log->recipient_email)
            .' · Subject: '.e($mail->envelope()->subject ?? $log->subject ?? '').' · Status in log: '.e(EmailLog::STATUSES[$log->status] ?? $log->status)
            .'</div>';

        return response(preg_replace('/<body([^>]*)>/i', '<body$1>'.$banner, $html, 1))
            ->header('X-Robots-Tag', 'noindex')
            ->header('Cache-Control', 'no-store, private');
    }
}

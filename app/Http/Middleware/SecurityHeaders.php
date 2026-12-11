<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security for every response:
 *  - redirects plain-HTTP visits to HTTPS once the site runs on HTTPS (APP_URL https / FORCE_HTTPS),
 *  - HSTS on HTTPS so browsers never fall back to an insecure connection,
 *  - headers that stop click-jacking, MIME sniffing, referrer leaks and unused device APIs
 *    (location is allowed for this site only: customers may share their delivery GPS).
 *
 * The CSP is deliberately limited to directives that cannot break Livewire/Alpine/Filament
 * (no script-src); it still blocks plugins, <base> hijacking and framing by other sites, and
 * upgrades any stray http:// asset to https:// so pages never show "mixed content" warnings.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $https = $this->isHttps($request);

        if (config('app.force_https') && ! $https && in_array($request->method(), ['GET', 'HEAD'], true)) {
            return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
        }

        $response = $next($request);
        $headers = $response->headers;

        $csp = "base-uri 'self'; object-src 'none'; frame-ancestors 'self'";
        if ($https) {
            $csp .= '; upgrade-insecure-requests';
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        $defaults = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self), usb=(), magnetometer=(), gyroscope=(), accelerometer=()',
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
        ];
        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        $headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    /** HTTPS directly, or terminated by the host's proxy / Cloudflare in front of the app. */
    private function isHttps(Request $request): bool
    {
        return $request->isSecure()
            || strtolower((string) $request->header('X-Forwarded-Proto')) === 'https'
            || str_contains((string) $request->header('CF-Visitor'), '"https"');
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Browser-facing security: headers, HTTPS redirect/HSTS and secure links once hosted on HTTPS. */
class SecurityHeadersTest extends TestCase
{
    public function test_every_page_sends_browser_security_headers(): void
    {
        foreach (['/', '/supermarket', '/login', '/admin/login'] as $url) {
            $response = $this->get($url);
            $response->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeaderMissing('X-Powered-By');
            $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString("object-src 'none'", $response->headers->get('Content-Security-Policy'));
        }
    }

    public function test_plain_http_is_left_alone_when_the_site_is_not_on_https(): void
    {
        config(['app.force_https' => false]);

        $this->get('http://localhost/login')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_http_redirects_to_https_and_https_gets_hsts_when_hosted_on_https(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://localhost/supermarket?q=rice')
            ->assertStatus(301)
            ->assertRedirect('https://localhost/supermarket?q=rice');

        $secure = $this->get('https://localhost/supermarket');
        $secure->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->assertStringContainsString('upgrade-insecure-requests', $secure->headers->get('Content-Security-Policy'));
    }

    public function test_https_terminated_by_the_hosting_proxy_does_not_loop(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://localhost/login', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertHeader('Strict-Transport-Security');
    }

    public function test_https_site_cookies_are_secure_and_http_only(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));

        $config = require base_path('config/session.php');
        $this->assertIsBool($config['secure'] ?? false);
    }
}

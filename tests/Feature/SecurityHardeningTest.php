<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Cache::put('system_feature_feature_language_switch', false, 3600);
    }

    public function test_https_login_page_sets_strict_security_headers_and_clean_html(): void
    {
        $response = $this->get('https://confirmme.my.id/login');

        $response->assertStatus(200);
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
        $response->assertHeader('X-DNS-Prefetch-Control', 'off');
        $response->assertHeader('X-XSS-Protection', '0');
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        $this->assertFalse($response->headers->has('Cross-Origin-Embedder-Policy'));
        $this->assertFalse($response->headers->has('X-Powered-By'));

        $permissionsPolicy = (string) $response->headers->get('Permissions-Policy');
        $this->assertStringContainsString('geolocation=(self)', $permissionsPolicy);
        $this->assertStringContainsString('camera=()', $permissionsPolicy);

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("style-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString('upgrade-insecure-requests', $csp);
        $this->assertStringNotContainsString("'unsafe-inline'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);

        $html = $response->getContent();
        $this->assertIsString($html);
        $this->assertStringNotContainsString('<!--', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('fonts.gstatic.com', $html);
        $this->assertStringNotContainsString('innerHTML', $html);
        $this->assertStringNotContainsString('onclick=', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertSame(0, preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $html));
        $this->assertStringContainsString('css/auth-login.css', $html);
        $this->assertStringContainsString('js/auth-login.js', $html);
        $this->assertStringContainsString('for="remember"', $html);
        $this->assertStringContainsString('id="passwordToggle"', $html);
    }

    public function test_http_requests_omit_hsts_for_local_compatibility(): void
    {
        $response = $this->get('http://localhost/login');

        $response->assertStatus(200);
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function test_root_redirect_and_404_responses_include_security_headers(): void
    {
        $rootResponse = $this->get('https://confirmme.my.id/');
        $rootResponse->assertRedirect(route('login'));
        $rootResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $rootResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');

        $notFoundResponse = $this->get('https://confirmme.my.id/nonexistent-security-audit-path');
        $notFoundResponse->assertStatus(404);
        $notFoundResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $notFoundResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $notFoundResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        $this->assertNotEmpty($notFoundResponse->headers->get('Content-Security-Policy'));
    }

    public function test_non_login_routes_keep_compatible_csp_with_framing_protection(): void
    {
        $response = $this->get('https://confirmme.my.id/forgot-password');

        $response->assertStatus(200);
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString('https://cdn.jsdelivr.net', $csp);
        $this->assertStringContainsString('https://fonts.bunny.net', $csp);
        $this->assertStringContainsString('https://flagcdn.com', $csp);
        $this->assertStringContainsString('https://ui-avatars.com', $csp);
    }

    public function test_error_responses_on_login_do_not_break_error_template_assets(): void
    {
        // Trigger CSRF TokenMismatchException (419) on POST /login
        $response = $this->post('https://confirmme.my.id/login', [
            'email' => 'test@example.com',
            'password' => 'secret',
        ]);

        $this->assertGreaterThanOrEqual(400, $response->getStatusCode());
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://fonts.bunny.net', $csp);
    }

    public function test_public_hardening_assets_and_translations_are_valid(): void
    {
        $this->assertFileDoesNotExist(public_path('symlink.php'));
        $this->assertFileExists(public_path('css/auth-login.css'));
        $this->assertFileExists(public_path('js/auth-login.js'));
        $this->assertFileExists(public_path('.well-known/security.txt'));

        $securityTxt = (string) file_get_contents(public_path('.well-known/security.txt'));
        $this->assertStringContainsString('Contact:', $securityTxt);
        $this->assertStringContainsString('Expires:', $securityTxt);

        foreach (['en.json', 'id.json', 'ja.json', 'zh.json'] as $file) {
            $decoded = json_decode((string) file_get_contents(base_path("lang/{$file}")), true);
            $this->assertIsArray($decoded, "Invalid JSON in lang/{$file}");
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\User;
use App\Policies\DocumentPolicy;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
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
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $csp);
        $this->assertStringNotContainsString(':5173', $csp);
    }

    public function test_vite_hot_dev_mode_skips_csp_locally_but_enforces_it_on_production_domain(): void
    {
        $hotFile = public_path('hot');
        $createdHot = false;
        if (!is_file($hotFile)) {
            file_put_contents($hotFile, 'http://[::1]:5173');
            $createdHot = true;
        }

        $originalEnv = app()->environment();
        try {
            app()['env'] = 'local';
            $localResp = $this->get('http://127.0.0.1:8000/forgot-password');
            $this->assertFalse($localResp->headers->has('Content-Security-Policy'));

            app()['env'] = 'production';
            $localHostInProdEnvResp = $this->get('http://127.0.0.1:8000/forgot-password');
            $this->assertFalse($localHostInProdEnvResp->headers->has('Content-Security-Policy'));

            $prodResp = $this->get('https://confirmme.my.id/forgot-password');
            $prodCsp = (string) $prodResp->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'self'", $prodCsp);
            $this->assertStringNotContainsString('5173', $prodCsp);
        } finally {
            app()['env'] = $originalEnv;
            if ($createdHot && is_file($hotFile)) {
                @unlink($hotFile);
            }
        }
    }

    public function test_external_cdn_scripts_use_sri_and_pinned_versions(): void
    {
        $chartViews = [
            'resources/views/admin/dashboard.blade.php',
            'resources/views/executive/dashboard.blade.php',
            'resources/views/finance/dashboard.blade.php',
            'resources/views/reports/finance.blade.php',
            'resources/views/reports/index.blade.php',
        ];

        foreach ($chartViews as $view) {
            $content = (string) file_get_contents(base_path($view));
            $this->assertStringContainsString('chart.js@4.4.7/dist/chart.umd.min.js', $content, $view);
            $this->assertStringContainsString('integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC"', $content, $view);
            $this->assertStringContainsString('crossorigin="anonymous"', $content, $view);
        }

        $photoPartial = (string) file_get_contents(base_path('resources/views/profile/partials/update-profile-photo-form.blade.php'));
        $this->assertStringContainsString('compressorjs/1.2.1/compressor.min.js', $photoPartial);
        $this->assertStringContainsString('integrity="sha384-6/bC5JALX+1f4qWEISHzy0RxgaQJaIgPNfbwFYhc0oV6v9+dqHeExb3NKyQ865Vm"', $photoPartial);
        $this->assertStringContainsString('crossorigin="anonymous"', $photoPartial);

        $verifyView = (string) file_get_contents(base_path('resources/views/verify.blade.php'));
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $verifyView);
        $this->assertStringContainsString("@vite(['resources/css/app.css'])", $verifyView);
    }

    public function test_document_policy_fails_closed_on_exception_and_logs_warning(): void
    {
        Log::spy();

        $user = new class extends User {
            public $id = 999;

            public function can($abilities, $arguments = [])
            {
                throw new \RuntimeException('Permission subsystem unavailable');
            }
        };

        $policy = new DocumentPolicy();
        $document = new Document(['id' => 55, 'user_id' => 999, 'status' => 'draft']);

        $this->assertFalse($policy->create($user));
        $this->assertFalse($policy->update($user, $document));
        $this->assertFalse($policy->delete($user, $document));

        Log::shouldHaveReceived('warning')->atLeast()->times(3);
    }

    public function test_lockout_event_is_recorded_to_audit_logs_and_security_log(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('event');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->text('url')->nullable();
            $table->timestamps();
        });

        Log::spy();

        $request = Request::create('/login', 'POST', ['email' => 'attacker@confirmme.test']);
        event(new Lockout($request));

        $log = AuditLog::where('event', 'login_failed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('rate_limit_lockout', $log->new_values['reason'] ?? null);
        $this->assertSame('attacker@confirmme.test', $log->new_values['email'] ?? null);

        Log::shouldHaveReceived('warning')->once();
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

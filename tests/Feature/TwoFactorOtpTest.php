<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TwoFactorOtpTest extends TestCase
{
    private User $director;
    private User $otherDirector;
    private User $requester;
    private Document $doc1;
    private Document $doc2;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
            'app.debug' => true,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createIsolatedSchema();

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('system_features')->insert([
            'key' => 'feature_2fa_otp',
            'name' => '2FA OTP',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Permission::firstOrCreate(['name' => 'use-2fa-authenticator', 'guard_name' => 'web']);
        $directorRole = Role::firstOrCreate(['name' => 'direktur', 'guard_name' => 'web']);
        $directorRole->givePermissionTo('use-2fa-authenticator');

        $this->requester = User::factory()->create([
            'name' => 'Staff Pemohon',
            'email' => 'staff@confirmme.test',
            'is_active' => true,
        ]);

        $this->director = User::factory()->create([
            'name' => 'Fajar Direktur',
            'email' => 'fajar@confirmme.test',
            'position' => 'Direktur Operasional',
            'is_active' => true,
        ]);
        $this->director->assignRole($directorRole);

        $this->otherDirector = User::factory()->create([
            'name' => 'Direktur Lain',
            'email' => 'other.dir@confirmme.test',
            'position' => 'Direktur Keuangan',
            'is_active' => true,
        ]);
        $this->otherDirector->assignRole($directorRole);

        $this->doc1 = Document::create([
            'document_number' => 'DOC-202612-0041',
            'title' => 'Permintaan Pembelian Barang A',
            'approval_type' => 'only',
            'status' => 'pending',
            'estimated_budget' => 555000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->director->id,
        ]);

        $this->doc2 = Document::create([
            'document_number' => 'DOC-202612-0042',
            'title' => 'Permintaan Pembelian Barang B',
            'approval_type' => 'only',
            'status' => 'pending',
            'estimated_budget' => 750000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->director->id,
        ]);
    }

    public function test_debug_mode_is_never_shown_even_when_app_debug_is_true_and_email_otp_is_sent(): void
    {
        $response = $this->actingAs($this->director)->get(route('2fa.show', $this->doc1));

        $response->assertOk();
        $response->assertDontSee('Debug Mode');
        $response->assertDontSee('MODUS DEBUG');
        $response->assertDontSee('bg-amber-50');

        $messages = $this->getSentArrayMessages();
        $this->assertCount(1, $messages);

        $otp = $this->extractOtpFromEmailBody((string) $messages[0]->getOriginalMessage()->getHtmlBody());
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);
        $response->assertDontSee($otp);

        // Revisiting the page while OTP is still active must NOT send another email
        $secondVisit = $this->actingAs($this->director)->get(route('2fa.show', $this->doc1));
        $secondVisit->assertOk();
        $this->assertCount(1, $this->getSentArrayMessages());
    }

    public function test_multi_document_otps_are_isolated_and_do_not_overwrite_each_other(): void
    {
        $this->actingAs($this->director)->get(route('2fa.show', $this->doc1))->assertOk();
        $this->actingAs($this->director)->get(route('2fa.show', $this->doc2))->assertOk();

        $messages = $this->getSentArrayMessages();
        $this->assertCount(2, $messages);

        $otpDoc1 = $this->extractOtpFromEmailBody((string) $messages[0]->getOriginalMessage()->getHtmlBody());
        $otpDoc2 = $this->extractOtpFromEmailBody((string) $messages[1]->getOriginalMessage()->getHtmlBody());

        // Legacy users.otp_code column must stay cleared so multi-doc OTPs never collide
        $this->assertNull(DB::table('users')->where('id', $this->director->id)->value('otp_code'));

        // Submitting doc1's OTP against doc2 must fail (unless collision 1-in-1,000,000)
        if ($otpDoc1 !== $otpDoc2) {
            $this->actingAs($this->director)
                ->post(route('2fa.verify', $this->doc2), ['otp' => $otpDoc1])
                ->assertSessionHasErrors('otp');
        }

        // Submitting doc1's OTP against doc1 must still succeed cleanly
        $this->actingAs($this->director)
            ->post(route('2fa.verify', $this->doc1), ['otp' => $otpDoc1])
            ->assertRedirect(route('approvals.show', $this->doc1));

        $this->assertTrue(session("2fa_verified_{$this->doc1->id}"));
    }

    public function test_verify_and_resend_require_active_approver_authorization(): void
    {
        $this->actingAs($this->otherDirector)
            ->post(route('2fa.resend', $this->doc1))
            ->assertRedirect(route('approvals.index'))
            ->assertSessionHas('error');

        $this->actingAs($this->otherDirector)
            ->post(route('2fa.verify', $this->doc1), ['otp' => '123456'])
            ->assertRedirect(route('approvals.index'))
            ->assertSessionHas('error');

        $this->assertCount(0, $this->getSentArrayMessages());
    }

    public function test_otp_verify_rate_limit_and_resend_cooldown_are_enforced(): void
    {
        $this->actingAs($this->director)->get(route('2fa.show', $this->doc1))->assertOk();
        $messages = $this->getSentArrayMessages();
        $this->assertCount(1, $messages);
        $validOtp = $this->extractOtpFromEmailBody((string) $messages[0]->getOriginalMessage()->getHtmlBody());

        // Immediate resend is blocked by 60s cooldown
        $this->actingAs($this->director)
            ->post(route('2fa.resend', $this->doc1))
            ->assertSessionHas('error');
        $this->assertCount(1, $this->getSentArrayMessages());

        // 5 incorrect verification attempts trigger temporary lockout
        $wrongOtp = $validOtp === '000000' ? '999999' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($this->director)
                ->post(route('2fa.verify', $this->doc1), ['otp' => $wrongOtp])
                ->assertSessionHasErrors('otp');
        }

        // Even the real OTP is locked out until cooldown expires
        $lockedResponse = $this->actingAs($this->director)
            ->post(route('2fa.verify', $this->doc1), ['otp' => $validOtp]);
        $lockedResponse->assertSessionHasErrors('otp');
        $this->assertStringContainsString('Terlalu banyak percobaan salah', session('errors')->first('otp'));
    }

    public function test_smtp_failure_shows_error_and_does_not_lock_undelivered_otp(): void
    {
        Mail::shouldReceive('send')->twice()->andThrow(new \RuntimeException('SMTP connection timed out after 5 seconds'));

        $showResponse = $this->actingAs($this->director)->get(route('2fa.show', $this->doc1));
        $showResponse->assertOk();
        $showResponse->assertSee('Gagal mengirim kode OTP ke email Anda');

        // Cache and resend cooldown must remain clear after failed delivery
        $this->assertNull(Cache::get("2fa_otp_{$this->director->id}_{$this->doc1->id}"));
        $this->assertFalse(RateLimiter::tooManyAttempts("2fa_resend_cooldown:{$this->director->id}:{$this->doc1->id}", 1));

        $resendResponse = $this->actingAs($this->director)->post(route('2fa.resend', $this->doc1));
        $resendResponse->assertSessionHas('error');
        $resendResponse->assertSessionMissing('success');
    }

    public function test_totp_enabled_user_verifies_without_sending_email(): void
    {
        $secret = TotpService::generateSecret();
        $this->director->update([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $showResponse = $this->actingAs($this->director)->get(route('2fa.show', $this->doc1));
        $showResponse->assertOk();
        $showResponse->assertSee('Verifikasi Authenticator:');
        $showResponse->assertDontSee('MODUS DEBUG');
        $this->assertCount(0, $this->getSentArrayMessages());

        $code = TotpService::getCode($secret);
        $this->actingAs($this->director)
            ->post(route('2fa.verify', $this->doc1), ['otp' => $code])
            ->assertRedirect(route('approvals.show', $this->doc1));

        $this->assertTrue(session("2fa_verified_{$this->doc1->id}"));
    }

    /**
     * @return array<int, mixed>
     */
    private function getSentArrayMessages(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->all();
    }

    private function extractOtpFromEmailBody(string $html): string
    {
        if (preg_match('/<div class="otp-code">\s*(\d{6})\s*<\/div>/', $html, $matches)) {
            return $matches[1];
        }

        $this->fail('Could not extract 6-digit OTP from rendered OTP email HTML.');
    }

    private function createIsolatedSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('employee_id')->nullable();
            $table->string('department')->nullable();
            $table->string('position')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('division')->nullable();
            $table->string('locale')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->string('otp_code', 6)->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('system_features', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_number')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('approval_type')->default('only');
            $table->string('po_category')->nullable();
            $table->string('status')->default('pending');
            $table->decimal('estimated_budget', 15, 2)->nullable();
            $table->decimal('approved_budget', 15, 2)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('department')->nullable();
            $table->string('template')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('approver_id')->nullable();
            $table->string('approver_role')->nullable();
            $table->string('status')->default('pending');
            $table->decimal('approved_amount', 15, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('approval_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PasswordResetEmailTest extends TestCase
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->string('locale')->default('id');
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_password_reset_email_renders_modern_confirmme_template_with_10_minute_expiry(): void
    {
        App::setLocale('id');

        $user = User::create([
            'name' => 'Sahrul Dani',
            'email' => 'sahrul@confirmme.test',
            'password' => Hash::make('old-password'),
            'is_active' => true,
            'locale' => 'id',
        ]);

        $this->assertSame(10, config('auth.passwords.users.expire'));

        $notification = new ResetPassword('sample-reset-token-123');
        $mailMessage = $notification->toMail($user);

        $this->assertSame('emails.reset-password', $mailMessage->view);
        $this->assertSame('Atur Ulang Kata Sandi - ConfirmMe', $mailMessage->subject);

        $html = view($mailMessage->view, $mailMessage->viewData)->render();

        $this->assertStringContainsString('ConfirmMe', $html);
        $this->assertStringContainsString('PT INFO SOLUSINDO DATA UTAMA', $html);
        $this->assertStringContainsString('Sahrul Dani', $html);
        $this->assertStringContainsString('10 menit', $html);
        $this->assertStringNotContainsString('60 minutes', $html);
        $this->assertStringNotContainsString('60 menit', $html);
        $this->assertStringContainsString('sample-reset-token-123', $html);
        $this->assertStringContainsString('sahrul%40confirmme.test', $html);
    }

    public function test_password_reset_token_actually_expires_after_10_minutes(): void
    {
        $user = User::create([
            'name' => 'Marwan Sales',
            'email' => 'marwan@confirmme.test',
            'password' => Hash::make('initial-secret'),
            'is_active' => true,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-06 10:00:00'));
        $token = Password::broker()->createToken($user);

        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        // 11 minutes later -> token must be expired
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:11:00'));
        $this->assertFalse(Password::broker()->tokenExists($user, $token));

        $status = Password::broker()->reset(
            [
                'email' => $user->email,
                'password' => 'new-secret-123',
                'password_confirmation' => 'new-secret-123',
                'token' => $token,
            ],
            function (User $u, string $password) {
                $u->forceFill(['password' => Hash::make($password)])->save();
            }
        );

        $this->assertSame(Password::INVALID_TOKEN, $status);

        // Fresh token used within 9 minutes -> succeeds
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:12:00'));
        $freshToken = Password::broker()->createToken($user);
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:21:00'));

        $okStatus = Password::broker()->reset(
            [
                'email' => $user->email,
                'password' => 'new-secret-123',
                'password_confirmation' => 'new-secret-123',
                'token' => $freshToken,
            ],
            function (User $u, string $password) {
                $u->forceFill(['password' => Hash::make($password)])->save();
            }
        );

        $this->assertSame(Password::PASSWORD_RESET, $okStatus);
    }
}

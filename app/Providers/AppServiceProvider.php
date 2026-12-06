<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Carbon\Carbon::setLocale(config('app.locale', 'id'));

        // Membatasi akses dashboard Pulse di lingkungan Production
        Gate::define('viewPulse', function (User $user) {
            return in_array($user->email, [
                'sukirno.k.semitro@gmail.com',
            ]);
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $broker = config('auth.defaults.passwords', 'users');
            $expireMinutes = (int) config("auth.passwords.{$broker}.expire", 10);
            $email = method_exists($notifiable, 'getEmailForPasswordReset')
                ? $notifiable->getEmailForPasswordReset()
                : ($notifiable->email ?? '');

            $resetUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $email,
            ], false));

            return (new MailMessage)
                ->subject(__('Atur Ulang Kata Sandi').' - '.config('app.name', 'ConfirmMe'))
                ->view('emails.reset-password', [
                    'user' => $notifiable,
                    'email' => $email,
                    'resetUrl' => $resetUrl,
                    'expireMinutes' => $expireMinutes,
                ]);
        });

        Event::listen(Lockout::class, function (Lockout $event) {
            try {
                $email = (string) $event->request->input('email', '');
                $matchedUser = $email !== '' ? User::where('email', $email)->first() : null;

                AuditLog::log('login_failed', $matchedUser, [], [
                    '_target' => $matchedUser ? "{$matchedUser->name} ({$email})" : ($email ?: 'unknown'),
                    'email' => $email,
                    'reason' => 'rate_limit_lockout',
                ]);

                Log::warning('Authentication lockout triggered (OWASP A09)', [
                    'email' => $email,
                    'ip' => $event->request->ip(),
                    'user_agent' => $event->request->userAgent(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to record Lockout security event', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
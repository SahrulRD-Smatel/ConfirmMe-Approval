<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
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
    }
}
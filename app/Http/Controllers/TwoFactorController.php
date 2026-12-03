<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\User;
use App\Services\TotpService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class TwoFactorController extends Controller
{
    private const OTP_TTL_MINUTES = 10;
    private const OTP_RESEND_COOLDOWN_SECONDS = 60;
    private const OTP_MAX_ATTEMPTS = 5;
    private const OTP_LOCKOUT_SECONDS = 300;
    private const SMTP_TIMEOUT_SECONDS = 5;

    /**
     * Show 2FA verification page for approval
     */
    public function show(Request $request, Document $document)
    {
        if ($redirect = $this->ensureAuthorizedForDocument($document)) {
            return $redirect;
        }

        $user = auth()->user();
        $useTotp = $user->can('use-2fa-authenticator') && $user->hasTwoFactorEnabled();
        $otpRemainingSeconds = 0;
        $emailSendFailed = false;

        if (!$useTotp) {
            $payload = $this->getActiveOtpPayload($user, $document);

            if (!$payload) {
                $result = $this->generateAndSendOtp($user, $document);
                if ($result['sent']) {
                    $otpRemainingSeconds = max(0, $result['expires_at'] - Carbon::now()->timestamp);
                } else {
                    $emailSendFailed = true;
                }
            } else {
                $otpRemainingSeconds = max(0, (int) $payload['expires_at'] - Carbon::now()->timestamp);
            }
        }

        $resendCooldownSeconds = $this->getResendCooldownSeconds($user, $document);

        return view('auth.verify-2fa', compact(
            'document',
            'useTotp',
            'otpRemainingSeconds',
            'resendCooldownSeconds',
            'emailSendFailed'
        ));
    }

    /**
     * Verify OTP or TOTP code and proceed with approval
     */
    public function verify(Request $request, Document $document)
    {
        if ($redirect = $this->ensureAuthorizedForDocument($document)) {
            return $redirect;
        }

        $validated = $request->validate([
            'otp' => 'required|string',
        ]);

        $user = auth()->user();
        $verifyRateKey = $this->verifyRateLimitKey($user, $document);

        if (RateLimiter::tooManyAttempts($verifyRateKey, self::OTP_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($verifyRateKey);

            return back()->withErrors([
                'otp' => __('Terlalu banyak percobaan salah. Silakan tunggu :seconds detik sebelum mencoba lagi.', ['seconds' => $seconds]),
            ]);
        }

        $inputCode = trim(str_replace([' ', '-'], '', $validated['otp']));
        $isValid = false;

        if ($user->can('use-2fa-authenticator') && $user->hasTwoFactorEnabled()) {
            // 1. Verify via TOTP Authenticator App (RFC 6238)
            if (TotpService::verifyCode($user->two_factor_secret, $inputCode)) {
                $isValid = true;
            }

            // 2. Or verify via Recovery Code
            if (!$isValid && !empty($user->two_factor_recovery_codes) && is_array($user->two_factor_recovery_codes)) {
                $recoveryCodes = $user->two_factor_recovery_codes;
                $formattedInput = strlen($inputCode) > 5
                    ? substr($inputCode, 0, 5) . '-' . substr($inputCode, 5)
                    : $inputCode;
                foreach ($recoveryCodes as $idx => $rCode) {
                    $cleanR = str_replace('-', '', $rCode);
                    if (hash_equals($cleanR, $inputCode) || hash_equals($rCode, $formattedInput)) {
                        $isValid = true;
                        unset($recoveryCodes[$idx]);
                        $user->update(['two_factor_recovery_codes' => array_values($recoveryCodes)]);
                        break;
                    }
                }
            }

            // 3. Fallback: Emergency Email OTP if user requested it
            if (!$isValid && $this->matchesStoredOtp($user, $document, $inputCode)) {
                $isValid = true;
            }
        } elseif ($this->matchesStoredOtp($user, $document, $inputCode)) {
            $isValid = true;
        }

        Log::info('2FA Verify attempt', [
            'user_id' => $user->id,
            'document_id' => $document->id,
            'valid' => $isValid,
        ]);

        if (!$isValid) {
            RateLimiter::hit($verifyRateKey, self::OTP_LOCKOUT_SECONDS);
            $remaining = RateLimiter::remaining($verifyRateKey, self::OTP_MAX_ATTEMPTS);

            Log::warning('2FA Failed: Code mismatch or expired', [
                'user_id' => $user->id,
                'document_id' => $document->id,
                'remaining_attempts' => $remaining,
            ]);

            $message = $remaining === 0
                ? __('Terlalu banyak percobaan salah. Silakan tunggu :seconds detik sebelum mencoba lagi.', ['seconds' => RateLimiter::availableIn($verifyRateKey)])
                : __('Kode verifikasi tidak valid atau sudah kadaluarsa.');

            return back()->withErrors(['otp' => $message]);
        }

        // Clear rate limits, OTP & Cache
        RateLimiter::clear($verifyRateKey);
        RateLimiter::clear($this->resendRateLimitKey($user, $document));
        $this->clearOtp($user, $document);

        // Get pending approval data from session
        $pendingApproval = session()->get("pending_approval_{$document->id}");

        if ($pendingApproval) {
            try {
                $workflowService = app(\App\Services\ApprovalWorkflowService::class);
                $workflowService->processApproval(
                    $document,
                    $user,
                    $pendingApproval['action'],
                    $pendingApproval['comment'] ?? null,
                    $pendingApproval['approved_amount'] ?? null
                );

                \App\Models\ApprovalLog::log(
                    $document,
                    $pendingApproval['action'],
                    "Dokumen di-{$pendingApproval['action']} oleh " . $user->name . ' (dengan verifikasi 2FA)'
                );

                session()->forget("pending_approval_{$document->id}");

                $message = $pendingApproval['action'] === 'approved'
                    ? __('Dokumen berhasil disetujui!')
                    : __('Dokumen berhasil ditolak.');

                return redirect()->route('approvals.index')->with('success', $message);
            } catch (\Exception $e) {
                return redirect()->route('approvals.show', $document)
                    ->with('error', __('Gagal memproses approval: ') . $e->getMessage());
            }
        }

        // Fallback: Set session flag and redirect back
        session()->put("2fa_verified_{$document->id}", true);

        return redirect()->route('approvals.show', $document)
            ->with('success', __('Verifikasi berhasil! Silakan lanjutkan approval.'));
    }

    /**
     * Resend OTP / Send Emergency Email OTP
     */
    public function resend(Request $request, Document $document)
    {
        if ($redirect = $this->ensureAuthorizedForDocument($document)) {
            return $redirect;
        }

        $user = auth()->user();
        $resendKey = $this->resendRateLimitKey($user, $document);

        if (RateLimiter::tooManyAttempts($resendKey, 1)) {
            $waitSeconds = RateLimiter::availableIn($resendKey);

            return back()->with('error', __('Tunggu :seconds detik sebelum mengirim ulang kode OTP.', ['seconds' => $waitSeconds]));
        }

        $result = $this->generateAndSendOtp($user, $document);

        if (!$result['sent']) {
            return back()->with('error', __('Gagal mengirim kode OTP ke email Anda. Periksa koneksi email atau gunakan Authenticator App.'));
        }

        return back()->with('success', __('Kode verifikasi telah dikirim ke email Anda.'));
    }

    /**
     * Ensure current authenticated user requires 2FA and is the active approver of the document.
     */
    protected function ensureAuthorizedForDocument(Document $document): ?RedirectResponse
    {
        $user = auth()->user();

        if (!self::isRequired($document)) {
            return redirect()->route('approvals.index')
                ->with('error', __('Verifikasi 2FA tidak diperlukan untuk pengguna ini.'));
        }

        if (!$user || (int) $document->current_approver_id !== (int) $user->id) {
            return redirect()->route('approvals.index')
                ->with('error', __('Anda bukan approver saat ini untuk dokumen ini atau dokumen sudah di-approve.'));
        }

        return null;
    }

    /**
     * Generate per-document OTP and send to user's email with bounded SMTP timeout.
     *
     * @return array{sent: bool, expires_at: int}
     */
    protected function generateAndSendOtp(User $user, Document $document): array
    {
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = Carbon::now();
        $expiresAt = $now->copy()->addMinutes(self::OTP_TTL_MINUTES);

        $payload = [
            'hash' => $this->hashOtp($otp),
            'expires_at' => $expiresAt->timestamp,
            'sent_at' => $now->timestamp,
        ];

        Cache::put($this->otpCacheKey($user, $document), $payload, $expiresAt);
        session()->put($this->otpSessionKey($document), $payload);

        Log::info('2FA OTP Generated', [
            'user_id' => $user->id,
            'document_id' => $document->id,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        $sent = false;
        $previousTimeout = config('mail.mailers.smtp.timeout');
        $mailerRoot = Mail::getFacadeRoot();
        $canPurgeSmtp = config('mail.default') === 'smtp' && is_object($mailerRoot) && method_exists($mailerRoot, 'purge');

        try {
            config(['mail.mailers.smtp.timeout' => self::SMTP_TIMEOUT_SECONDS]);
            if ($canPurgeSmtp) {
                $mailerRoot->purge('smtp');
            }

            Mail::send('emails.otp', [
                'user' => $user,
                'otp' => $otp,
                'document' => $document,
            ], function ($message) use ($user) {
                $message->to($user->email)
                    ->subject(__('Kode Verifikasi OTP') . ' - ConfirmMe');
            });

            $sent = true;
        } catch (\Throwable $e) {
            Log::error('Failed to send OTP email', [
                'user_id' => $user->id,
                'document_id' => $document->id,
                'error' => $e->getMessage(),
            ]);
        } finally {
            config(['mail.mailers.smtp.timeout' => $previousTimeout]);
            if ($canPurgeSmtp) {
                $mailerRoot->purge('smtp');
            }
        }

        if ($sent) {
            RateLimiter::hit($this->resendRateLimitKey($user, $document), self::OTP_RESEND_COOLDOWN_SECONDS);
        } else {
            // Do not keep an undelivered OTP locked in cache if SMTP failed
            $this->clearOtp($user, $document);
            RateLimiter::clear($this->resendRateLimitKey($user, $document));
        }

        return [
            'sent' => $sent,
            'expires_at' => $expiresAt->timestamp,
        ];
    }

    /**
     * Retrieve active non-expired per-document OTP payload from cache or session.
     *
     * @return array{hash: string, expires_at: int, sent_at: int}|null
     */
    protected function getActiveOtpPayload(User $user, Document $document): ?array
    {
        $cached = Cache::get($this->otpCacheKey($user, $document));
        $payload = $cached ?: session()->get($this->otpSessionKey($document));

        if (is_string($payload) && $payload !== '') {
            return [
                'hash' => $this->hashOtp($payload),
                'expires_at' => Carbon::now()->addMinutes(self::OTP_TTL_MINUTES)->timestamp,
                'sent_at' => Carbon::now()->timestamp,
            ];
        }

        if (!is_array($payload) || empty($payload['hash']) || empty($payload['expires_at'])) {
            return null;
        }

        if ((int) $payload['expires_at'] <= Carbon::now()->timestamp) {
            $this->clearOtp($user, $document);

            return null;
        }

        return $payload;
    }

    /**
     * Validate a user-submitted OTP code against the active per-document payload.
     */
    protected function matchesStoredOtp(User $user, Document $document, string $inputCode): bool
    {
        if ($inputCode === '' || !ctype_digit($inputCode) || strlen($inputCode) !== 6) {
            return false;
        }

        $payload = $this->getActiveOtpPayload($user, $document);
        if (!$payload) {
            return false;
        }

        return hash_equals((string) $payload['hash'], $this->hashOtp($inputCode));
    }

    /**
     * Clear OTP from cache, session, and any legacy user table columns.
     */
    protected function clearOtp(User $user, Document $document): void
    {
        Cache::forget($this->otpCacheKey($user, $document));
        session()->forget($this->otpSessionKey($document));

        DB::table('users')->where('id', $user->id)->update([
            'otp_code' => null,
            'otp_expires_at' => null,
        ]);
    }

    protected function getResendCooldownSeconds(User $user, Document $document): int
    {
        $resendKey = $this->resendRateLimitKey($user, $document);

        return RateLimiter::tooManyAttempts($resendKey, 1)
            ? max(0, (int) RateLimiter::availableIn($resendKey))
            : 0;
    }

    private function hashOtp(string $otp): string
    {
        return hash_hmac('sha256', $otp, (string) config('app.key'));
    }

    private function otpCacheKey(User $user, Document $document): string
    {
        return "2fa_otp_{$user->id}_{$document->id}";
    }

    private function otpSessionKey(Document $document): string
    {
        return "2fa_otp_state_{$document->id}";
    }

    private function verifyRateLimitKey(User $user, Document $document): string
    {
        return "2fa_verify_attempts:{$user->id}:{$document->id}";
    }

    private function resendRateLimitKey(User $user, Document $document): string
    {
        return "2fa_resend_cooldown:{$user->id}:{$document->id}";
    }

    /**
     * Check if 2FA is required for this approval dynamically
     */
    public static function isRequired(Document $document): bool
    {
        if (!feature_active('feature_2fa_otp')) {
            return false;
        }

        $user = auth()->user();
        if (!$user) {
            return false;
        }

        if (session()->has("2fa_verified_{$document->id}")) {
            return false;
        }

        // If user has permission to use 2FA and has enabled 2FA Authenticator on their account
        if ($user->can('use-2fa-authenticator') && $user->hasTwoFactorEnabled()) {
            return true;
        }

        // Dynamic Executive / Director check (Zero hardcoding)
        $roles = $user->getRoleNames()->map(fn($r) => strtolower($r));
        $hasExecutiveRole = $roles->contains(function ($role) {
            return str_contains($role, 'direktur') || str_contains($role, 'presiden') || str_contains($role, 'executive');
        });

        $positionLower = strtolower($user->position ?? '');
        $hasExecutivePosition = str_contains($positionLower, 'direktur') || str_contains($positionLower, 'presiden');

        return $hasExecutiveRole || $hasExecutivePosition;
    }
}


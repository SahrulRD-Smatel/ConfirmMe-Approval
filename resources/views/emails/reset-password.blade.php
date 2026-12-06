<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Atur Ulang Kata Sandi') }} - {{ config('app.name', 'ConfirmMe') }}</title>
</head>

<body style="margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; background-color: #f3f4f6; color: #1f2937;">
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background-color: #f3f4f6;">
        <tr>
            <td style="padding: 36px 16px;">
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="600"
                    style="max-width: 600px; width: 100%; margin: 0 auto; background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 10px; overflow: hidden;">

                    {{-- Top Accent Bar --}}
                    <tr>
                        <td style="height: 4px; background-color: #82181a; line-height: 4px; font-size: 0;">&nbsp;</td>
                    </tr>

                    {{-- Header with Brand Logo --}}
                    <tr>
                        <td style="padding: 26px 36px; border-bottom: 1px solid #e5e7eb;">
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
                                <tr>
                                    <td style="vertical-align: middle;">
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                <td style="vertical-align: middle; padding-right: 12px;">
                                                    <img src="{{ asset('images/logo.png') }}" alt="ConfirmMe Logo"
                                                        width="40" height="40"
                                                        style="display: block; border-radius: 8px; border: 1px solid #e5e7eb;">
                                                </td>
                                                <td style="vertical-align: middle;">
                                                    <h1 style="margin: 0; font-size: 20px; font-weight: 700; color: #82181a; letter-spacing: -0.01em;">
                                                        ConfirmMe
                                                    </h1>
                                                    <p style="margin: 2px 0 0; font-size: 11px; font-weight: 600; color: #6b7280; letter-spacing: 0.04em;">
                                                        PT INFO SOLUSINDO DATA UTAMA
                                                    </p>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td style="text-align: right; vertical-align: middle;">
                                        <span style="display: inline-block; padding: 5px 12px; background-color: #fef2f2; color: #82181a; border: 1px solid #fecaca; font-size: 11px; font-weight: 700; border-radius: 999px; letter-spacing: 0.04em;">
                                            {{ __('KEAMANAN AKUN') }}
                                        </span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Title & Greeting --}}
                    <tr>
                        <td style="padding: 30px 36px 12px;">
                            <h2 style="margin: 0 0 12px; font-size: 20px; font-weight: 700; color: #111827;">
                                {{ __('Atur Ulang Kata Sandi') }}
                            </h2>
                            <p style="margin: 0 0 10px; font-size: 15px; font-weight: 600; color: #374151;">
                                {{ __('Halo') }} {{ $user->name ?? $email }},
                            </p>
                            <p style="margin: 0; font-size: 14px; color: #4b5563; line-height: 1.65;">
                                {{ __('Kami menerima permintaan untuk mengatur ulang kata sandi akun ConfirmMe Anda. Silakan klik tombol di bawah ini untuk membuat kata sandi baru.') }}
                            </p>
                        </td>
                    </tr>

                    {{-- Primary Action Button --}}
                    <tr>
                        <td style="padding: 20px 36px 24px; text-align: center;">
                            <a href="{{ $resetUrl }}" target="_blank"
                                style="display: inline-block; padding: 14px 36px; font-size: 15px; font-weight: 600; color: #ffffff; text-decoration: none; background-color: #82181a; border-radius: 8px;">
                                {{ __('Atur Ulang Kata Sandi') }}
                            </a>
                        </td>
                    </tr>

                    {{-- Request Metadata Card --}}
                    <tr>
                        <td style="padding: 0 36px 20px;">
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%"
                                style="background-color: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;">
                                <tr>
                                    <td style="padding: 16px 20px;">
                                        <p style="margin: 0 0 10px; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: 0.06em;">
                                            {{ __('Detail Permintaan') }}
                                        </p>
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
                                            <tr>
                                                <td style="padding: 5px 0; font-size: 13px; color: #6b7280; width: 130px;">{{ __('Akun Email') }}</td>
                                                <td style="padding: 5px 0; font-size: 13px; color: #111827; font-weight: 600; text-align: right;">{{ $email }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 5px 0; font-size: 13px; color: #6b7280;">{{ __('Masa Berlaku') }}</td>
                                                <td style="padding: 5px 0; text-align: right;">
                                                    <span style="display: inline-block; padding: 2px 10px; background-color: #fef2f2; color: #82181a; border: 1px solid #fecaca; font-size: 12px; font-weight: 700; border-radius: 999px;">
                                                        {{ $expireMinutes }} {{ __('menit') }}
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 5px 0; font-size: 13px; color: #6b7280;">{{ __('Waktu Permintaan') }}</td>
                                                <td style="padding: 5px 0; font-size: 13px; color: #111827; font-weight: 600; text-align: right;">{{ now()->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Security Notice --}}
                    <tr>
                        <td style="padding: 0 36px 20px;">
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%"
                                style="background-color: #ffffff; border: 1px solid #e5e7eb; border-left: 4px solid #82181a; border-radius: 6px;">
                                <tr>
                                    <td style="padding: 14px 18px;">
                                        <p style="margin: 0 0 6px; font-size: 13px; font-weight: 700; color: #82181a;">
                                            {{ __('Catatan Keamanan:') }}
                                        </p>
                                        <ul style="margin: 0; padding-left: 18px; font-size: 13px; color: #4b5563; line-height: 1.6;">
                                            <li>{{ __('Tautan ini berlaku selama :minutes menit dan hanya dapat digunakan satu kali.', ['minutes' => $expireMinutes]) }}</li>
                                            <li>{{ __('Jika Anda tidak merasa meminta pengaturan ulang kata sandi, abaikan email ini. Kata sandi akun Anda tidak akan berubah.') }}</li>
                                            <li>{{ __('Demi keamanan akun, jangan bagikan atau teruskan tautan ini kepada siapa pun.') }}</li>
                                        </ul>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Fallback Copy Link --}}
                    <tr>
                        <td style="padding: 0 36px 28px;">
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%"
                                style="background-color: #f9fafb; border: 1px dashed #d1d5db; border-radius: 8px;">
                                <tr>
                                    <td style="padding: 14px 18px;">
                                        <p style="margin: 0 0 6px; font-size: 12px; color: #6b7280; line-height: 1.5;">
                                            {{ __('Jika tombol di atas tidak berfungsi, salin dan tempel tautan berikut ke browser Anda:') }}
                                        </p>
                                        <a href="{{ $resetUrl }}" target="_blank"
                                            style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 12px; color: #82181a; text-decoration: underline; word-break: break-all; line-height: 1.5;">
                                            {{ $resetUrl }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td style="padding: 20px 36px; background-color: #f9fafb; border-top: 1px solid #e5e7eb;">
                            <p style="margin: 0; font-size: 12px; color: #6b7280; line-height: 1.6;">
                                {{ __('Email ini dikirim secara otomatis oleh sistem ConfirmMe. Jangan membalas email ini.') }}
                            </p>
                            <p style="margin: 8px 0 0; font-size: 11px; color: #9ca3af;">
                                © {{ date('Y') }} PT INFO SOLUSINDO DATA UTAMA - ConfirmMe Document Approval System
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>

</html>

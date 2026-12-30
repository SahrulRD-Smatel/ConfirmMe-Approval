<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('Login') }} - {{ config('app.name', 'ConfirmMe') }}</title>

    <link rel="stylesheet"
        href="{{ asset('css/auth-login.css') }}?v={{ file_exists(public_path('css/auth-login.css')) ? filemtime(public_path('css/auth-login.css')) : 1 }}">
</head>

<body>
    <div class="container">
        {{-- Left Side - Login Form --}}
        <div class="left-side">
            <div class="login-content">
                {{-- Logo --}}
                <div class="logo-container">
                    <div class="logo-icon">
                        <img src="{{ asset('images/logo-infodata.jpg') }}" alt="Info Data Logo">
                    </div>
                    <span class="logo-text">ConfirmMe</span>
                </div>

                {{-- Welcome Text --}}
                <div class="welcome-text">
                    <h1>{{ __('Selamat Datang!') }}</h1>
                    <p>{{ __('Silakan masuk untuk melanjutkan ke dashboard Anda') }}</p>
                </div>

                {{-- Session Status --}}
                @if (session('status'))
                    <div class="success-message">
                        {{ session('status') }}
                    </div>
                @endif

                {{-- Error Messages --}}
                @if ($errors->any())
                    <div class="error-message">
                        @foreach ($errors->all() as $error)
                            {{ $error }}
                        @endforeach
                    </div>
                @endif

                {{-- Login Form --}}
                <form class="login-form" method="POST" action="{{ route('login') }}" id="loginForm">
                    @csrf

                    {{-- Email --}}
                    <div class="form-group">
                        <label for="email">{{ __('Email') }} <span>*</span></label>
                        <div class="input-wrapper">
                            <input type="email" id="email" name="email" placeholder="{{ __('nama@perusahaan.com') }}"
                                value="{{ old('email') }}" required autofocus autocomplete="username">
                            <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
                                <polyline points="22,6 12,13 2,6" />
                            </svg>
                        </div>
                    </div>

                    {{-- Password --}}
                    <div class="form-group">
                        <label for="password">{{ __('Password') }} <span>*</span></label>
                        <div class="input-wrapper">
                            <input type="password" id="password" name="password"
                                placeholder="{{ __('Masukkan password') }}" required autocomplete="current-password">
                            <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                            </svg>
                            <button type="button" id="passwordToggle" class="password-toggle"
                                aria-label="{{ __('Tampilkan password') }}" aria-pressed="false"
                                data-show-label="{{ __('Tampilkan password') }}"
                                data-hide-label="{{ __('Sembunyikan password') }}">
                                <svg id="eyeOpenIcon" width="20" height="20" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <svg id="eyeClosedIcon" class="is-hidden" width="20" height="20" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path
                                        d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                                    <line x1="1" y1="1" x2="23" y2="23" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    {{-- Options --}}
                    <div class="form-options">
                        <label class="remember-me" for="remember">
                            <input type="checkbox" name="remember" id="remember">
                            <span>{{ __('Ingat saya') }}</span>
                        </label>
                        {{-- @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}" class="forgot-password">Lupa password?</a>
                        @endif --}}
                    </div>

                    {{-- Submit Button --}}
                    <button type="submit" class="submit-btn" id="submitBtn" data-loading-text="{{ __('Memproses') }}">
                        {{ __('Masuk') }}
                    </button>
                </form>
            </div>
        </div>

        {{-- Right Side - Hero Section --}}
        <div class="right-side">
            {{-- Floating Shapes --}}
            <div class="floating-shapes">
                <div class="shape shape-1"></div>
                <div class="shape shape-2"></div>
                <div class="shape shape-3"></div>
            </div>

            <div class="hero-content">
                {{-- Illustration --}}
                <div class="hero-illustration">
                    <svg viewBox="0 0 400 300" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <defs>
                            <linearGradient id="grad1" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#82181a" stop-opacity="1" />
                                <stop offset="100%" stop-color="#a52a2a" stop-opacity="1" />
                            </linearGradient>
                            <linearGradient id="grad2" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#d4a574" stop-opacity="1" />
                                <stop offset="100%" stop-color="#f5d0c5" stop-opacity="1" />
                            </linearGradient>
                        </defs>

                        <rect x="80" y="80" width="120" height="150" rx="8" fill="#ffffff" opacity="0.9">
                            <animate attributeName="y" values="80;75;80" dur="3s" repeatCount="indefinite" />
                        </rect>
                        <rect x="95" y="100" width="90" height="6" rx="3" fill="#e5e7eb" />
                        <rect x="95" y="115" width="70" height="6" rx="3" fill="#e5e7eb" />
                        <rect x="95" y="130" width="80" height="6" rx="3" fill="#e5e7eb" />
                        <rect x="95" y="160" width="60" height="6" rx="3" fill="url(#grad1)" />

                        <circle cx="170" cy="200" r="25" fill="url(#grad1)">
                            <animate attributeName="r" values="25;28;25" dur="2s" repeatCount="indefinite" />
                        </circle>
                        <path d="M158 200 L166 208 L182 192" stroke="#ffffff" stroke-width="4" fill="none"
                            stroke-linecap="round" stroke-linejoin="round" />

                        <path d="M210 150 Q240 150 260 120" stroke="url(#grad2)" stroke-width="3" fill="none"
                            stroke-dasharray="8,4">
                            <animate attributeName="stroke-dashoffset" values="0;-24" dur="1s"
                                repeatCount="indefinite" />
                        </path>

                        <rect x="260" y="60" width="80" height="100" rx="6" fill="#ffffff" opacity="0.85">
                            <animate attributeName="y" values="60;55;60" dur="2.5s" repeatCount="indefinite" />
                        </rect>
                        <rect x="272" y="75" width="56" height="4" rx="2" fill="#d1d5db" />
                        <rect x="272" y="85" width="40" height="4" rx="2" fill="#d1d5db" />
                        <circle cx="295" cy="120" r="18" fill="url(#grad2)" opacity="0.8" />
                        <path d="M288 120 L293 125 L305 113" stroke="#ffffff" stroke-width="3" fill="none"
                            stroke-linecap="round" />

                        <circle cx="320" cy="200" r="20" fill="url(#grad1)" opacity="0.9">
                            <animate attributeName="opacity" values="0.9;1;0.9" dur="2s" repeatCount="indefinite" />
                        </circle>
                        <circle cx="320" cy="195" r="6" fill="#ffffff" />
                        <path d="M310 210 Q320 200 330 210" stroke="#ffffff" stroke-width="3" fill="none" />

                        <circle cx="60" cy="180" r="16" fill="url(#grad2)" opacity="0.8">
                            <animate attributeName="opacity" values="0.8;1;0.8" dur="1.8s" repeatCount="indefinite" />
                        </circle>
                        <circle cx="60" cy="176" r="5" fill="#ffffff" />
                        <path d="M52 186 Q60 178 68 186" stroke="#ffffff" stroke-width="2" fill="none" />

                        <line x1="76" y1="180" x2="80" y2="155" stroke="url(#grad2)" stroke-width="2" opacity="0.5"
                            stroke-dasharray="4,4">
                            <animate attributeName="stroke-dashoffset" values="0;-16" dur="1.5s"
                                repeatCount="indefinite" />
                        </line>
                        <line x1="300" y1="200" x2="260" y2="160" stroke="url(#grad1)" stroke-width="2" opacity="0.5"
                            stroke-dasharray="4,4">
                            <animate attributeName="stroke-dashoffset" values="0;-16" dur="1.5s"
                                repeatCount="indefinite" />
                        </line>
                    </svg>
                </div>

                {{-- Hero Text --}}
                <div class="hero-text">
                    <h2>Document Approval System</h2>
                    <p>{{ __('Kelola persetujuan dokumen dengan') }} <span class="highlight">{{ __('Mudah') }}</span>,
                        <span class="highlight">{{ __('Transparan') }}</span>, {{ __('dan') }} <span
                            class="highlight">{{ __('Profesional') }}</span></p>
                </div>

                {{-- Features --}}
                <div class="features">
                    <div class="feature-badge">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z" />
                        </svg>
                        <span>Multi-Level Approval</span>
                    </div>
                    <div class="feature-badge">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z" />
                        </svg>
                        <span>Real-time Tracking</span>
                    </div>
                    <div class="feature-badge">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z" />
                        </svg>
                        <span>Secure & Verified</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/auth-login.js') }}" defer></script>
</body>

</html>
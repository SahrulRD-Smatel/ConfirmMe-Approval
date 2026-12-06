<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * Append baseline HTTP security headers to every application response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!headers_sent()) {
            header_remove('X-Powered-By');
        }

        $response = $next($request);

        $response->headers->remove('X-Powered-By');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(self), camera=(), microphone=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->set('X-DNS-Prefetch-Control', 'off');
        $response->headers->set('X-XSS-Protection', '0');

        if (!$this->isLocalViteHotRequest($request)) {
            $response->headers->set('Content-Security-Policy', $this->buildContentSecurityPolicy($request, $response));
        }

        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains; preload'
            );
        }

        return $response;
    }

    /**
     * Build a strict CSP on standalone auth landing pages and a compatible policy elsewhere.
     */
    private function buildContentSecurityPolicy(Request $request, Response $response): string
    {
        if ($request->is('/', 'login') && $response->getStatusCode() < 400) {
            $directives = [
                "default-src 'self'",
                "script-src 'self'",
                "style-src 'self'",
                "font-src 'self'",
                "img-src 'self' data:",
                "connect-src 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
                "base-uri 'self'",
                "object-src 'none'",
            ];
        } else {
            // Authenticated, error, and verification views rely on Alpine/SweetAlert/Chart.js
            $directives = [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
                "style-src 'self' 'unsafe-inline' https://fonts.bunny.net https://fonts.googleapis.com",
                "font-src 'self' data: https://fonts.bunny.net https://fonts.gstatic.com",
                "img-src 'self' data: blob: https://flagcdn.com https://ui-avatars.com",
                "connect-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
                "form-action 'self'",
                "frame-ancestors 'self'",
                "base-uri 'self'",
                "object-src 'none'",
            ];
        }

        if ($request->isSecure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    /**
     * Skip CSP during local Vite HMR development (e.g. [::1]:5173, which Chromium rejects in CSP host-source).
     */
    private function isLocalViteHotRequest(Request $request): bool
    {
        if (!is_file(public_path('hot'))) {
            return false;
        }

        $host = strtolower($request->getHost());
        $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);

        return app()->isLocal() || $isLocalHost;
    }
}

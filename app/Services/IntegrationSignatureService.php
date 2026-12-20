<?php

namespace App\Services;

class IntegrationSignatureService
{
    /**
     * Build canonical payload string signed with HMAC-SHA256.
     *
     * Format:
     *   {unix_timestamp}\n{UPPER_METHOD}\n{normalized_path_without_query}\n{raw_body}
     */
    public function canonicalString(string $timestamp, string $method, string $path, string $rawBody): string
    {
        $normalizedPath = '/' . ltrim(parse_url($path, PHP_URL_PATH) ?: $path, '/');

        return $timestamp . "\n" . strtoupper($method) . "\n" . $normalizedPath . "\n" . $rawBody;
    }

    /**
     * Generate lowercase hex HMAC-SHA256 signature.
     */
    public function sign(
        string $timestamp,
        string $method,
        string $path,
        string $rawBody,
        ?string $secret = null
    ): string {
        $key = $secret ?? (string) config('services.enterprise_integration.hmac_secret', '');

        return hash_hmac('sha256', $this->canonicalString($timestamp, $method, $path, $rawBody), $key);
    }

    /**
     * Verify HMAC-SHA256 signature using constant-time comparison.
     */
    public function verifySignature(
        ?string $providedSignature,
        string $timestamp,
        string $method,
        string $path,
        string $rawBody,
        ?string $secret = null
    ): bool {
        $key = $secret ?? (string) config('services.enterprise_integration.hmac_secret', '');
        if ($key === '' || $providedSignature === null || trim($providedSignature) === '') {
            return false;
        }

        $candidate = trim($providedSignature);
        if (str_starts_with(strtolower($candidate), 'sha256=')) {
            $candidate = substr($candidate, 7);
        }

        $expected = $this->sign($timestamp, $method, $path, $rawBody, $key);

        return hash_equals($expected, strtolower($candidate));
    }

    /**
     * Verify anti-replay Unix timestamp is within allowed clock skew (default 300 seconds).
     */
    public function isTimestampValid(?string $timestamp, ?int $now = null, ?int $maxSkewSeconds = null): bool
    {
        if ($timestamp === null || !ctype_digit(trim($timestamp))) {
            return false;
        }

        $skew = $maxSkewSeconds ?? (int) config('services.enterprise_integration.max_clock_skew_seconds', 300);
        if ($skew < 1) {
            $skew = 300;
        }

        $current = $now ?? time();
        $sent = (int) trim($timestamp);

        return abs($current - $sent) <= $skew;
    }

    /**
     * Verify Bearer service token using constant-time comparison.
     */
    public function verifyBearerToken(?string $authorizationHeader, ?string $expectedToken = null): bool
    {
        $expected = $expectedToken ?? (string) config('services.enterprise_integration.service_token', '');
        if ($expected === '' || $authorizationHeader === null) {
            return false;
        }

        if (!preg_match('/^\s*Bearer\s+(.+)\s*$/i', $authorizationHeader, $matches)) {
            return false;
        }

        $provided = trim($matches[1]);
        if ($provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    /**
     * Build signed outbound HTTP headers for Laravel -> .NET 11 calls.
     *
     * @return array<string, string>
     */
    public function buildOutboundHeaders(
        string $method,
        string $path,
        string $rawBody,
        string $correlationId,
        ?string $idempotencyKey = null,
        ?string $timestamp = null
    ): array {
        $ts = $timestamp ?? (string) time();
        $serviceToken = (string) config('services.enterprise_integration.service_token', '');

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Timestamp' => $ts,
            'X-Signature-HMAC-SHA256' => $this->sign($ts, $method, $path, $rawBody),
            'X-Correlation-Id' => $correlationId,
        ];

        if ($serviceToken !== '') {
            $headers['Authorization'] = 'Bearer ' . $serviceToken;
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return $headers;
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\IntegrationSignatureService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class VerifyIntegrationSignature
{
    public function __construct(
        private readonly IntegrationSignatureService $signatureService
    ) {
    }

    /**
     * Authenticate inbound server-to-server calls from the .NET 11 enterprise API.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = trim((string) $request->headers->get('X-Correlation-Id', ''));
        if ($correlationId === '') {
            $correlationId = (string) Str::uuid();
        } else {
            $correlationId = mb_substr($correlationId, 0, 100, 'UTF-8');
        }
        $request->headers->set('X-Correlation-Id', $correlationId);

        $serviceToken = (string) config('services.enterprise_integration.service_token', '');
        $hmacSecret = (string) config('services.enterprise_integration.hmac_secret', '');

        if ($serviceToken === '' || $hmacSecret === '') {
            return response()->json([
                'ok' => false,
                'error' => 'integration_not_configured',
                'message' => 'Enterprise integration credentials are not configured.',
                'correlation_id' => $correlationId,
            ], 503)->header('X-Correlation-Id', $correlationId);
        }

        if (!$this->signatureService->verifyBearerToken($request->headers->get('Authorization'), $serviceToken)) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid_bearer_token',
                'message' => 'Invalid or missing Bearer service token.',
                'correlation_id' => $correlationId,
            ], 401)->header('X-Correlation-Id', $correlationId);
        }

        $timestamp = $request->headers->get('X-Timestamp');
        if (!$this->signatureService->isTimestampValid($timestamp)) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid_timestamp',
                'message' => 'Missing or expired X-Timestamp header (max clock skew exceeded).',
                'correlation_id' => $correlationId,
            ], 401)->header('X-Correlation-Id', $correlationId);
        }

        $signature = $request->headers->get('X-Signature-HMAC-SHA256');
        $rawBody = (string) $request->getContent();
        $path = $request->getPathInfo();

        if (!$this->signatureService->verifySignature($signature, (string) $timestamp, $request->method(), $path, $rawBody, $hmacSecret)) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid_signature',
                'message' => 'Invalid X-Signature-HMAC-SHA256 signature.',
                'correlation_id' => $correlationId,
            ], 401)->header('X-Correlation-Id', $correlationId);
        }

        $response = $next($request);
        $response->headers->set('X-Correlation-Id', $correlationId);

        return $response;
    }
}

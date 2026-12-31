<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyWebhookSignature
{
    /**
     * Handle an incoming webhook request with HMAC SHA-256 and Secret verification.
     *
     * Supports:
     * 1. Direct Secret header: X-Webhook-Secret === secret
     * 2. HMAC SHA-256 signature header: X-Hub-Signature-256 or X-Webhook-Signature
     *    hash_equals(hash_hmac('sha256', rawContent, secret), signature)
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $expectedSecret = (string) config('professionals.webhook_secret', env('SCRAPING_WEBHOOK_SECRET', ''));

        if (empty($expectedSecret)) {
            if (app()->environment('production')) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Webhook security secret is not configured on server.',
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }
            return $next($request);
        }

        $providedSecret = $request->header('X-Webhook-Secret') ?? $request->header('x-webhook-secret');
        $signature = $request->header('X-Hub-Signature-256') ?? $request->header('X-Webhook-Signature');

        // Mode 1: HMAC SHA-256 validation if signature header provided
        if (!empty($signature)) {
            $rawContent = $request->getContent();
            $computedHmac = hash_hmac('sha256', $rawContent, $expectedSecret);
            $cleanSignature = str_starts_with((string) $signature, 'sha256=')
                ? substr((string) $signature, 7)
                : (string) $signature;

            if (hash_equals($computedHmac, $cleanSignature)) {
                return $next($request);
            }
        }

        // Mode 2: Direct secret token header validation
        if (!empty($providedSecret) && hash_equals($expectedSecret, (string) $providedSecret)) {
            return $next($request);
        }

        return new JsonResponse([
            'success' => false,
            'error' => 'Unauthorized. Invalid or missing webhook HMAC signature / secret header.',
        ], Response::HTTP_UNAUTHORIZED);
    }
}

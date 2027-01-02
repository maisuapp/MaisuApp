<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateWebhookSecret
{
    /**
     * Handle an incoming request.
     *
     * Validates that the client provides a matching secret in the X-Webhook-Secret header.
     * Uses hash_equals to prevent timing attacks.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $expectedSecret = (string) config('services.scraping_webhook.secret', env('SCRAPING_WEBHOOK_SECRET'));

        // If no secret configured on server, reject by default in production to protect endpoints
        if (empty($expectedSecret)) {
            if (app()->environment('production')) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Webhook service is not configured with an active security secret.',
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }
            // Allow in local/testing with fallback warning header if explicitly allowed
            return $next($request);
        }

        $providedSecret = $request->header('X-Webhook-Secret') ?? $request->header('x-webhook-secret');

        if (empty($providedSecret) || !hash_equals($expectedSecret, (string) $providedSecret)) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Unauthorized. Invalid or missing X-Webhook-Secret header.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}

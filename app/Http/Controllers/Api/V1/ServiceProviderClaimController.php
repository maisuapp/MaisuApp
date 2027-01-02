<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProviderAuditLog;
use App\Models\ServiceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

class ServiceProviderClaimController extends Controller
{
    public function __construct()
    {
        $this->middleware('throttle:5,1')->only(['claim', 'verifyClaim']);
    }

    private const CACHE_PREFIX = 'provider_claim_code_';
    private const CODE_TTL_MINUTES = 15;

    /**
     * Initiate claim process for a scraped service provider profile.
     * Generates a 6-digit verification code, sends it to contact_email and stores in Cache/Redis.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function claim(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. You must be logged in to claim a profile.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $provider = ServiceProvider::find($id);
        if (!$provider) {
            return response()->json([
                'success' => false,
                'message' => 'Service provider profile not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($provider->claim_status === 'claimed') {
            return response()->json([
                'success' => false,
                'message' => 'This business profile has already been claimed and verified by its owner.',
            ], Response::HTTP_CONFLICT);
        }

        if (empty($provider->contact_email)) {
            return response()->json([
                'success' => false,
                'message' => 'This profile does not have a registered contact email for automatic verification. Please contact support.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Generate 6-digit random verification code
        $code = (string) random_int(100000, 999999);
        $cacheKey = self::CACHE_PREFIX . $provider->id;

        // Store verification code in Redis / Cache for 15 minutes
        Cache::put($cacheKey, [
            'code' => $code,
            'user_id' => $user->id,
        ], now()->addMinutes(self::CODE_TTL_MINUTES));

        // Attempt dispatching email (or log if mail server pending setup)
        try {
            Mail::raw("Seu código de verificação para reivindicar o perfil da sua empresa no MaisuApp é: {$code}. Válido por 15 minutos.", function ($message) use ($provider) {
                $message->to($provider->contact_email)
                    ->subject('[MaisuApp] Código de Verificação - Reivindicação de Perfil');
            });
        } catch (\Throwable $e) {
            Cache::forget($cacheKey);
            Log::warning('Could not dispatch provider claim verification email.', ['provider_id' => $provider->id]);
            return response()->json([
                'success' => false,
                'message' => 'Não foi possível enviar o código de verificação. Tente novamente mais tarde.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            Cache::forget($cacheKey);
            return response()->json([
                'success' => false,
                'message' => 'O envio de e-mail ainda não está configurado neste ambiente.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        Log::info("Claim code generated for provider #{$provider->id} (User #{$user->id})");

        return response()->json([
            'success' => true,
            'message' => 'Verification code sent to the registered business email.',
            'data' => [
                'provider_id' => $provider->id,
                'business_name' => $provider->business_name,
                'masked_email' => $this->maskEmail($provider->contact_email),
                'expires_in_minutes' => self::CODE_TTL_MINUTES,
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Confirm claim with the 6-digit code.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function verifyClaim(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $provider = ServiceProvider::find($id);
        if (!$provider) {
            return response()->json(['success' => false, 'message' => 'Service provider not found.'], Response::HTTP_NOT_FOUND);
        }

        if ($provider->claim_status === 'claimed') {
            return response()->json(['success' => false, 'message' => 'Profile is already claimed.'], Response::HTTP_CONFLICT);
        }

        $cacheKey = self::CACHE_PREFIX . $provider->id;
        $stored = Cache::get($cacheKey);

        if (!$stored || (int) ($stored['user_id'] ?? 0) !== (int) $user->id || !hash_equals((string) $stored['code'], (string) $request->input('code'))) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired verification code.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $beforeState = $provider->toArray();

        // Update profile ownership and verification level
        $provider->user_id = $user->id;
        $provider->claim_status = 'claimed';
        // Email ownership proves control of the contact channel, not government identity.
        $provider->verification_level = 'verified_social';
        $provider->save();

        // APPI Compliance Audit Trail
        ProviderAuditLog::record(
            $provider->id,
            'claimed',
            $beforeState,
            $provider->fresh()->toArray(),
            'user'
        );

        // Invalidate verification token
        Cache::forget($cacheKey);

        Log::info("Provider #{$provider->id} successfully claimed by User #{$user->id}");

        return response()->json([
            'success' => true,
            'message' => 'E-mail de contato confirmado. O perfil foi reivindicado; a verificação de identidade e credenciais ainda depende de revisão manual.',
            'data' => $provider->fresh(),
        ], Response::HTTP_OK);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return '***@***.com';
        }
        $name = $parts[0];
        $domain = $parts[1];
        $maskedName = substr($name, 0, 2) . str_repeat('*', max(3, strlen($name) - 2));
        return "{$maskedName}@{$domain}";
    }
}

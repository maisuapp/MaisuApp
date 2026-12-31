<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ServiceProvider;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReputationGate
{
    /**
     * Handle incoming proposal / job actions.
     * Enforces Reputation Escrow throttling: providers in cooling period receive
     * a 0.5x visibility multiplier and a cooling period notice.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        if ($user) {
            $provider = ServiceProvider::where('user_id', $user->id)->first();

            if ($provider && $provider->cooling_period_until && $provider->cooling_period_until->isFuture()) {
                // Attach throttle metadata to the request
                $request->attributes->set('visibility_multiplier', 0.5);
                $request->attributes->set('in_cooling_period', true);
                $request->attributes->set('cooling_period_until', $provider->cooling_period_until->toIso8601String());

                $response = $next($request);

                // If response is JSON, append cooling period transparency warning
                if ($response instanceof JsonResponse) {
                    $original = $response->getData(true);
                    if (is_array($original)) {
                        $original['trust_warning'] = [
                            'in_cooling_period' => true,
                            'visibility_multiplier' => 0.5,
                            'cooling_period_until' => $provider->cooling_period_until->toIso8601String(),
                            'message' => 'Seu perfil está em período de refrigeração devido ao score de reputação atual. Sua visibilidade em novas buscas e propostas está temporariamente reduzida.',
                        ];
                        $response->setData($original);
                    }
                }

                return $response;
            }
        }

        $request->attributes->set('visibility_multiplier', 1.0);
        $request->attributes->set('in_cooling_period', false);

        return $next($request);
    }
}

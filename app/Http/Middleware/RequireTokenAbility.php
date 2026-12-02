<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route au jeton : `api.ability:quotes:write`. Exige la capacité sur le jeton,
 * puis la permission métier que `config('api_tokens.abilities')` lui associe,
 * vérifiée sur le propriétaire du jeton.
 *
 * Compatibilité : un jeton « * » (tous ceux créés avant les capacités) garde, sur
 * une route `legacy`, le comportement d'avant — permission non vérifiée. Il reste
 * soumis à la permission partout ailleurs, comme tout jeton restreint. Une route
 * récente qui partage la capacité d'une route historique pose `,strict`
 * (`api.ability:clients:read,strict`) : la permission vaut alors pour tous.
 */
class RequireTokenAbility
{
    public function handle(Request $request, Closure $next, string $ability, ?string $mode = null): Response
    {
        $refusal = self::refusal($request->user(), $ability, $mode === 'strict');
        abort_if($refusal !== null, 403, $refusal);

        return $next($request);
    }

    /** Même règle que le middleware, pour un FormRequest::authorize(). */
    public static function allows($user, string $ability): bool
    {
        return self::refusal($user, $ability) === null;
    }

    /** Message du refus, null si l'appel est permis. */
    private static function refusal($user, string $ability, bool $strict = false): ?string
    {
        $definition = config("api_tokens.abilities.$ability");
        abort_if($definition === null, 500, "Unknown API ability: $ability");

        if (! $user?->tokenCan($ability)) {
            return __('api_tokens.errors.ability', ['ability' => $ability]);
        }

        $permission = $definition['permission'] ?? null;
        $legacy = ! $strict && ($definition['legacy'] ?? false);
        if ($permission !== null && ! $user->can($permission) && ! ($legacy && self::hasWildcardToken($user))) {
            return __('api_tokens.errors.permission', ['permission' => $permission]);
        }

        return null;
    }

    /**
     * Jeton d'avant les capacités : abilities = ["*"]. Une session (TransientToken,
     * qui répond oui à toute capacité) n'en est pas un.
     */
    public static function hasWildcardToken($user): bool
    {
        $token = $user->currentAccessToken();

        return $token !== null && ! $token instanceof TransientToken && $user->tokenCan('*');
    }
}

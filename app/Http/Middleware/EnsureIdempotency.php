<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-tête `Idempotency-Key` d'un POST de l'API : un appel renvoyé avec la même clé
 * (réseau coupé, double clic, réessai automatique) reçoit la réponse du premier, sans
 * rien recréer. Clé propre à chaque jeton, gardée `ttl` heures ; seules les réponses
 * 2xx sont gardées (une erreur se corrige et se renvoie avec la même clé).
 *
 * Même clé, autre contenu → 422 ; même clé pendant que la première requête tourne → 409.
 * Sans en-tête : rien ne change.
 */
class EnsureIdempotency
{
    private const TTL_HOURS = 24;

    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key'));
        if ($key === '') {
            return $next($request);
        }

        $token = $request->user()?->currentAccessToken();
        $scope = $token instanceof PersonalAccessToken ? 'token:' . $token->getKey() : 'user:' . $request->user()?->getKey();
        $cacheKey = 'api-idempotency:' . sha1($scope . '|' . $request->method() . '|' . $request->path() . '|' . $key);
        $fingerprint = sha1($request->getContent());

        if ($replay = $this->replay($cacheKey, $fingerprint)) {
            return $replay;
        }

        $lock = Cache::lock($cacheKey . ':lock', 120);
        if (! $lock->get()) {
            return response()->json(['message' => __('api_quotes.idempotency_busy')], 409);
        }

        try {
            if ($replay = $this->replay($cacheKey, $fingerprint)) {
                return $replay;
            }

            $response = $next($request);

            if ($response->isSuccessful()) {
                Cache::put($cacheKey, [
                    'fingerprint'  => $fingerprint,
                    'status'       => $response->getStatusCode(),
                    'content_type' => $response->headers->get('Content-Type'),
                    'body'         => $response->getContent(),
                ], now()->addHours(self::TTL_HOURS));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function replay(string $cacheKey, string $fingerprint): ?Response
    {
        $stored = Cache::get($cacheKey);
        if (! is_array($stored)) {
            return null;
        }

        if ($stored['fingerprint'] !== $fingerprint) {
            return response()->json(['message' => __('api_quotes.idempotency_reused')], 422);
        }

        return response($stored['body'], $stored['status'], array_filter([
            'Content-Type'        => $stored['content_type'],
            'Idempotent-Replayed' => 'true',
        ]));
    }
}

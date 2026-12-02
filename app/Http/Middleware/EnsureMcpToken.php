<?php

namespace App\Http\Middleware;

use App\Services\Mcp\McpCallLogger;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Connecteur MCP : un vrai jeton Sanctum portant **littéralement** la capacité
 * `mcp:read`. Un jeton « * » (qui répond oui à tokenCan()) et une session de
 * navigateur (TransientToken) sont refusés : l'accès d'un agent IA aux données
 * doit avoir été donné exprès, jeton par jeton. Refus journalisés.
 */
class EnsureMcpToken
{
    public const ABILITY = 'mcp:read';

    public function __construct(private readonly McpCallLogger $logger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || ! in_array(self::ABILITY, (array) $token->abilities, true)) {
            $message = __('api_tokens.errors.ability', ['ability' => self::ABILITY]);
            $this->logger->record($request, 'denied', error: $message);

            return response()->json(['message' => $message], 403);
        }

        return $next($request);
    }
}

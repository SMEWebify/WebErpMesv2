<?php

namespace App\Services\Mcp;

use App\Models\Admin\McpCall;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Journal du connecteur MCP (`mcp_calls`). Ne lève jamais : un journal en panne
 * ne doit pas faire échouer la lecture.
 */
class McpCallLogger
{
    public function record(
        Request $request,
        string $status,
        ?string $tool = null,
        ?array $arguments = null,
        ?int $rows = null,
        ?int $durationMs = null,
        ?string $error = null,
    ): void {
        try {
            $user = $request->user();
            $token = $user?->currentAccessToken();

            McpCall::create([
                'personal_access_token_id' => $token instanceof PersonalAccessToken ? $token->getKey() : null,
                'user_id'     => $user?->getKey(),
                'method'      => self::method($request),
                'tool'        => $tool,
                'arguments'   => $arguments === null ? null : self::truncate($arguments),
                'rows'        => $rows,
                'duration_ms' => $durationMs,
                'status'      => $status,
                'error'       => $error === null ? null : Str::limit($error, 250),
                'ip'          => $request->ip(),
                'created_at'  => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('[MCP] Journal non écrit', ['error' => $e->getMessage()]);
        }
    }

    /** Méthode JSON-RPC du corps (`tools/call`…), null si illisible. */
    public static function method(Request $request): ?string
    {
        $body = json_decode((string) $request->getContent(), true);
        $method = is_array($body) ? ($body['method'] ?? null) : null;

        return is_string($method) ? Str::limit($method, 60, '') : null;
    }

    private static function truncate(array $arguments): string
    {
        $json = json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        return Str::limit($json, (int) config('mcp_erp.log_arguments_max', 2000), '…');
    }
}

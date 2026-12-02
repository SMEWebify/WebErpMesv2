<?php

namespace App\Mcp\Tools;

use App\Services\AI\Tools\ERPToolRegistry;
use App\Services\Mcp\McpCallLogger;
use App\Services\Mcp\McpDataProfile;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * Un outil de l'assistant ERP (ERPToolRegistry) exposé tel quel en MCP : nom,
 * description et `input_schema` repris de sa définition, exécution par
 * ERPToolRegistry::dispatch() — le contrôle de permission qui fait foi.
 * Résultat passé par le profil de données MCP, appel journalisé.
 */
class RegistryTool extends Tool
{
    /**
     * @param  array{name: string, description?: string, input_schema?: array}  $definition
     */
    public function __construct(private readonly array $definition) {}

    public function name(): string
    {
        return $this->definition['name'];
    }

    public function title(): string
    {
        return $this->definition['name'];
    }

    public function description(): string
    {
        return (string) ($this->definition['description'] ?? '');
    }

    public function toArray(): array
    {
        $schema = $this->definition['input_schema'] ?? ['type' => 'object'];
        // Objet JSON même vide : un client MCP refuse `"properties": []`.
        $schema['properties'] = (object) ($schema['properties'] ?? []);
        if (empty($schema['required'])) {
            unset($schema['required']);
        }

        return [
            'name'        => $this->name(),
            'title'       => $this->title(),
            'description' => $this->description(),
            'inputSchema' => $schema,
            'annotations' => [
                'title'           => $this->title(),
                'readOnlyHint'    => true,
                'destructiveHint' => false,
                'idempotentHint'  => true,
                'openWorldHint'   => false,
            ],
        ];
    }

    public function handle(Request $request, ERPToolRegistry $registry, McpDataProfile $profile, McpCallLogger $logger): Response
    {
        $arguments = $request->all();
        $started = hrtime(true);

        try {
            $result = $profile->apply($registry->dispatch($this->name(), $arguments));
        } catch (Throwable $e) {
            Log::error('[MCP] Échec d\'un outil', ['tool' => $this->name(), 'error' => $e->getMessage()]);
            $logger->record(request(), 'error', $this->name(), $arguments,
                durationMs: self::elapsed($started), error: $e->getMessage());

            return Response::error('Erreur interne de l\'ERP : la requête n\'a pas pu être exécutée.');
        }

        $error = isset($result['error']) && is_string($result['error']) ? $result['error'] : null;
        $logger->record(request(), $error === null ? 'ok' : 'error', $this->name(), $arguments,
            rows: isset($result['count']) && is_numeric($result['count']) ? (int) $result['count'] : null,
            durationMs: self::elapsed($started),
            error: $error);

        if ($error !== null) {
            return Response::error(trim($error . ' ' . ($result['hint'] ?? '')));
        }

        return Response::json($result);
    }

    private static function elapsed(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}

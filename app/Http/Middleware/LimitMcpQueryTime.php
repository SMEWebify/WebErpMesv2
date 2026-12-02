<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Durée maximale des requêtes SQL d'un appel MCP (`mcp_erp.query_timeout_ms`) :
 * un agent qui enchaîne des agrégats ne doit pas occuper la base de l'instance.
 * MySQL : max_execution_time (SELECT seulement, en ms) ; MariaDB :
 * max_statement_time (en s). Rien sur un autre moteur. La connexion n'est pas
 * persistante : le réglage s'arrête avec la requête HTTP.
 */
class LimitMcpQueryTime
{
    public function handle(Request $request, Closure $next): Response
    {
        $ms = (int) config('mcp_erp.query_timeout_ms', 0);

        if ($ms > 0 && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            try {
                $pdo = DB::connection()->getPdo();
                $mariadb = str_contains(strtolower((string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION)), 'mariadb');
                $mariadb
                    ? DB::statement('SET SESSION max_statement_time = ' . round($ms / 1000, 3))
                    : DB::statement('SET SESSION max_execution_time = ' . $ms);
            } catch (Throwable $e) {
                Log::warning('[MCP] Délai SQL non posé', ['error' => $e->getMessage()]);
            }
        }

        return $next($request);
    }
}

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Connecteur MCP de l'ERP (lecture seule)
    |--------------------------------------------------------------------------
    |
    | Endpoint `/mcp/erp` (routes/ai.php, hors groupe de langue) : Claude Desktop,
    | Claude Code ou un autre client MCP interroge l'ERP avec les outils de
    | l'assistant interne (ERPToolRegistry), avec les droits du propriétaire du
    | jeton. Le jeton doit porter la capacité `mcp:read` explicitement : un jeton
    | « * » est refusé. Voir docs/mcp.md.
    |
    */

    // Faux : la route n'existe pas (404).
    'enabled' => env('MCP_ERP_ENABLED', true),

    // Appels par minute et par jeton (le VPS de démo a 2 vCPU).
    'rate_per_minute' => (int) env('MCP_RATE_PER_MINUTE', 30),

    // Durée maximale d'une requête SQL pendant un appel MCP (MySQL / MariaDB), en ms.
    'query_timeout_ms' => (int) env('MCP_QUERY_TIMEOUT_MS', 5000),

    // Paramètres d'appel gardés dans le journal `mcp_calls`, en caractères.
    'log_arguments_max' => 2000,

    // Durée de conservation du journal `mcp_calls` (rgpd:purge), en jours.
    'log_retention_days' => 365,
];

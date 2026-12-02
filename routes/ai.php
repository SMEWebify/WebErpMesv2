<?php

use App\Mcp\Servers\ErpReadServer;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| Serveurs MCP (laravel/mcp)
|--------------------------------------------------------------------------
|
| Chargé par le paquet, hors du groupe `web` et du préfixe de langue mcamara :
| l'adresse est la même quelle que soit la langue. Voir docs/mcp.md.
|
*/

if (config('mcp_erp.enabled')) {
    Mcp::web('/mcp/erp', ErpReadServer::class)
        ->middleware(['auth:sanctum', 'mcp.token', 'api.ability:mcp:read', 'throttle:mcp', 'mcp.query-timeout'])
        ->name('mcp.erp');
}

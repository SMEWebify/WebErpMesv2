<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\RegistryTool;
use App\Services\AI\Tools\ERPToolRegistry;
use Laravel\Mcp\Server;

/**
 * Connecteur MCP de l'ERP, lecture seule (`/mcp/erp`, routes/ai.php).
 *
 * Les outils sont ceux de l'assistant interne, construits à chaque requête
 * depuis ERPToolRegistry::definitions() : seuls ceux que le propriétaire du
 * jeton a le droit d'utiliser sont proposés (tools/list), et un outil ajouté
 * au registre est exposé sans autre code.
 */
class ErpReadServer extends Server
{
    protected string $name = 'Nest2Prod ERP';

    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
        Connecteur en lecture seule de l'ERP / MES de l'entreprise (devis, commandes,
        factures, achats, stock, journal du jour). Les données sont celles que
        l'utilisateur du jeton voit dans l'ERP, avec ses droits. Aucun outil ne modifie
        quoi que ce soit. Les montants sont en euros HT sauf mention contraire.
        Pour une question d'analyse (totaux, regroupements, périodes), utiliser l'outil
        `query` ; pour retrouver un document précis, les outils `search_*`.
    MARKDOWN;

    protected function boot(): void
    {
        $this->tools = array_map(
            fn (array $definition) => new RegistryTool($definition),
            app(ERPToolRegistry::class)->definitions(),
        );
    }
}

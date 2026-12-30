<?php

namespace App\Services\Planning;

use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;

/**
 * Droit exigé pour lire ou modifier une gamme (écran TaskManagePage, préfixe
 * `task`) : celui du document auquel elle appartient. Sans lui, tout rôle
 * modifiait la gamme, les quantités et les prix de n'importe quelle ligne de
 * devis ou de commande par l'URL.
 *
 * Le type annoncé dans l'URL (`id_type`) ne suffit pas : la tâche ou le
 * sous-ensemble visé est remonté jusqu'à sa ligne (les niveaux inférieurs d'un
 * sous-ensemble ne portent que `sub_assembly_id`), comme ProductCatalogAccess
 * pour l'écriture de la base article.
 */
class RoutingAccess
{
    /** Garde-fou contre une boucle dans les sous-ensembles. */
    private const MAX_DEPTH = 50;

    /** Type de gamme → droit (syntaxe du middleware permission:). */
    public const PERMISSIONS = [
        'quote_lines_id'        => 'quotes-menu',
        'order_lines_id'        => 'orders-menu',
        'products_id'           => 'products-menu',
        // Trames de nomenclature (Méthodes → Nomenclatures standard).
        'nomenclature_lines_id' => 'methods-menu',
    ];

    /** Type inconnu ou sous-ensemble introuvable : l'un des modules qui ont une gamme. */
    private const ANY = 'quotes-menu|orders-menu|products-menu';

    /**
     * Droit du contexte de l'URL : type + ligne (une ligne de sous-ensemble est
     * remontée jusqu'à son document).
     */
    public static function forContext(string $idType, string|int|null $idLine): string
    {
        if ($idType === 'sub_assembly_id') {
            return self::forSubAssembly($idLine !== null ? SubAssembly::find($idLine) : null);
        }

        return self::PERMISSIONS[$idType] ?? self::ANY;
    }

    public static function forTask(?Task $task): ?string
    {
        if ($task === null) {
            return null;
        }

        return match (true) {
            (bool) $task->quote_lines_id  => self::PERMISSIONS['quote_lines_id'],
            (bool) $task->order_lines_id  => self::PERMISSIONS['order_lines_id'],
            (bool) $task->products_id     => self::PERMISSIONS['products_id'],
            (bool) $task->sub_assembly_id => self::forSubAssembly(SubAssembly::find($task->sub_assembly_id)),
            default                       => self::ANY,
        };
    }

    public static function forSubAssembly(?SubAssembly $subAssembly): string
    {
        $depth = 0;

        while ($subAssembly !== null && $depth++ < self::MAX_DEPTH) {
            if ($subAssembly->quote_lines_id) {
                return self::PERMISSIONS['quote_lines_id'];
            }
            if ($subAssembly->order_lines_id) {
                return self::PERMISSIONS['order_lines_id'];
            }
            if ($subAssembly->products_id) {
                return self::PERMISSIONS['products_id'];
            }
            if (! $subAssembly->sub_assembly_id) {
                break;
            }

            $subAssembly = SubAssembly::find($subAssembly->sub_assembly_id);
        }

        return self::ANY;
    }
}

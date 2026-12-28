<?php

namespace App\Services\Planning;

use App\Models\Planning\SubAssembly;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\QuoteLines;

/**
 * Nombre d'exemplaires d'un sous-ensemble pour toute sa ligne racine :
 * quantité de la ligne (commande ou devis) × produit des `qty` des
 * sous-ensembles traversés, jusqu'à la racine.
 *
 * C'est la quantité que voit une tâche rangée sous ce sous-ensemble
 * (`Task::GetOrderQtyLine()`), comme une tâche posée sur la ligne voit la
 * quantité de la ligne. Même règle que le bilan d'affaire, la marge et les
 * graphiques du devis, et les réservations de stock, qui la calculent chacun
 * de leur côté.
 *
 * Racine article (gamme type, sans quantité) ou chaîne cassée : pas de
 * valeur, l'appelant garde son repli. Aucun état : rien ne reste en mémoire
 * d'une requête ou d'un job à l'autre.
 */
class SubAssemblyQuantities
{
    private const SAFE_DEPTH = 50;

    /**
     * @param  iterable<int|string>  $saIds
     * @return array<int, float>  sa_id => exemplaires pour toute la ligne (absent = pas de ligne racine)
     */
    public function lineQuantities(iterable $saIds): array
    {
        $saIds = array_values(array_unique(array_filter(array_map('intval', is_array($saIds) ? $saIds : iterator_to_array($saIds)))));
        if ($saIds === []) {
            return [];
        }

        // Chaîne complète en une requête par niveau (comme SubAssemblyTree::rootMapFor).
        $saById = [];
        $toLoad = $saIds;
        $iteration = 0;
        while ($toLoad !== [] && $iteration++ < self::SAFE_DEPTH) {
            $rows = SubAssembly::whereIn('id', $toLoad)
                ->get(['id', 'sub_assembly_id', 'qty', 'order_lines_id', 'quote_lines_id']);
            $toLoad = [];
            foreach ($rows as $sa) {
                $saById[(int) $sa->id] = $sa;
                $parent = (int) $sa->sub_assembly_id;
                if ($parent && ! isset($saById[$parent])) {
                    $toLoad[] = $parent;
                }
            }
            $toLoad = array_values(array_unique($toLoad));
        }

        // Pour chaque SA demandé : racine + produit des qty.
        $resolved = [];
        $orderLineIds = [];
        $quoteLineIds = [];
        foreach ($saIds as $id) {
            $current = $saById[$id] ?? null;
            $factor = 1.0;
            $seen = [];
            while ($current !== null && ! isset($seen[(int) $current->id])) {
                $seen[(int) $current->id] = true;
                $factor *= (float) ($current->qty ?? 1);
                if ($current->order_lines_id) {
                    $resolved[$id] = ['order', (int) $current->order_lines_id, $factor];
                    $orderLineIds[] = (int) $current->order_lines_id;
                    break;
                }
                if ($current->quote_lines_id) {
                    $resolved[$id] = ['quote', (int) $current->quote_lines_id, $factor];
                    $quoteLineIds[] = (int) $current->quote_lines_id;
                    break;
                }
                $current = $current->sub_assembly_id ? ($saById[(int) $current->sub_assembly_id] ?? null) : null;
            }
        }

        $orderQty = $orderLineIds === [] ? [] : OrderLines::whereIn('id', array_unique($orderLineIds))->pluck('qty', 'id')->all();
        $quoteQty = $quoteLineIds === [] ? [] : QuoteLines::whereIn('id', array_unique($quoteLineIds))->pluck('qty', 'id')->all();

        $result = [];
        foreach ($resolved as $id => [$type, $lineId, $factor]) {
            $lineQty = $type === 'order' ? ($orderQty[$lineId] ?? null) : ($quoteQty[$lineId] ?? null);
            if ($lineQty !== null) {
                $result[$id] = (float) $lineQty * $factor;
            }
        }

        return $result;
    }
}

<?php

namespace App\Services;

use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Products\StockMove;
use App\Models\Products\StockReservation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Réservations de stock sur les composants achetés (products.purchased = 1).
 *
 * Le calcul est piloté par recomputeForProduct() : pour un produit donné, on
 * répartit le stock physique disponible entre toutes les tâches actives qui
 * consomment ce composant, triées par end_date ASC (les tâches à échéance la
 * plus proche sont servies en premier). Une tâche sans stock suffisant reste
 * en manque (qty_missing).
 */
class StockReservationService
{
    // Types de mouvements comptés en entrée / sortie pour le stock physique.
    private const ENTRY_TYPES   = [1, 3, 5, 12, 14];
    // 15 = inventory shortage (regularisation move emitted by the counting workflow).
    private const SORTING_TYPES = [2, 4, 6, 9, 15];

    /**
     * Recalcule intégralement les réservations pour ce composant.
     *
     * Idempotent : peut être rappelé autant de fois que nécessaire. Verrou
     * pessimiste sur la ligne products pour sérialiser les recomputes
     * concurrents sur le même composant.
     */
    public function recomputeForProduct(int $productId): void
    {
        DB::transaction(function () use ($productId) {
            $product = Products::whereKey($productId)->lockForUpdate()->first();

            // Composant supprimé ou non-acheté : on nettoie toute réservation résiduelle.
            if (!$product || (int) $product->purchased !== 1) {
                StockReservation::where('products_id', $productId)->delete();
                return;
            }

            $physicalStock = $this->physicalStockOf($productId);
            $finishedId    = $this->finishedStatusId();

            // Phase 13 : toutes les tâches qui consomment le composant, y compris
            // celles rangées sous un sous-ensemble (quelle que soit la profondeur).
            // Les tâches de devis ou d'article (quote_lines_id / products_id)
            // restent exclues : besoin non ferme. Une seule requête, résolution
            // de la ligne racine + quantité cumulée en PHP sur les SAs chargées
            // d'un coup (pas de N+1).
            $tasks = Task::where('component_id', $productId)
                ->when($finishedId, fn ($q) => $q->where('status_id', '!=', $finishedId))
                ->where(function ($q) {
                    $q->whereNotNull('order_lines_id')
                      ->orWhereNotNull('sub_assembly_id');
                })
                ->with('OrderLines:id,qty')
                ->orderByRaw('CASE WHEN end_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('end_date', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'qty', 'end_date', 'order_lines_id', 'sub_assembly_id']);

            // Résolution racine (SA → ligne) + produit des qtys le long de la
            // chaîne. Un seul chargement, pas d'accès base par tâche.
            [$rootLineBySa, $cumQtyBySa] = $this->resolveSubAssemblyChain(
                $tasks->pluck('sub_assembly_id')->filter()->unique()->values()->all()
            );

            // Lignes racines à charger pour les tâches des SAs (qty).
            $extraLineIds = collect($rootLineBySa)->values()->diff(
                $tasks->pluck('order_lines_id')->filter()->values()
            )->unique()->values();
            $extraLines = $extraLineIds->isEmpty()
                ? collect()
                : \App\Models\Workflow\OrderLines::whereIn('id', $extraLineIds)->get(['id', 'qty'])->keyBy('id');

            $remaining      = $physicalStock;
            $keptTaskIds    = [];

            foreach ($tasks as $task) {
                // Résoudre la ligne racine : directe ou via la chaîne SA.
                if ($task->order_lines_id) {
                    $orderLine = $task->OrderLines;
                    $cumFactor = 1.0;
                } else {
                    $saId = (int) $task->sub_assembly_id;
                    $rootId = $rootLineBySa[$saId] ?? null;
                    if ($rootId === null) {
                        continue; // chaîne cassée (ou racine devis / article), on ignore
                    }
                    $orderLine = $extraLines[$rootId] ?? $task->OrderLines;
                    $cumFactor = (float) ($cumQtyBySa[$saId] ?? 1.0);
                }
                if ($orderLine === null) {
                    continue;
                }

                $alreadyConsumed = (float) StockMove::where('task_id', $task->id)
                    ->whereIn('typ_move', self::SORTING_TYPES)
                    ->sum('qty');

                // Besoin = (qty par unité produite) × (produit des qty des SA
                // traversés) × (qty commandée sur la ligne racine) − déjà consommé.
                $orderLineQty  = (float) ($orderLine->qty ?? 0);
                $qtyNeeded     = max(0.0, ((float) $task->qty * $cumFactor * $orderLineQty) - $alreadyConsumed);

                if ($qtyNeeded <= 0) {
                    // Rien à réserver pour cette tâche — on nettoie une éventuelle ligne existante.
                    StockReservation::where('task_id', $task->id)
                        ->where('products_id', $productId)
                        ->delete();
                    continue;
                }

                $qtyReserved = min($qtyNeeded, max(0.0, $remaining));
                $qtyMissing  = $qtyNeeded - $qtyReserved;
                $remaining  -= $qtyReserved;

                StockReservation::updateOrCreate(
                    ['task_id' => $task->id, 'products_id' => $productId],
                    [
                        'qty_requested' => $qtyNeeded,
                        'qty_reserved'  => $qtyReserved,
                        'qty_missing'   => $qtyMissing,
                        'status'        => StockReservation::STATUS_ACTIVE,
                    ]
                );

                $keptTaskIds[] = $task->id;
            }

            // Supprime toute réservation orpheline (tâche finie, supprimée,
            // changement de component_id, etc.).
            StockReservation::where('products_id', $productId)
                ->when(!empty($keptTaskIds), fn ($q) => $q->whereNotIn('task_id', $keptTaskIds))
                ->delete();
        });
    }

    /**
     * Synthèse pour l'affichage : physique / réservé / disponible / manque total.
     * Retourne des floats prêts à afficher.
     */
    public function summaryForProduct(int $productId): array
    {
        $physical = $this->physicalStockOf($productId);
        $reserved = (float) StockReservation::where('products_id', $productId)
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->sum('qty_reserved');
        $missing  = (float) StockReservation::where('products_id', $productId)
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->sum('qty_missing');

        return [
            'physical'      => round($physical, 3),
            'reserved'      => round($reserved, 3),
            'available'     => round($physical - $reserved, 3),
            'missing_total' => round($missing, 3),
        ];
    }

    /**
     * Somme du stock physique du produit à travers tous ses emplacements.
     */
    private function physicalStockOf(int $productId): float
    {
        $entryList   = implode(',', self::ENTRY_TYPES);
        $sortingList = implode(',', self::SORTING_TYPES);

        return (float) StockMove::query()
            ->join('stock_location_products', 'stock_moves.stock_location_products_id', '=', 'stock_location_products.id')
            ->where('stock_location_products.products_id', $productId)
            ->selectRaw("
                COALESCE(SUM(CASE
                    WHEN stock_moves.typ_move IN ($entryList)   THEN stock_moves.qty
                    WHEN stock_moves.typ_move IN ($sortingList) THEN -stock_moves.qty
                    ELSE 0
                END), 0) AS available
            ")
            ->value('available');
    }

    /**
     * ID du statut "Finished", mémoïsé pour la durée de la requête.
     * Renvoie null si le statut n'existe pas (env de test par ex.).
     */
    private function finishedStatusId(): ?int
    {
        return Cache::store('array')->rememberForever('stock_reservation.finished_status_id', function () {
            return Status::where('title', 'Finished')->value('id');
        });
    }

    /**
     * Pour chaque id de sous-ensemble, résout :
     *  - l'id de la ligne de commande racine (ou null : racine devis / article),
     *  - le produit des `qty` traversées entre le SA et la ligne racine.
     *
     * Chargement unique (chaîne complète) + remontée en PHP : coût constant quel
     * que soit le nombre de SAs, et jamais une requête par tâche.
     *
     * @param  array<int>  $saIds
     * @return array{0: array<int,int>, 1: array<int,float>}
     *   [rootLineBySa, cumQtyBySa]
     */
    private function resolveSubAssemblyChain(array $saIds): array
    {
        if (empty($saIds)) {
            return [[], []];
        }

        $saById = [];
        $toLoad = $saIds;
        $iteration = 0;
        // Garde-fou profondeur : cohérent avec SubAssemblyTree::SAFE_DEPTH.
        while ($toLoad !== [] && $iteration++ < 50) {
            $chunk = SubAssembly::whereIn('id', $toLoad)
                ->get(['id', 'sub_assembly_id', 'order_lines_id', 'qty'])
                ->keyBy('id');
            $toLoad = [];
            foreach ($chunk as $sa) {
                $id = (int) $sa->id;
                if (isset($saById[$id])) {
                    continue;
                }
                $saById[$id] = $sa;
                if ($sa->sub_assembly_id && ! isset($saById[(int) $sa->sub_assembly_id])) {
                    $toLoad[] = (int) $sa->sub_assembly_id;
                }
            }
        }

        $rootLineBySa = [];
        $cumQtyBySa = [];
        foreach ($saIds as $start) {
            $current = $saById[(int) $start] ?? null;
            $q = 1.0;
            $depth = 0;
            while ($current !== null && $depth++ < 50) {
                $q *= (float) ($current->qty ?? 1);
                if ($current->order_lines_id) {
                    $rootLineBySa[(int) $start] = (int) $current->order_lines_id;
                    break;
                }
                $current = $saById[(int) $current->sub_assembly_id] ?? null;
            }
            $cumQtyBySa[(int) $start] = $q;
        }

        return [$rootLineBySa, $cumQtyBySa];
    }
}

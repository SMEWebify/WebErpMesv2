<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\Products\StockLocationProducts;

class StockCalculationService
{
    // Mouvements entrants (augmentent le stock)
    private const INCOMING = [1, 3, 5, 12, 14];
    // Mouvements sortants (diminuent le stock), mêmes listes que StockLocationProducts
    private const OUTGOING = [2, 4, 6, 9, 15];

    protected $stockLocationProduct;

    public function __construct(StockLocationProducts $stockLocationProduct)
    {
        $this->stockLocationProduct = $stockLocationProduct;
    }

    /**
     * Calcule le CUMP historique complet via SQL pour un emplacement donné.
     * Utilisé pour l'initialisation ou la vérification.
     */
    public function calculateWeightedAverageCost(int $stockLocationProductId): float
    {
        $row = DB::table('stock_moves')
            ->where('stock_location_products_id', $stockLocationProductId)
            ->whereIn('typ_move', self::INCOMING)
            ->selectRaw('
                COALESCE(SUM(qty), 0)                   as total_qty,
                COALESCE(SUM(qty * component_price), 0) as total_value
            ')
            ->first();

        if (!$row || $row->total_qty <= 0) {
            return 0.0;
        }

        return (float) ($row->total_value / $row->total_qty);
    }

    /**
     * Recalcule le CUMP incrémentalement après un mouvement entrant et le persiste.
     * Formule : (qty_avant × coût_actuel + qty_entrante × prix) / (qty_avant + qty_entrante)
     *
     * qty_avant = stock de la ligne SANS le mouvement entrant : l'appelant l'a
     * souvent déjà écrit ($incomingMoveId), il ne doit pas compter deux fois
     * (5 × 100 € reçues sur un stock vide donnaient 50 €). Stock nul ou négatif
     * avant l'entrée : rien à moyenner, le CUMP devient le prix d'entrée (gardé
     * tel quel si l'entrée n'a pas de prix).
     */
    public function recalculateAndPersist(int $stockLocationProductId, float $incomingQty, float $incomingPrice, ?int $incomingMoveId = null): void
    {
        $slp = StockLocationProducts::lockForUpdate()->find($stockLocationProductId);
        if (!$slp) return;

        $in  = implode(',', self::INCOMING);
        $out = implode(',', self::OUTGOING);

        // Une seule somme, lue sous le verrou de la ligne.
        $currentQty = (float) DB::table('stock_moves')
            ->where('stock_location_products_id', $stockLocationProductId)
            ->when($incomingMoveId !== null, fn ($q) => $q->where('id', '!=', $incomingMoveId))
            ->selectRaw("COALESCE(SUM(CASE
                WHEN typ_move IN ($in)  THEN qty
                WHEN typ_move IN ($out) THEN -qty
                ELSE 0
            END), 0) AS qty")
            ->value('qty');

        if ($currentQty <= 0) {
            if ($incomingPrice <= 0) return;

            $slp->unit_cost = round($incomingPrice, 4);
            $slp->save();

            return;
        }

        $currentCost = (float) $slp->unit_cost;
        $newTotalQty = $currentQty + $incomingQty;

        $newUnitCost = (($currentQty * $currentCost) + ($incomingQty * $incomingPrice)) / $newTotalQty;

        $slp->unit_cost = round($newUnitCost, 4);
        $slp->save();
    }

    public function canDispatch($tracabilityId, $quantityRequested, $stockLocationProductId): bool
    {
        $slp = StockLocationProducts::find($stockLocationProductId);

        return $slp && $slp->getCurrentStockMove($tracabilityId) >= $quantityRequested;
    }
}

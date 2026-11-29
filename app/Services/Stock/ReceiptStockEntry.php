<?php

namespace App\Services\Stock;

use App\Models\Products\Batch;
use App\Models\Products\Products;
use App\Models\Products\StockLocationProducts;
use App\Models\Purchases\PurchaseReceiptLines;
use App\Services\BatchService;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;

/**
 * Mise en stock d'une ligne de réception : entrée (typ_move 3) de la quantité
 * acceptée, lot créé si l'article est suivi par lot ou si une coulée est saisie,
 * ligne de réception rattachée à sa ligne de stock. Partagé par le tiroir
 * « Mise en stock » de la fiche réception et par l'écran atelier.
 */
class ReceiptStockEntry
{
    public function __construct(
        private StockService $stockService,
        private BatchService $batchService,
    ) {
    }

    /** Article mis en stock : composant de la tâche, sinon article de la ligne d'achat. */
    public function product(PurchaseReceiptLines $line): ?Products
    {
        $purchaseLine = $line->purchaseLines;
        $task = $purchaseLine?->tasks;

        return $task?->component_id ? $task->Component : $purchaseLine?->product;
    }

    /**
     * Quantité entrée en stock : acceptée au contrôle, sinon reçue (ligne non
     * contrôlée, ou 0 accepté sans aucune trace de contrôle).
     */
    public function acceptedQty(PurchaseReceiptLines $line): int
    {
        if ($line->accepted_qty === null) {
            return (int) $line->receipt_qty;
        }

        if ($line->accepted_qty === 0 && ! $this->hasInspection($line)) {
            return (int) $line->receipt_qty;
        }

        return (int) $line->accepted_qty;
    }

    /**
     * Nouvelle ligne de stock (emplacement + article) puis entrée.
     *
     * @param  array  $stockLine  code, user_id, stock_locations_id, products_id, mini_qty, end_date, addressing
     * @param  array  $move       user_id, task_id, component_price
     * @return array{0: StockLocationProducts, 1: ?Batch}
     */
    public function intoNewLine(PurchaseReceiptLines $line, array $stockLine, array $move, array $lotData): array
    {
        $qty = $this->acceptedQty($line);

        return DB::transaction(function () use ($line, $stockLine, $move, $lotData, $qty) {
            $stockLocationProduct = StockLocationProducts::create($stockLine);

            $product = Products::find($stockLocationProduct->products_id);
            $batch = $this->batch($line, $product, $lotData);

            $this->stockService->createStockMove([
                'user_id' => $move['user_id'] ?? null,
                'qty' => $qty,
                'stock_location_products_id' => $stockLocationProduct->id,
                'task_id' => $move['task_id'] ?? null,
                'purchase_receipt_line_id' => $line->id,
                'batch_id' => $batch?->id,
                'typ_move' => 3,
                'component_price' => $move['component_price'] ?? null,
                'x_size' => $product->x_size,
                'y_size' => $product->y_size,
                'z_size' => $product->z_size,
                'tracability' => $batch?->code,
            ]);

            $this->stockService->updatePurchaseReceiptLine($line->id, $stockLocationProduct->id);

            return [$stockLocationProduct, $batch];
        });
    }

    /**
     * Entrée sur une ligne de stock existante.
     *
     * @param  array  $move  user_id, task_id, typ_move, component_price
     */
    public function intoExistingLine(PurchaseReceiptLines $line, int $stockLocationProductId, array $move, array $lotData): ?Batch
    {
        $qty = $this->acceptedQty($line);
        $stockLocationProduct = StockLocationProducts::find($stockLocationProductId);

        return DB::transaction(function () use ($line, $stockLocationProductId, $stockLocationProduct, $move, $lotData, $qty) {
            $data = [
                'user_id' => $move['user_id'] ?? null,
                'stock_location_products_id' => $stockLocationProductId,
                'task_id' => $move['task_id'] ?? null,
                'purchase_receipt_line_id' => $line->id,
                'typ_move' => $move['typ_move'] ?? 3,
                'component_price' => $move['component_price'] ?? null,
                'qty' => $qty,
            ];

            $batch = $this->batch($line, $stockLocationProduct ? Products::find($stockLocationProduct->products_id) : null, $lotData);
            if ($batch) {
                $data['batch_id'] = $batch->id;
                $data['tracability'] = $batch->code;
            }

            $this->stockService->createStockMove($data);

            $this->stockService->updatePurchaseReceiptLine($line->id, $stockLocationProductId);

            return $batch;
        });
    }

    private function batch(PurchaseReceiptLines $line, ?Products $product, array $lotData): ?Batch
    {
        if (! $product || ! $this->batchService->receiptNeedsBatch($product, $lotData)) {
            return null;
        }

        return $this->batchService->createFromReceiptLine($line, $product->id, $lotData);
    }

    private function hasInspection(PurchaseReceiptLines $line): bool
    {
        return $line->inspected_by !== null
            || $line->inspection_date !== null
            || $line->inspection_result !== null
            || (int) $line->rejected_qty > 0
            || $line->quality_non_conformity_id !== null;
    }
}

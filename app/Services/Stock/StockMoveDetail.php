<?php

namespace App\Services\Stock;

use App\Models\Products\StockMove;
use App\Models\User;

/**
 * Fiche d'un mouvement de stock : données de l'écran React, communes au bureau
 * (Stock → détail) et à l'atelier (scan d'une étiquette).
 */
class StockMoveDetail
{
    public static function props(int|string|null $id, User $user): array
    {
        $stockMove = StockMove::with([
            'UserManagement',
            'StockLocationProducts.product',
            'OrderLine.order',
            'Task',
            'purchaseReceiptLines.purchaseReceipt',
            'photos',
        ])->findOrFail($id);

        $factory = app('Factory');

        $initial = [
            'id'              => $stockMove->id,
            'user_name'       => $stockMove->UserManagement?->name,
            'date'            => $stockMove->GetPrettyCreatedAttribute(),
            'qty'             => $stockMove->qty,
            'typ_move'        => $stockMove->typ_move,
            'formatted_price' => $stockMove->formatted_component_price,
            'x_size'          => $stockMove->x_size,
            'y_size'          => $stockMove->y_size,
            'z_size'          => $stockMove->z_size,
            'nb_part'         => $stockMove->nb_part,
            'surface_perc'    => $stockMove->surface_perc,
            'tracability'     => $stockMove->tracability,
            'product_code'    => $stockMove->StockLocationProducts?->product?->code,
            'order'           => $stockMove->order_line_id ? [
                'id'   => $stockMove->OrderLine?->order?->id,
                'code' => $stockMove->OrderLine?->order?->code,
                'url'  => $user->can('orders-menu')
                    ? route('orders.show', ['id' => $stockMove->OrderLine?->order?->id])
                    : null,
            ] : null,
            'task'            => $stockMove->task_id ? [
                'id'  => $stockMove->task_id,
                'url' => $user->can('scheduling-menu')
                    ? route('production.task.statu.id', ['id' => $stockMove->task_id])
                    : null,
            ] : null,
            'purchase_receipt' => $stockMove->purchase_receipt_line_id ? [
                'id'   => $stockMove->purchaseReceiptLines?->purchase_receipt_id,
                'code' => $stockMove->purchaseReceiptLines?->purchaseReceipt?->code,
                'url'  => $user->can('purchases-menu')
                    ? route('purchase.receipts.show', ['id' => $stockMove->purchaseReceiptLines?->purchase_receipt_id])
                    : null,
            ] : null,
            'barcode_base64' => \DNS1D::getBarcodePNG(
                strval($stockMove->id),
                $factory->task_barre_code ?? 'C128',
                4, 60, [1, 1, 1], true
            ),
            'photos'    => $stockMove->photos->map(fn($p) => [
                'name'               => $p->name,
                'original_file_name' => $p->original_file_name,
            ])->values()->toArray(),
            'trace_url' => $stockMove->tracability
                ? route('production.trace', ['serial' => $stockMove->tracability])
                : null,
        ];

        return [
            'initial'   => $initial,
            'endpoints' => [
                'update'      => route('products.stock.detail.update.json', ['id' => $stockMove->id]),
                'photo_store' => route('photo.store'),
            ],
        ];
    }
}

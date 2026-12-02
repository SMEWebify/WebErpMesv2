<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsForApi;
use App\Http\Controllers\Controller;
use App\Models\Products\StockLocationProducts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stock par ligne de stock (article × emplacement) en lecture (capacité stock:read).
 * Quantité = entrées − sorties, calculée en une requête pour la page. Le coût moyen
 * n'est pas exposé.
 */
class StockController extends Controller
{
    use ListsForApi;

    /** Mêmes types que StockLocationProducts::getTotalEntryStockMove / getTotalSortingStockMove. */
    private const INCOMING = [1, 3, 5, 12, 14];
    private const OUTGOING = [2, 4, 6, 9, 15];

    /** Filtres : product_code, products_id, stock_locations_id, updated_since. */
    public function index(Request $request)
    {
        $query = StockLocationProducts::with(['Product:id,code,label', 'StockLocation:id,code,label']);

        if ($request->filled('product_code')) {
            $query->whereHas('Product', fn ($q) => $q->where('code', $request->input('product_code')));
        }

        $page = $this->listForApi($query, $request, [
            'products_id'        => 'products_id',
            'stock_locations_id' => 'stock_locations_id',
        ]);

        $in = implode(',', self::INCOMING);
        $out = implode(',', self::OUTGOING);
        $quantities = DB::table('stock_moves')
            ->whereIn('stock_location_products_id', collect($page->items())->pluck('id'))
            ->groupBy('stock_location_products_id')
            ->selectRaw("stock_location_products_id AS id, COALESCE(SUM(CASE
                WHEN typ_move IN ($in) THEN qty WHEN typ_move IN ($out) THEN -qty ELSE 0 END), 0) AS qty")
            ->pluck('qty', 'id');

        $page->through(fn (StockLocationProducts $line) => [
            'id'             => $line->id,
            'code'           => $line->code,
            'product'        => ['id' => $line->Product?->id, 'code' => $line->Product?->code, 'label' => $line->Product?->label],
            'location'       => ['id' => $line->StockLocation?->id, 'code' => $line->StockLocation?->code, 'label' => $line->StockLocation?->label],
            'qty'            => round((float) ($quantities[$line->id] ?? 0), 3),
            'mini_qty'       => $line->mini_qty,
            'updated_at'     => $line->updated_at?->toIso8601String(),
        ]);

        // Même enveloppe que les autres listes : data, links, meta (next_cursor).
        return \Illuminate\Http\Resources\Json\JsonResource::collection($page);
    }
}

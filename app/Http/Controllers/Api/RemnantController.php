<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Stock\RemnantInventory;
use Illuminate\Http\Request;

/**
 * Chutes de tôle en stock, pour une FAO tierce qui veut imbriquer dessus : format,
 * matière, épaisseur, lot / coulée, quantité, valeur. La découpe se déclare ensuite
 * par `POST /api/nests` (format et lot de la chute dans `sheet`). Lecture seule.
 *
 * Jeton Sanctum ; un jeton restreint doit porter la capacité « remnants:read ».
 * Même droit que l'écran du stock (`stock-lot-serial-management`).
 */
class RemnantController extends Controller
{
    /** Articles examinés au plus par appel (filtrer par matière / épaisseur au-delà). */
    private const MAX_PRODUCTS = 500;

    public function index(Request $request, RemnantInventory $inventory)
    {
        abort_unless($request->user()?->tokenCan('remnants:read'), 403);
        abort_unless($request->user()->can('stock-lot-serial-management'), 403);

        $filters = $request->validate([
            'product_code'   => 'nullable|string|max:255',
            'material'       => 'nullable|string|max:255',
            'thickness'      => 'nullable|numeric|gt:0',
            'min_x'          => 'nullable|numeric|gt:0',
            'min_y'          => 'nullable|numeric|gt:0',
            'include_sheets' => 'nullable|boolean',
        ]);

        ['data' => $data, 'truncated' => $truncated] = $inventory->list($filters, self::MAX_PRODUCTS);

        return response()->json([
            'data' => $data,
            'meta' => [
                'count'     => $data->count(),
                'truncated' => $truncated,
            ],
        ]);
    }
}

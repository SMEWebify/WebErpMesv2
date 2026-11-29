<?php

namespace App\Http\Controllers\Products;

use App\Exports\SheetStockExport;
use App\Http\Controllers\Controller;
use App\Services\Stock\RemnantInventory;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Export Excel des tôles et chutes en stock (bouton de l'écran du stock).
 * Chutes seules avec `?scope=remnants`, tôles entières comprises sinon.
 */
class SheetStockExportController extends Controller
{
    public function __invoke(Request $request, RemnantInventory $inventory)
    {
        $remnantsOnly = $request->query('scope') === 'remnants';

        ['data' => $rows] = $inventory->list([
            'include_sheets' => ! $remnantsOnly,
            'nestable_only'  => true,
        ]);

        $name = $remnantsOnly ? 'chutes' : 'toles-chutes';

        return Excel::download(new SheetStockExport($rows), $name . '-' . now()->format('Y-m-d') . '.xlsx');
    }
}

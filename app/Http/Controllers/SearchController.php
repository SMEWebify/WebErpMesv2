<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Models\Products\Products;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Deliverys;
use App\Models\Companies\Companies;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\Purchases;
use App\Models\Workflow\CreditNotes;
use Illuminate\Support\Facades\Log;
use ProtoneMedia\LaravelCrossEloquentSearch\Search;

class SearchController extends Controller
{
    /** Modèle cherché → droit de son module (celui de son écran). Ordre = ordre des résultats. */
    private const SOURCES = [
        Companies::class       => 'companies-menu',
        Quotes::class          => 'quotes-menu',
        Orders::class          => 'orders-menu',
        Deliverys::class       => 'deliverys-menu',
        Invoices::class        => 'invoices-menu',
        CreditNotes::class     => 'invoices-menu',
        Products::class        => 'products-menu',
        Purchases::class       => 'purchases-menu',
        PurchaseReceipt::class => 'purchases-menu',
    ];

/**
     * Show the navbar search results.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Contracts\View\View
     */
    public function showNavbarSearchResults(Request $request)
    {
        // Check that the search keyword is present.

        if (! $request->filled('searchVal')) {
            return back();
        }

        // Get the search keyword.

        $keyword = $request->input('searchVal');

        Log::info("A navbar search was triggered with next keyword => {$keyword}");

        // Seuls les modules que l'utilisateur peut ouvrir : sans ce filtre, la
        // recherche listait factures, commandes… (numéro, libellé, lien) à un rôle
        // qui reçoit 403 sur leurs écrans.
        $models = array_keys(array_filter(
            self::SOURCES,
            fn (string $permission) => $request->user()?->can($permission)
        ));

        if ($models === []) {
            $results = collect();

            return view('search', compact('results', 'keyword'));
        }

        $search = Search::new();
        foreach ($models as $model) {
            $search = $search->add($model, ['code', 'label']);
        }

        $results = $search->beginWithWildcard()
                        ->orderByModel($models)
                        ->search($keyword);

        return view('search', compact('results', 'keyword'));
        
    }
}
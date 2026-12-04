<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsUnits;
use App\Services\Products\CatalogReference;
use App\Services\Products\ProductCatalogProposals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Catalogues standard (tôles, tubes, visserie) : propose des articles avec les
 * codes de Nest4Quote, l'utilisateur choisit et crée. Routes sous products-edit.
 */
class ProductCatalogController extends Controller
{
    public function __construct(
        private readonly CatalogReference $reference,
        private readonly ProductCatalogProposals $proposals,
    ) {
    }

    public function index()
    {
        return view('products.product-catalog');
    }

    /** GET : référence + familles + unités pour l'écran. */
    public function reference(): JsonResponse
    {
        return response()->json([
            'reference' => $this->reference->all(),
            'families'  => MethodsFamilies::orderBy('label')->get(['id', 'code', 'label', 'nest_type']),
            'units'     => MethodsUnits::orderBy('label')->get(['id', 'code', 'label']),
            'default_unit_id' => MethodsUnits::getDefault()?->id,
        ]);
    }

    /** POST : articles proposés pour la sélection, rien n'est écrit. */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->validateSelection($request);

        return response()->json(['rows' => $this->proposals->propose($data['kind'], $data['selection'])]);
    }

    /** POST : crée les articles cochés (codes), jamais un code existant. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validateSelection($request) + $request->validate([
            'codes'       => 'required|array|min:1|max:500',
            'codes.*'     => 'string|max:255',
            'family_id'   => 'required|integer|exists:methods_families,id',
            'unit_id'     => 'required|integer|exists:methods_units,id',
            'with_prices' => 'boolean',
        ]);

        $result = $this->proposals->store(
            $data['kind'], $data['selection'], $data['codes'],
            (int) $data['family_id'], (int) $data['unit_id'], (bool) ($data['with_prices'] ?? false)
        );

        return response()->json($result + [
            'message' => __('product_catalog.created', ['created' => \count($result['created']), 'skipped' => \count($result['skipped'])]),
        ]);
    }

    private function validateSelection(Request $request): array
    {
        return $request->validate([
            'kind'                     => ['required', Rule::in(ProductCatalogProposals::KINDS)],
            'selection'                => 'required|array',
            'selection.material'       => 'nullable|string|max:64',
            'selection.thicknesses'    => 'nullable|array|max:50',
            'selection.thicknesses.*'  => 'numeric|gt:0|max:500',
            'selection.formats'        => 'nullable|array|max:20',
            'selection.formats.*.w'    => 'required|numeric|gt:0|max:20000',
            'selection.formats.*.h'    => 'required|numeric|gt:0|max:20000',
            'selection.refs'           => 'nullable|array|max:500',
            'selection.refs.*'         => 'string|max:64',
            'selection.bar_length'     => 'nullable|numeric|gt:0|max:24000',
        ]);
    }
}

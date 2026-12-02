<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsForApi;
use App\Http\Controllers\Controller;
use App\Models\EnergyConsumption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Relevés de consommation d'énergie des ressources (capacité energy:write). */
class EnergyConsumptionController extends Controller
{
    use ListsForApi;

    /** Paginés par curseur comme les autres lectures. Filtres : methods_ressource_id, updated_since. */
    public function index(Request $request)
    {
        return JsonResource::collection($this->listForApi(EnergyConsumption::with('methodsRessource'), $request, [
            'methods_ressource_id' => 'methods_ressource_id',
        ]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'methods_ressource_id' => 'required|exists:methods_ressources,id',
            'kwh' => 'required|numeric',
            'cost_per_kwh' => 'required|numeric',
        ]);

        $consumption = EnergyConsumption::create($data);

        return response()->json($consumption->load('methodsRessource'), 201);
    }
}

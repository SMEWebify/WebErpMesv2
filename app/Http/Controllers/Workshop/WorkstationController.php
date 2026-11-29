<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\Methods\MethodsRessources;
use App\Services\Production\WorkstationQueue;

/**
 * Écran « Poste » : la tablette fixée sur une machine affiche la file de ses
 * opérations. Le poste choisi est mémorisé par le navigateur de la tablette.
 */
class WorkstationController extends Controller
{
    public function index()
    {
        return view('workshop/workshop-station-choose', [
            'resources' => MethodsRessources::with('service:id,label')
                ->orderBy('is_labor')
                ->orderBy('ordre')
                ->orderBy('label')
                ->get(['id', 'code', 'label', 'methods_services_id', 'is_labor', 'color']),
        ]);
    }

    public function show(MethodsRessources $resource, WorkstationQueue $queue)
    {
        return view('workshop/workshop-station', [
            'resource' => $resource->load('service:id,label'),
            'tasks'    => $queue->for($resource),
        ]);
    }
}

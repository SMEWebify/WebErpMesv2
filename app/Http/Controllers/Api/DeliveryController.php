<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsForApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\DeliveryResource;
use App\Models\Workflow\Deliverys;
use Illuminate\Http\Request;

/** Bons de livraison en lecture (capacité deliveries:read). */
class DeliveryController extends Controller
{
    use ListsForApi;

    private const RELATIONS = ['DeliveryLines.OrderLine'];

    /** Filtres : code, companies_id, order_id, statu, updated_since. */
    public function index(Request $request)
    {
        return DeliveryResource::collection($this->listForApi(Deliverys::with(self::RELATIONS), $request, [
            'code'         => 'code',
            'companies_id' => 'companies_id',
            'order_id'     => 'order_id',
            'statu'        => 'statu',
        ]));
    }

    public function show(Deliverys $delivery)
    {
        return new DeliveryResource($delivery->load(self::RELATIONS));
    }
}

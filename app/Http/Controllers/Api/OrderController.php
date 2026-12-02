<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsForApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Workflow\Orders;
use Illuminate\Http\Request;

/** Commandes client en lecture (capacité orders:read). */
class OrderController extends Controller
{
    use ListsForApi;

    private const RELATIONS = [
        'companie.Contacts', 'companie.Addresses', 'contact', 'adresse',
        'payment_condition', 'payment_method', 'delevery_method', 'OrderLines',
    ];

    public function show(Orders $order)
    {
        return new OrderResource($order->load(self::RELATIONS));
    }

    /** Filtres : code, companies_id, statu, quotes_id, updated_since. */
    public function index(Request $request)
    {
        return OrderResource::collection($this->listForApi(Orders::with(self::RELATIONS), $request, [
            'code'         => 'code',
            'companies_id' => 'companies_id',
            'statu'        => 'statu',
            'quotes_id'    => 'quotes_id',
        ]));
    }
}

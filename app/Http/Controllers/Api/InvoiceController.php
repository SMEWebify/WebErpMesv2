<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsForApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Workflow\Invoices;
use Illuminate\Http\Request;

/** Factures en lecture (capacité invoices:read). */
class InvoiceController extends Controller
{
    use ListsForApi;

    /** Filtres : code, companies_id, order_id, statu, invoice_type, updated_since. */
    public function index(Request $request)
    {
        return InvoiceResource::collection($this->listForApi(Invoices::with('invoiceLines'), $request, [
            'code'         => 'code',
            'companies_id' => 'companies_id',
            'order_id'     => 'order_id',
            'statu'        => 'statu',
            'invoice_type' => 'invoice_type',
        ]));
    }

    public function show(Invoices $invoice)
    {
        return new InvoiceResource($invoice->load('invoiceLines'));
    }
}

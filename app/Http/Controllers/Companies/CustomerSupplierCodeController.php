<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Models\Companies\CustomerSupplierCode;
use Illuminate\Http\Request;

/**
 * Code d'un client chez un fournisseur, saisi depuis la fiche du client ou du
 * fournisseur (carte « Codes chez les fournisseurs » / « Codes de nos clients »).
 */
class CustomerSupplierCodeController extends Controller
{
    // Ajout, ou remplacement du code du même couple (client, fournisseur)
    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|integer|exists:companies,id',
            'supplier_id' => 'required|integer|exists:companies,id|different:customer_id',
            'code'        => 'required|string|max:100',
        ]);

        CustomerSupplierCode::updateOrCreate(
            ['customer_id' => $data['customer_id'], 'supplier_id' => $data['supplier_id']],
            ['code' => trim($data['code'])]
        );

        // Retour à la fiche d'où vient la saisie (client ou fournisseur)
        $returnTo = (int) $request->input('return_to') === (int) $data['supplier_id']
            ? $data['supplier_id']
            : $data['customer_id'];

        return redirect()->to(route('companies.show', ['id' => $returnTo]) . '#Company')
            ->with('success', __('customer_supplier_codes.saved'));
    }

    public function destroy(Request $request, CustomerSupplierCode $code)
    {
        $returnTo = (int) $request->input('return_to') === (int) $code->supplier_id
            ? $code->supplier_id
            : $code->customer_id;

        $code->delete();

        return redirect()->to(route('companies.show', ['id' => $returnTo]) . '#Company')
            ->with('success', __('customer_supplier_codes.deleted'));
    }
}

<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Models\Companies\Companies;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Http\Controllers\Controller;
use App\Http\Resources\CompanieResource;
use App\Http\Controllers\Api\Concerns\ListsForApi;

class CompanyController extends Controller
{
    use ListsForApi;

    /** Une société avec ses contacts et adresses (capacité clients:read). */
    public function show(Companies $company)
    {
        return new CompanieResource($company->load(['Contacts', 'Addresses']));
    }

    /**
     * Sociétés (clients, prospects, fournisseurs), paginées par curseur. Filtres :
     * code, statu_customer, statu_supplier, search (raison sociale ou code), updated_since.
     */
    public function index(Request $request)
    {
        $query = Companies::with(['Contacts', 'Addresses']);

        if ($request->filled('search')) {
            $search = '%' . $request->input('search') . '%';
            $query->where(fn ($q) => $q->where('label', 'like', $search)->orWhere('code', 'like', $search));
        }

        return CompanieResource::collection($this->listForApi($query, $request, [
            'code'           => 'code',
            'statu_customer' => 'statu_customer',
            'statu_supplier' => 'statu_supplier',
        ]));
    }

    /**
     * Active clients (statu_customer = 2) with name and addresses.
     *
     * Consommé par les outils de chiffrage (Nest4Quote) pour remplir leur fiche
     * client : identité légale, conditions commerciales, contraintes de livraison
     * et un résumé d'activité. Champs ajoutés seulement, jamais renommés : les
     * anciens clients de l'API lisent toujours id/code/label/contacts/addresses.
     */
    public function clients(Request $request)
    {
        $query = Companies::with(['Addresses', 'Contacts', 'vatRegime', 'UserManagement'])
            ->withCount(['Quotes', 'Orders'])
            ->withMax('Orders', 'created_at')
            ->where('statu_customer', 2)
            ->orderBy('label');

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function ($q) use ($search) {
                $q->where('label', 'like', $search)
                  ->orWhere('code', 'like', $search);
            });
        }

        // Petites tables de paramétrage : une requête chacune plutôt qu'une jointure par client.
        $conditions = AccountingPaymentConditions::pluck('label', 'id');
        $methods    = AccountingPaymentMethod::pluck('label', 'id');

        return $query->get()->map(fn($c) => [
            'id'        => $c->id,
            'code'      => $c->code,
            'label'     => $c->label,
            'siren'               => $c->siren,
            'naf_code'            => $c->naf_code,
            'intra_community_vat' => $c->intra_community_vat,
            'vat_regime'          => $c->vatRegime?->label,
            'website'             => $c->website,
            'discount'            => $c->discount !== null ? (float) $c->discount : null,
            'payment_conditions'  => $c->accounting_payment_conditions_id
                ? ['id' => $c->accounting_payment_conditions_id, 'label' => $conditions[$c->accounting_payment_conditions_id] ?? null]
                : null,
            'payment_method'      => $c->accounting_payment_methods_id
                ? ['id' => $c->accounting_payment_methods_id, 'label' => $methods[$c->accounting_payment_methods_id] ?? null]
                : null,
            'credit_limit'          => $c->credit_limit !== null ? (float) $c->credit_limit : null,
            'credit_block_level'    => $c->credit_block_level,
            'requires_control_plan' => (bool) $c->requires_control_plan,
            'delivery_constraint'   => $c->delivery_constraint,
            'comment'               => $c->comment,
            'account_manager'       => $c->UserManagement?->name,
            'quotes_count'          => $c->quotes_count,
            'orders_count'          => $c->orders_count,
            'last_order_at'         => $c->orders_max_created_at
                ? Carbon::parse($c->orders_max_created_at)->toDateString()
                : null,
            'contacts'  => $c->Contacts->map(fn($ct) => [
                'id'         => $ct->id,
                'civility'   => $ct->civility,
                'first_name' => $ct->first_name,
                'name'       => $ct->name,
                'function'   => $ct->function,
                'mail'       => $ct->mail,
                'number'     => $ct->number,
                'mobile'     => $ct->mobile,
                'default'    => (bool) $ct->default,
            ]),
            'addresses' => $c->Addresses->map(fn($a) => [
                'id'       => $a->id,
                'label'    => $a->label,
                'adress'   => $a->adress,
                'zipcode'  => $a->zipcode,
                'city'     => $a->city,
                'province' => $a->province,
                'country'  => $a->country,
                'number'   => $a->number,
                'mail'     => $a->mail,
                'default'  => (bool) $a->default,
            ]),
        ]);
    }
}

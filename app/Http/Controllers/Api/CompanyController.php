<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Models\Companies\Companies;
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
     */
    public function clients(Request $request)
    {
        $query = Companies::with(['Addresses', 'Contacts'])
            ->where('statu_customer', 2)
            ->orderBy('label');

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function ($q) use ($search) {
                $q->where('label', 'like', $search)
                  ->orWhere('code', 'like', $search);
            });
        }

        return $query->get()->map(fn($c) => [
            'id'        => $c->id,
            'code'      => $c->code,
            'label'     => $c->label,
            'contacts'  => $c->Contacts->map(fn($ct) => [
                'id'         => $ct->id,
                'first_name' => $ct->first_name,
                'name'       => $ct->name,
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
                'country'  => $a->country,
                'default'  => (bool) $a->default,
            ]),
        ]);
    }
}

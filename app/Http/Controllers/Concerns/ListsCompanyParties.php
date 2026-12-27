<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;

/**
 * Adresses et contacts d'une société pour les listes déroulantes des fenêtres de
 * création (piste, opportunité, commande d'achat). Les devis et commandes de vente ont
 * leur propre version (adresse et contact par défaut, conditions de règlement).
 */
trait ListsCompanyParties
{
    public function addressesJson(int $companyId)
    {
        return response()->json(
            CompaniesAddresses::select('id', 'label', 'adress')
                ->where('companies_id', $companyId)
                ->get()
        );
    }

    public function contactsJson(int $companyId)
    {
        return response()->json(
            CompaniesContacts::select('id', 'first_name', 'name')
                ->where('companies_id', $companyId)
                ->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->name)])
        );
    }
}

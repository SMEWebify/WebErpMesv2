<?php

namespace App\Services\Purchases;

use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Companies\Companies;
use App\Models\Purchases\Purchases;
use App\Services\Planning\SubAssemblyTree;
use Illuminate\Support\Facades\DB;

/**
 * Adresse de livraison directe chez le client d'une commande d'achat (modèle
 * d'impression « Livraison directe chez le client », achat-revente).
 *
 * Le client est celui des commandes de vente servies par les lignes d'achat :
 * opération de la ligne (directe ou via ses sous-ensembles), plus la commande
 * rattachée à l'en-tête. Adresse et contact = ceux de la commande de vente.
 * Plusieurs adresses différentes : rien n'est choisi (`ambiguous`), le PDF
 * demande de préciser plutôt que d'envoyer la marchandise au mauvais endroit.
 * Lecture seule, requêtes en nombre constant.
 */
class PurchaseCustomerDelivery
{
    public function __construct(private readonly SubAssemblyTree $tree) {}

    /**
     * @return array{company: ?Companies, address: ?CompaniesAddresses, contact: ?CompaniesContacts, orders: list<string>, ambiguous: bool}
     */
    public function for(Purchases $purchase): array
    {
        $orderIds = $this->orderIds($purchase);

        $orders = $orderIds === [] ? collect() : DB::table('orders')
            ->whereIn('id', $orderIds)
            ->orderBy('id')
            ->get(['code', 'companies_id', 'companies_addresses_id', 'companies_contacts_id']);

        $targets = $orders->map(fn ($o) => $o->companies_id . '-' . $o->companies_addresses_id)->unique();
        $single = $targets->count() === 1 ? $orders->first() : null;

        return [
            'company'   => $single ? Companies::find($single->companies_id) : null,
            'address'   => $single?->companies_addresses_id ? CompaniesAddresses::find($single->companies_addresses_id) : null,
            'contact'   => $single?->companies_contacts_id ? CompaniesContacts::find($single->companies_contacts_id) : null,
            'orders'    => $orders->pluck('code')->filter()->values()->all(),
            'ambiguous' => $targets->count() > 1,
        ];
    }

    /** @return list<int> */
    private function orderIds(Purchases $purchase): array
    {
        $lineIds = DB::table('purchase_lines')
            ->where('purchases_id', $purchase->id)
            ->whereNull('deleted_at')
            ->select('id');

        // Opération de la ligne, et toutes celles d'une ligne regroupée (PurchaseTaskGrouping)
        $tasks = DB::table('tasks')
            ->where(fn ($q) => $q
                ->whereIn('id', DB::table('purchase_lines')
                    ->where('purchases_id', $purchase->id)
                    ->whereNull('deleted_at')
                    ->select('tasks_id'))
                ->orWhereIn('id', DB::table('purchase_line_tasks')
                    ->whereIn('purchase_line_id', $lineIds)
                    ->select('task_id')))
            ->get(['order_lines_id', 'sub_assembly_id']);

        $lineIds = $tasks->pluck('order_lines_id')->filter()->all();

        $subAssemblyIds = $tasks->whereNull('order_lines_id')->pluck('sub_assembly_id')->filter()->unique()->values()->all();
        if ($subAssemblyIds !== []) {
            $lineIds = array_merge($lineIds, array_values($this->tree->rootMapFor('order_lines_id', $subAssemblyIds)));
        }

        $orderIds = $lineIds === [] ? [] : DB::table('order_lines')
            ->whereIn('id', array_unique($lineIds))
            ->pluck('orders_id')
            ->all();

        if ($purchase->orders_id) {
            $orderIds[] = $purchase->orders_id;
        }

        return array_values(array_unique(array_map('intval', $orderIds)));
    }
}

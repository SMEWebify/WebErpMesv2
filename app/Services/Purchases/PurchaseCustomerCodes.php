<?php

namespace App\Services\Purchases;

use App\Models\Companies\CustomerSupplierCode;
use App\Models\Purchases\Purchases;
use Illuminate\Support\Facades\DB;

/**
 * Code sous lequel le fournisseur d'une commande d'achat connaît le client pour
 * qui l'on achète (customer_supplier_codes), imprimé sur le PDF de la commande.
 *
 * Client d'une ligne = client de la commande (ou du devis) de son opération, en
 * remontant les sous-ensembles ; à défaut, client de l'affaire rattachée à
 * l'en-tête (PurchaseAffairLink). Un seul client sur toute la commande : code en
 * en-tête. Plusieurs : code sous chaque ligne. Client sans code chez ce
 * fournisseur : rien d'imprimé.
 */
class PurchaseCustomerCodes
{
    private const MAX_DEPTH = 50;

    /**
     * @return array{header: ?string, lines: array<int, string>} lines : id de ligne d'achat => code
     */
    public function forPurchase(Purchases $purchase): array
    {
        $none = ['header' => null, 'lines' => []];

        if (! $purchase->companies_id) {
            return $none;
        }

        $lines = DB::table('purchase_lines')
            ->where('purchases_id', $purchase->id)
            ->whereNull('deleted_at')
            ->pluck('tasks_id', 'id');

        // Ligne regroupée (PurchaseTaskGrouping) : toutes ses opérations, donc parfois plusieurs clients
        $lineTasks = app(PurchaseTaskGrouping::class)->taskIdsByPurchaseLine($lines);
        $taskCustomers = $this->customersOfTasks(collect($lineTasks)->flatten()->unique()->values()->all());

        $lineCustomers = [];
        foreach ($lineTasks as $lineId => $taskIds) {
            $ids = collect($taskIds)->map(fn ($id) => $taskCustomers[$id] ?? null)->filter()->unique()->values()->all();
            if ($ids !== []) {
                $lineCustomers[$lineId] = $ids;
            }
        }

        $customers = collect($lineCustomers)
            ->flatten()
            ->push($this->customerOfAffair($purchase))
            ->filter()
            ->unique()
            ->values();

        if ($customers->isEmpty()) {
            return $none;
        }

        $codes = CustomerSupplierCode::where('supplier_id', $purchase->companies_id)
            ->whereIn('customer_id', $customers)
            ->pluck('code', 'customer_id');

        if ($customers->count() === 1) {
            return ['header' => $codes[$customers->first()] ?? null, 'lines' => []];
        }

        $byLine = [];
        foreach ($lineCustomers as $lineId => $customerIds) {
            $lineCodes = collect($customerIds)->map(fn ($id) => $codes[$id] ?? null)->filter()->unique()->implode(', ');
            if ($lineCodes !== '') {
                $byLine[$lineId] = $lineCodes;
            }
        }

        return ['header' => null, 'lines' => $byLine];
    }

    /**
     * Client de chaque opération : commande d'abord, sinon devis, en remontant
     * la chaîne des sous-ensembles (les niveaux inférieurs ne portent que
     * sub_assembly_id). Une requête par niveau.
     *
     * @param  array<int>  $taskIds
     * @return array<int, int> id d'opération => id du client
     */
    private function customersOfTasks(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        // Point de départ de chaque opération : sa ligne, ou son sous-ensemble à remonter
        $origins = [];
        $pending = [];
        foreach (DB::table('tasks')->whereIn('id', $taskIds)->get(['id', 'order_lines_id', 'quote_lines_id', 'sub_assembly_id']) as $task) {
            if ($task->order_lines_id || $task->quote_lines_id) {
                $origins[$task->id] = ['order' => $task->order_lines_id, 'quote' => $task->quote_lines_id];
            } elseif ($task->sub_assembly_id) {
                $pending[$task->id] = $task->sub_assembly_id;
            }
        }

        for ($depth = 0; $pending !== [] && $depth < self::MAX_DEPTH; $depth++) {
            $subAssemblies = DB::table('sub_assemblies')
                ->whereIn('id', array_unique($pending))
                ->get(['id', 'order_lines_id', 'quote_lines_id', 'sub_assembly_id'])
                ->keyBy('id');

            $next = [];
            foreach ($pending as $taskId => $subAssemblyId) {
                $sub = $subAssemblies[$subAssemblyId] ?? null;
                if ($sub === null) {
                    continue;
                }
                if ($sub->order_lines_id || $sub->quote_lines_id) {
                    $origins[$taskId] = ['order' => $sub->order_lines_id, 'quote' => $sub->quote_lines_id];
                } elseif ($sub->sub_assembly_id) {
                    $next[$taskId] = $sub->sub_assembly_id;
                }
            }
            $pending = $next;
        }

        $orderLineIds = array_filter(array_column($origins, 'order'));
        $quoteLineIds = array_filter(array_column($origins, 'quote'));

        $orderCustomers = $orderLineIds === [] ? collect() : DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.orders_id')
            ->whereIn('order_lines.id', array_unique($orderLineIds))
            ->pluck('orders.companies_id', 'order_lines.id');

        $quoteCustomers = $quoteLineIds === [] ? collect() : DB::table('quote_lines')
            ->join('quotes', 'quotes.id', '=', 'quote_lines.quotes_id')
            ->whereIn('quote_lines.id', array_unique($quoteLineIds))
            ->pluck('quotes.companies_id', 'quote_lines.id');

        $customers = [];
        foreach ($origins as $taskId => $origin) {
            $customer = ($origin['order'] ? ($orderCustomers[$origin['order']] ?? null) : null)
                ?? ($origin['quote'] ? ($quoteCustomers[$origin['quote']] ?? null) : null);
            if ($customer) {
                $customers[$taskId] = (int) $customer;
            }
        }

        return $customers;
    }

    // Client de l'affaire rattachée à l'en-tête (commande, devis ou opportunité)
    private function customerOfAffair(Purchases $purchase): ?int
    {
        $customer = match (true) {
            (bool) $purchase->orders_id        => DB::table('orders')->where('id', $purchase->orders_id)->value('companies_id'),
            (bool) $purchase->quotes_id        => DB::table('quotes')->where('id', $purchase->quotes_id)->value('companies_id'),
            (bool) $purchase->opportunities_id => DB::table('opportunities')->where('id', $purchase->opportunities_id)->value('companies_id'),
            default                            => null,
        };

        return $customer ? (int) $customer : null;
    }
}

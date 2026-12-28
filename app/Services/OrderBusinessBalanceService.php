<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use App\Models\Planning\Task;
use App\Models\Workflow\Orders;
use App\Services\Planning\SubAssemblyTree;

class OrderBusinessBalanceService
{
    // typ_move = 2 : stock allocation to a task (consumption)
    private const STOCK_MOVE_CONSUMPTION = 2;

    // Nomenclature : `tasks.qty` = quantité de composant par exemplaire (même règle que QuoteMargin).
    private const BOM_TYPES = [2, 3, 4, 5, 6, 8];

    /** @var array<int, array{qty: float, units: float}> sa_id → qté du sous-ensemble, exemplaires par pièce de la ligne */
    private array $subAssemblyUnits = [];

    /**
     * Toutes les tâches (ligne + sous-ensembles descendants) de la commande,
     * groupées par id de ligne racine. Préchargées en 3 requêtes constantes :
     *   1. descendantIds (CTE récursive)
     *   2. SubAssemblies (pour mapper chaque SA à sa ligne racine)
     *   3. Task::whereIn(order_lines_id) OR whereIn(sub_assembly_id)
     * avec eager-load service / purchaseLines / StockMove.
     *
     * Avant Phase 7, la lecture passait par `$line->task` (relation hasMany
     * order_lines_id) et ignorait toutes les tâches rangées sous un
     * sous-ensemble — heures et coûts du bilan étaient sous-estimés dès qu'une
     * commande utilisait un sous-ensemble.
     *
     * @return array<int, \Illuminate\Support\Collection<int, Task>>
     */
    private function tasksByOrderLine(Orders $order): array
    {
        $lineIds = $order->orderLines()->pluck('id')->map(fn ($x) => (int) $x)->all();
        if (empty($lineIds)) {
            return [];
        }

        $tree = app(SubAssemblyTree::class);
        $descendantIds = $tree->descendantIds('order_lines_id', $lineIds);

        // Phase 11 : chaque SA → ligne racine, par la primitive partagée
        // (SubAssemblyTree::rootMapFor), au lieu de ré-écrire la remontée
        // de chaîne à chaque service.
        $rootLineBySaId = empty($descendantIds)
            ? []
            : $tree->rootMapFor('order_lines_id', $descendantIds);
        $this->subAssemblyUnits = $this->subAssemblyUnits($descendantIds);

        $query = Task::with([
            'service',
            'purchaseLines',
            'StockMove' => fn ($q) => $q->where('typ_move', self::STOCK_MOVE_CONSUMPTION),
        ])->where(function ($q) use ($lineIds, $descendantIds) {
            $q->whereIn('order_lines_id', $lineIds);
            if (!empty($descendantIds)) {
                $q->orWhereIn('sub_assembly_id', $descendantIds);
            }
        });

        $tasksByLine = [];
        foreach ($query->get() as $task) {
            $lineId = $task->order_lines_id
                ? (int) $task->order_lines_id
                : ($rootLineBySaId[(int) $task->sub_assembly_id] ?? null);
            if ($lineId === null) {
                continue; // chaîne cassée : on ignore plutôt que de fausser la somme
            }
            $tasksByLine[$lineId] ??= collect();
            $tasksByLine[$lineId]->push($task);
        }
        return $tasksByLine;
    }

    /**
     * Pour chaque sous-ensemble : sa quantité propre et son nombre d'exemplaires
     * par pièce de la ligne (produit des quantités jusqu'à la racine). Une requête.
     *
     * @param  array<int, int>  $saIds
     * @return array<int, array{qty: float, units: float}>
     */
    private function subAssemblyUnits(array $saIds): array
    {
        if (empty($saIds)) {
            return [];
        }

        $rows = DB::table('sub_assemblies')->whereIn('id', $saIds)
            ->get(['id', 'sub_assembly_id', 'qty'])->keyBy('id');

        $units = [];
        $resolve = function (int $id, array $path = []) use (&$resolve, &$units, $rows): float {
            if (isset($units[$id])) {
                return $units[$id]['units'];
            }
            $row = $rows[$id] ?? null;
            if ($row === null || isset($path[$id])) {
                return 1.0; // boucle en base : on s'arrête là
            }
            $path[$id] = true;
            $qty    = (float) $row->qty;
            $parent = $row->sub_assembly_id ? (int) $row->sub_assembly_id : null;
            $total  = $qty * ($parent !== null && isset($rows[$parent]) ? $resolve($parent, $path) : 1.0);
            $units[$id] = ['qty' => $qty, 'units' => $total];

            return $total;
        };
        foreach ($rows->keys() as $id) {
            $resolve((int) $id);
        }

        return $units;
    }

    /**
     * Quantités prévues d'une tâche pour toute la ligne, comme la marge du devis
     * (QuoteMargin) :
     *   - porteur = la ligne, ou le sous-ensemble de la tâche × ses exemplaires par pièce ;
     *   - opération : sa quantité propre (`planned_qty`, part du porteur), sinon une par exemplaire ;
     *   - nomenclature : `qty` par exemplaire (fraction de tôle, barres…).
     * `Task::TotalCost()` ignore la quantité de nomenclature et, sous un
     * sous-ensemble, retombe sur la quantité de la tâche : le bilan comptait une
     * tôle entière par pièce.
     *
     * @return array{op_qty: float, cost_qty: float}
     */
    private function plannedQuantities(Task $task, float $lineQty): array
    {
        $carrierQty = $lineQty;
        $units      = $lineQty;
        if ($task->sub_assembly_id && isset($this->subAssemblyUnits[(int) $task->sub_assembly_id])) {
            $sa         = $this->subAssemblyUnits[(int) $task->sub_assembly_id];
            $carrierQty = $sa['qty'];
            $units      = $lineQty * $sa['units'];
        }

        $opQty   = $units * $task->lineShare($carrierQty);
        $costQty = in_array((int) $task->type, self::BOM_TYPES, true)
            ? $units * (float) $task->qty
            : $opQty;

        return ['op_qty' => $opQty, 'cost_qty' => $costQty];
    }

    /**
     * Lignes d'achat regroupées (PurchaseTaskGrouping) des opérations : coût reçu
     * réparti au prorata de la fraction de chaque opération. Une requête.
     *
     * @param  array<int>  $taskIds
     * @return array{0: array<int, true>, 1: array<int, float>} ids de lignes regroupées, coût par opération
     */
    private function groupedPurchaseCosts(array $taskIds): array
    {
        if ($taskIds === []) {
            return [[], []];
        }

        $rows = DB::table('purchase_line_tasks as mine')
            ->join('purchase_lines', 'purchase_lines.id', '=', 'mine.purchase_line_id')
            ->join('purchase_line_tasks as total', 'total.purchase_line_id', '=', 'mine.purchase_line_id')
            ->whereNull('purchase_lines.deleted_at')
            ->whereIn('mine.task_id', $taskIds)
            ->groupBy('mine.id', 'mine.task_id', 'mine.qty', 'mine.purchase_line_id',
                'purchase_lines.receipt_qty', 'purchase_lines.selling_price', 'purchase_lines.discount')
            ->get([
                'mine.task_id', 'mine.qty', 'mine.purchase_line_id',
                'purchase_lines.receipt_qty', 'purchase_lines.selling_price', 'purchase_lines.discount',
                DB::raw('SUM(total.qty) as total_qty'),
            ]);

        $lineIds = [];
        $costs   = [];
        foreach ($rows as $row) {
            $lineIds[(int) $row->purchase_line_id] = true;
            $received = (float) $row->receipt_qty * (float) $row->selling_price * (1 - (float) ($row->discount ?? 0) / 100);
            $share    = (float) $row->total_qty > 0 ? (float) $row->qty / (float) $row->total_qty : 0.0;
            $costs[(int) $row->task_id] = ($costs[(int) $row->task_id] ?? 0.0) + round($received * $share, 2);
        }

        return [$lineIds, $costs];
    }

    /**
     * Get the business balance for the given order, grouped by service.
     *
     * Per service:
     *   - total_hours / total_cost / total_price       → planned (from tasks)
     *   - realized_hours / realized_cost               → labour logged (time × hourly rate)
     *   - realized_purchase_cost                       → purchases received (receipt_qty × price)
     *   - realized_stock_cost                          → stock consumed (typ_move=2, qty × component_price)
     *   - realized_price                               → invoiced amount (prorated by task price share)
     *   - difference_hours / difference_cost           → planned − (labour + purchases + stock)
     *
     * Sous-ensembles multi-niveau inclus depuis Phase 7 (tasksByOrderLine).
     */
    public function getBusinessBalance(Orders $order): array
    {
        $orderLines = $order->orderLines()->with(['invoiceLines'])->get();
        $tasksByLine = $this->tasksByOrderLine($order);
        [$groupedLineIds, $groupedCostByTask] = $this->groupedPurchaseCosts(
            collect($tasksByLine)->flatten(1)->pluck('id')->all()
        );

        $businessBalance = [];

        // Track (line_id → service → task price) for invoice proration
        $lineServiceTaskPrice = [];
        $lineTotalTaskPrice   = [];

        foreach ($orderLines as $line) {
            foreach ($tasksByLine[(int) $line->id] ?? collect() as $task) {
                $service = $task->service;
                $svcName = $service ? $service->label : 'Service non défini';

                $planned       = $this->plannedQuantities($task, (float) $line->qty);
                $totalTime     = round($planned['op_qty'] * (float) $task->unit_time + (float) $task->seting_time, 2);
                $totalCost     = round($planned['cost_qty'] * (float) $task->unit_cost, 2);
                $totalPrice    = round($planned['cost_qty'] * (float) $task->unit_price, 2);
                $realizedHours = $task->getTotalLogTime();
                $realizedCost  = $task->getTotalRealizedCost();

                // Realized purchase cost (received qty from PurchaseLines)
                // Ligne regroupée : la part de l'opération, comptée ci-dessous
                $purchaseCost = $groupedCostByTask[(int) $task->id] ?? 0.0;
                foreach ($task->purchaseLines as $pl) {
                    if (isset($groupedLineIds[(int) $pl->id])) {
                        continue;
                    }
                    $qty      = (float) ($pl->receipt_qty ?? 0);
                    $price    = (float) ($pl->selling_price ?? 0);
                    $discount = (float) ($pl->discount ?? 0);
                    $purchaseCost += round($qty * $price * (1 - $discount / 100), 2);
                }

                // Realized stock cost (typ_move=2 stock moves)
                $stockCost = 0.0;
                foreach ($task->StockMove as $move) {
                    $stockCost += round(
                        (float) ($move->qty ?? 0) * (float) ($move->component_price ?? 0),
                        2
                    );
                }

                if (!isset($businessBalance[$svcName])) {
                    $businessBalance[$svcName] = [
                        'total_hours'            => $totalTime,
                        'total_cost'             => $totalCost,
                        'total_price'            => $totalPrice,
                        'realized_hours'         => $realizedHours,
                        'realized_cost'          => $realizedCost,
                        'realized_purchase_cost' => $purchaseCost,
                        'realized_stock_cost'    => $stockCost,
                        'realized_price'         => 0.0,
                        'difference_hours'       => $totalTime - $realizedHours,
                        'difference_cost'        => $totalCost - ($realizedCost + $purchaseCost + $stockCost),
                    ];
                } else {
                    $businessBalance[$svcName]['total_hours']            += $totalTime;
                    $businessBalance[$svcName]['total_cost']             += $totalCost;
                    $businessBalance[$svcName]['total_price']            += $totalPrice;
                    $businessBalance[$svcName]['realized_hours']         += $realizedHours;
                    $businessBalance[$svcName]['realized_cost']          += $realizedCost;
                    $businessBalance[$svcName]['realized_purchase_cost'] += $purchaseCost;
                    $businessBalance[$svcName]['realized_stock_cost']    += $stockCost;
                    $businessBalance[$svcName]['difference_hours']       =
                        $businessBalance[$svcName]['total_hours'] - $businessBalance[$svcName]['realized_hours'];
                    $businessBalance[$svcName]['difference_cost']        =
                        $businessBalance[$svcName]['total_cost']
                        - ($businessBalance[$svcName]['realized_cost']
                            + $businessBalance[$svcName]['realized_purchase_cost']
                            + $businessBalance[$svcName]['realized_stock_cost']);
                }

                $lineServiceTaskPrice[$line->id][$svcName] =
                    ($lineServiceTaskPrice[$line->id][$svcName] ?? 0.0) + $totalPrice;
                $lineTotalTaskPrice[$line->id] =
                    ($lineTotalTaskPrice[$line->id] ?? 0.0) + $totalPrice;
            }
        }

        // Second pass: distribute invoiced amount across services by task price share
        foreach ($orderLines as $line) {
            if (empty($lineServiceTaskPrice[$line->id])) {
                continue;
            }

            $lineInvoiced = 0.0;
            foreach ($line->invoiceLines as $invoiceLine) {
                $qty      = (float) ($invoiceLine->qty ?? 0);
                $price    = (float) ($line->selling_price ?? 0);
                $discount = (float) ($line->discount ?? 0);
                $lineInvoiced += $qty * $price * (1 - $discount / 100);
            }

            $lineTotal = $lineTotalTaskPrice[$line->id] ?? 0.0;

            foreach ($lineServiceTaskPrice[$line->id] as $svcName => $svcPrice) {
                if (!isset($businessBalance[$svcName])) {
                    continue;
                }
                $ratio = $lineTotal > 0 ? $svcPrice / $lineTotal : 0.0;
                $businessBalance[$svcName]['realized_price'] += round($ratio * $lineInvoiced, 2);
            }
        }

        // Add formatted display values
        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $locale   = config('app.locale');

        foreach ($businessBalance as &$balance) {
            $balance['total_display_cost']             = Number::currency($balance['total_cost'],             $currency, $locale);
            $balance['total_display_price']            = Number::currency($balance['total_price'],            $currency, $locale);
            $balance['realized_display_cost']          = Number::currency($balance['realized_cost'],          $currency, $locale);
            $balance['realized_display_purchase_cost'] = Number::currency($balance['realized_purchase_cost'], $currency, $locale);
            $balance['realized_display_stock_cost']    = Number::currency($balance['realized_stock_cost'],    $currency, $locale);
            $balance['realized_display_price']         = Number::currency($balance['realized_price'],         $currency, $locale);
            $balance['difference_display_cost']        = Number::currency($balance['difference_cost'],        $currency, $locale);
        }
        unset($balance);

        return $businessBalance;
    }

    /**
     * Aggregate the per-service business balance into a single totals row.
     */
    public function getBusinessBalanceTotals(array $businessBalance): array
    {
        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $locale   = config('app.locale');

        $totals = [
            'total_hours'            => 0,
            'total_cost'             => 0.0,
            'total_price'            => 0.0,
            'realized_hours'         => 0,
            'realized_cost'          => 0.0,
            'realized_purchase_cost' => 0.0,
            'realized_stock_cost'    => 0.0,
            'realized_price'         => 0.0,
            'difference_hours'       => 0,
            'difference_cost'        => 0.0,
        ];

        foreach ($businessBalance as $details) {
            $totals['total_hours']            += $details['total_hours'];
            $totals['total_cost']             += $details['total_cost'];
            $totals['total_price']            += $details['total_price'];
            $totals['realized_hours']         += $details['realized_hours'];
            $totals['realized_cost']          += $details['realized_cost'];
            $totals['realized_purchase_cost'] += $details['realized_purchase_cost'];
            $totals['realized_stock_cost']    += $details['realized_stock_cost'];
            $totals['realized_price']         += $details['realized_price'];
            $totals['difference_hours']       += $details['difference_hours'];
            $totals['difference_cost']        += $details['difference_cost'];
        }

        $totals['total_display_cost']             = Number::currency($totals['total_cost'],             $currency, $locale);
        $totals['total_display_price']             = Number::currency($totals['total_price'],            $currency, $locale);
        $totals['realized_display_cost']           = Number::currency($totals['realized_cost'],          $currency, $locale);
        $totals['realized_display_purchase_cost']  = Number::currency($totals['realized_purchase_cost'], $currency, $locale);
        $totals['realized_display_stock_cost']     = Number::currency($totals['realized_stock_cost'],    $currency, $locale);
        $totals['realized_display_price']          = Number::currency($totals['realized_price'],         $currency, $locale);
        $totals['difference_display_cost']         = Number::currency($totals['difference_cost'],        $currency, $locale);

        return $totals;
    }

    /**
     * Return a flat list of all stock consumptions (typ_move=2) for the order,
     * enriched with service name and task label for display in the detail card.
     * Sous-ensembles multi-niveau inclus (tasksByOrderLine).
     */
    public function getStockConsumptionDetails(Orders $order): array
    {
        $orderLines  = $order->orderLines()->get();
        $tasksByLine = $this->tasksByOrderLine($order);

        // Les relations StockMove deja chargees par tasksByOrderLine n'ont pas
        // de StockLocationProducts : on le charge en lot sur toutes les tasks.
        $allTaskIds = collect($tasksByLine)->flatten(1)->pluck('id')->filter()->all();
        if (!empty($allTaskIds)) {
            Task::whereIn('id', $allTaskIds)->with([
                'StockMove' => fn ($q) => $q->where('typ_move', self::STOCK_MOVE_CONSUMPTION)
                                             ->with('StockLocationProducts.Product'),
            ])->get()->each(function (Task $fresh) use ($tasksByLine) {
                // Rebind la relation StockMove enrichie sur l'instance deja groupee.
                foreach ($tasksByLine as $tasks) {
                    $same = $tasks->firstWhere('id', $fresh->id);
                    if ($same) {
                        $same->setRelation('StockMove', $fresh->getRelation('StockMove'));
                    }
                }
            });
        }

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $locale   = config('app.locale');

        $rows = [];

        foreach ($orderLines as $line) {
            foreach ($tasksByLine[(int) $line->id] ?? collect() as $task) {
                $svcName = $task->service ? $task->service->label : 'Service non défini';

                foreach ($task->StockMove as $move) {
                    $product = $move->StockLocationProducts?->Product;
                    $qty     = (float) ($move->qty ?? 0);
                    $price   = (float) ($move->component_price ?? 0);
                    $total   = round($qty * $price, 2);

                    $rows[] = [
                        'service'       => $svcName,
                        'task_label'    => $task->label,
                        'product_code'  => $product?->code  ?? '—',
                        'product_label' => $product?->label ?? '—',
                        'qty'           => $qty,
                        'unit_cost'     => $price,
                        'total_cost'    => $total,
                        'tracability'   => $move->tracability ?? '—',
                        'date'          => $move->created_at,
                        'display_unit'  => Number::currency($price,  $currency, $locale),
                        'display_total' => Number::currency($total,  $currency, $locale),
                    ];
                }
            }
        }

        // Sort by service then date
        usort($rows, fn ($a, $b) =>
            [$a['service'], $a['date']] <=> [$b['service'], $b['date']]
        );

        return $rows;
    }
}

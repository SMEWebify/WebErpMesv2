<?php
namespace App\Services;

use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Workflow\Orders;
use App\Services\Planning\SubAssemblyTree;

class OrderCalculatorService
{
    private $order;
    public $TotalPrice;
    public $SubTotal;
    public $VatTotal;

    /** Opérations techniques par ligne, partagées par les quatre graphiques. */
    private ?array $techCutTasksByLineCache = null;

    public function __construct(Orders $order)
    {
        $this->order = $order;
    }

    /**
     * Calculate the total VAT for the order.
     *
     * This function iterates through the order lines, calculates the VAT for each line,
     * and aggregates the VAT amounts by their accounting VAT ID. The result is an array
     * where the keys are the accounting VAT IDs and the values are arrays containing the
     * VAT rate and the total VAT amount for that rate.
     *
     * @return array An associative array where the keys are accounting VAT IDs and the values
     *               are arrays with the VAT rate and the total VAT amount.
     */
    public function getVatTotal()
    {
        $tableauTVA = array();
        $orderLines = $this->order->orderLines->filter->isArticle();
        foreach ($orderLines as $orderLine) {
            $vatRate = optional($orderLine->VAT)['rate'] ?? 0;
            $TotalCurentLine = ($orderLine->qty*$orderLine->selling_price)-($orderLine->qty*$orderLine->selling_price)*($orderLine->discount/100);
            $TotalVATCurentLine = $TotalCurentLine * ($vatRate / 100);
            if(array_key_exists($orderLine->accounting_vats_id, $tableauTVA)){
                $tableauTVA[$orderLine->accounting_vats_id][1] += $TotalVATCurentLine;
            }
            else{
                $tableauTVA[$orderLine->accounting_vats_id] = array($vatRate, $TotalVATCurentLine);
            }
        }
        asort($tableauTVA);
        return $tableauTVA;
    }

    /**
     * Calculate the total price of the order including discounts and VAT.
     *
     * This method iterates through each order line, calculates the line total 
     * by applying the discount, then adds the VAT to get the final line total.
     * It sums up all the line totals to get the overall total price of the order.
     *
     * @return float The total price of the order including discounts and VAT.
     */
    public function getTotalPrice()
    {
        $TotalPrice = 0;
        $orderLines = $this->order->orderLines->filter->isArticle();

        foreach ($orderLines as $orderLine) {
            $vatRate = optional($orderLine->VAT)['rate'] ?? 0;
            $TotalPriceLine = ($orderLine->qty * $orderLine->selling_price)-($orderLine->qty * $orderLine->selling_price)*($orderLine->discount/100);
            $TotalVATPrice = $TotalPriceLine * ($vatRate / 100);
            $TotalPrice += $TotalPriceLine+$TotalVATPrice;
        }
        return $TotalPrice;
    }

    /**
     * Calculate the subtotal for the order.
     *
     * This method iterates through each order line, calculates the line total by multiplying
     * the quantity by the selling price, applies any discount, and sums up the results to get
     * the subtotal for the entire order.
     *
     * @return float The subtotal amount for the order.
     */
    public function getSubTotal()
    {
        $SubTotal = 0;
        $orderLines = $this->order->orderLines->filter->isArticle();
        foreach ($orderLines as $orderLine) {
            $SubTotal += round(
                ($orderLine->qty * $orderLine->selling_price) * (1 - $orderLine->discount / 100),
                2
            );
        }
        return $SubTotal;
    } 

    /**
     * Opérations techniques (type 1/7) par ligne de commande racine, sous-ensembles
     * de toute profondeur compris, chacune avec la quantité cumulée des
     * sous-ensembles traversés (1 pour une opération posée sur la ligne).
     *
     * Une opération rangée sous un sous-ensemble ne porte que `sub_assembly_id`
     * (convention de `SubAssemblyTree`) : lire seulement `TechnicalCut` laissait
     * vides les graphiques d'une commande dont la gamme est dans des sous-ensembles,
     * alors que ceux du devis d'origine (QuoteCalculatorService) les comptaient.
     *
     * @return array<int, array<int, array{task: Task, cum_qty: float}>>
     */
    private function techCutTasksByLine(): array
    {
        if ($this->techCutTasksByLineCache !== null) {
            return $this->techCutTasksByLineCache;
        }

        $lineIds = $this->order->orderLines->filter->isArticle()
            ->pluck('id')->map(fn ($x) => (int) $x)->all();
        if (empty($lineIds)) {
            return $this->techCutTasksByLineCache = [];
        }

        $descendantIds = app(SubAssemblyTree::class)->descendantIds('order_lines_id', $lineIds);

        $saById = empty($descendantIds) ? collect() :
            SubAssembly::whereIn('id', $descendantIds)
                ->get(['id', 'sub_assembly_id', 'order_lines_id', 'qty'])
                ->keyBy('id');

        $rootLineBySaId    = [];
        $cumulativeQtyBySa = [];
        foreach ($saById as $sa) {
            $current = $sa;
            $q = 1.0;
            $depth = 0;
            while ($current !== null && $depth++ < 50) {
                $q *= (float) ($current->qty ?? 1);
                if ($current->order_lines_id) {
                    $rootLineBySaId[$sa->id] = (int) $current->order_lines_id;
                    break;
                }
                $current = $saById->get($current->sub_assembly_id);
            }
            $cumulativeQtyBySa[$sa->id] = $q;
        }

        $directTasks = Task::with('service')
            ->whereIn('order_lines_id', $lineIds)
            ->whereNull('sub_assembly_id')
            ->whereIn('type', [1, 7])
            ->orderBy('ordre')
            ->get();
        $nestedTasks = empty($descendantIds) ? collect() : Task::with('service')
            ->whereIn('sub_assembly_id', $descendantIds)
            ->whereIn('type', [1, 7])
            ->orderBy('ordre')
            ->get();

        $tasksByLine = [];
        foreach ($directTasks as $t) {
            $tasksByLine[(int) $t->order_lines_id][] = ['task' => $t, 'cum_qty' => 1.0];
        }
        foreach ($nestedTasks as $t) {
            $saId = (int) $t->sub_assembly_id;
            $lineId = $rootLineBySaId[$saId] ?? null;
            if ($lineId === null) {
                continue; // chaîne cassée : ignorée plutôt que de fausser la somme
            }
            $tasksByLine[$lineId][] = ['task' => $t, 'cum_qty' => $cumulativeQtyBySa[$saId] ?? 1.0];
        }

        return $this->techCutTasksByLineCache = $tasksByLine;
    }

    /**
     * Somme par poste (libellé de l'opération) d'une valeur des opérations des lignes
     * article : [libellé => [libellé, total, couleur]], triée par total.
     * `$valueFn` reçoit (opération, quantité effective = qté ligne × qté cumulée).
     */
    private function aggregateByService(callable $valueFn): array
    {
        $tableauService = array();
        $tasksByLine = $this->techCutTasksByLine();

        foreach ($this->order->orderLines->filter->isArticle() as $orderLine) {
            foreach ($tasksByLine[(int) $orderLine->id] ?? [] as $row) {
                $task = $row['task'];
                $value = $valueFn($task, (float) $orderLine->qty * $row['cum_qty']);
                if (array_key_exists($task->label, $tableauService)) {
                    $tableauService[$task->label][1] += $value;
                } else {
                    $tableauService[$task->label] = array($task->label, $value, $task->service['color'] ?? null);
                }
            }
        }
        asort($tableauService);
        return $tableauService;
    }

    /**
     * Calculate the total product time by service for the current order.
     *
     * This function iterates through the order lines and their associated technical cuts,
     * calculating the total service product time for each service label. The results are
     * stored in an associative array where the key is the service label and the value is
     * an array containing the service label, total time, and service color.
     *
     * @return array An associative array where the key is the service label and the value
     *               is an array containing the service label, total time, and service color.
     */
    public function getTotalProductTimeByService()
    {
        return $this->aggregateByService(fn (Task $t, float $eff) => (float) $t->unit_time * (float) $t->operationQty($eff));
    }

    /**
     * Calculate the total setting time by service for the current order.
     *
     * This method iterates through the order lines and their associated technical cuts,
     * summing up the setting time for each service. The result is an associative array
     * where the keys are the service labels and the values are arrays containing the
     * service label, total setting time, and service color.
     *
     * @return array An associative array with service labels as keys and arrays containing
     *               the service label, total setting time, and service color as values.
     */
    public function getTotalSettingTimeByService()
    {
        return $this->aggregateByService(fn (Task $t) => (float) $t->seting_time);
    }

    /**
     * Calculate the total cost by service for the current order.
     *
     * This method iterates through the order lines and their associated technical cuts,
     * calculating the total cost for each service based on the unit cost and quantity.
     * It then aggregates these costs by service label and returns an array of services
     * with their total costs and associated colors.
     *
     * @return array An associative array where the keys are service labels and the values
     *               are arrays containing the service label, total cost, and service color.
     */
    public function getTotalCostByService()
    {
        return $this->aggregateByService(fn (Task $t, float $eff) => (float) $t->unit_cost * (float) $t->operationQty($eff));
    }

    /**
     * Calculate the total price by service for the current order.
     *
     * This method iterates through the order lines and their associated technical cuts,
     * calculating the total price for each service based on the unit price and quantity.
     * It then aggregates these totals by service label and returns an array of services
     * with their corresponding total prices and colors.
     *
     * @return array An associative array where the keys are service labels and the values
     *               are arrays containing the service label, total price, and service color.
     */
    public function getTotalPriceByService()
    {
        return $this->aggregateByService(fn (Task $t, float $eff) => (float) $t->unit_price * (float) $t->operationQty($eff));
    }

}
<?php
namespace App\Services;

use App\Models\Accounting\AccountingVat;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Workflow\Quotes;
use App\Services\Planning\SubAssemblyTree;

class QuoteCalculatorService
{
    private $quote;
    private $defaultVat;

    public $TotalPrice;
    public $SubTotal;
    public $VatTotal;

    /**
     * Cache instance : opérations techniques (type 1/7) groupées par id de ligne de
     * devis racine, avec pour chacune sa quantité cumulée par rapport à la racine
     * (produit des qty sous-ensemble sur la chaîne). Précalculé en 3 requêtes
     * (descendantIds + sub_assemblies + tasks), partagé par les 4 charts du devis.
     */
    private ?array $techCutTasksByLineCache = null;

    public function __construct(Quotes $quote)
    {
        $this->quote = $quote;
        $this->defaultVat = AccountingVat::getDefault();
    }

    /**
     * Calculate the total VAT for all quote lines.
     *
     * This function iterates through all quote lines, calculates the VAT for each line,
     * and aggregates the VAT amounts by their respective accounting VAT IDs.
     *
     * @return array An associative array where the keys are accounting VAT IDs and the values are arrays
     *               containing the VAT rate and the total VAT amount for that rate.
     */
    public function getVatTotal()
    {
        $tableauTVA = array();
        $quoteLines = $this->quote->quoteLines->filter->isArticle();
        foreach ($quoteLines as $quoteLine) {
            $vat = $quoteLine->VAT ?? $this->defaultVat;
            $vatRate = $vat->rate ?? 0;
            $vatId = $quoteLine->accounting_vats_id ?? $vat?->id;
            $TotalCurentLine = ($quoteLine->qty*$quoteLine->selling_price)-($quoteLine->qty*$quoteLine->selling_price)*($quoteLine->discount/100);
			$TotalVATCurentLine = $TotalCurentLine * ($vatRate / 100);
            if(array_key_exists($vatId, $tableauTVA)){
                $tableauTVA[$vatId][1] += $TotalVATCurentLine;
            }
            else{
                $tableauTVA[$vatId] = array($vatRate, $TotalVATCurentLine);
            }
        }
        asort($tableauTVA);
        return $tableauTVA;
    }

    /**
     * Calculate the total price of the quote including VAT and discounts.
     *
     * This method iterates through each quote line, calculates the line total
     * by applying the discount and VAT, and sums up the total price.
     *
     * @return float The total price of the quote.
     */
    public function getTotalPrice()
    {
        $TotalPrice = 0;
        $quoteLines = $this->quote->quoteLines->filter->isArticle();
        foreach ($quoteLines as $quoteLine) {
            $vatRate = ($quoteLine->VAT ?? $this->defaultVat)?->rate ?? 0;
            $TotalPriceLine = ($quoteLine->qty * $quoteLine->selling_price)-($quoteLine->qty * $quoteLine->selling_price)*($quoteLine->discount/100);
            $TotalVATPrice = $TotalPriceLine * ($vatRate / 100);
            $TotalPrice += $TotalPriceLine+$TotalVATPrice;
        }
        return $TotalPrice;
    }

    /**
     * Calculate the subtotal for the quote.
     *
     * This method iterates through all quote lines associated with the quote
     * and calculates the subtotal by summing up the total price for each line
     * item. The total price for each line item is calculated by multiplying
     * the quantity by the selling price and then applying any discount.
     *
     * @return float The calculated subtotal for the quote.
     */
    public function getSubTotal()
    {
        $SubTotal = 0;
        $quoteLines = $this->quote->quoteLines->filter->isArticle();
        foreach ($quoteLines as $quoteLine) {
            $SubTotal += round($quoteLine->qty * $quoteLine->selling_price * (1 - $quoteLine->discount / 100), 2);
        }
        return $SubTotal;
    }
    
    /**
     * Précalcul partagé des opérations techniques (type 1/7) par ligne de devis
     * racine, sous-ensembles multi-niveau inclus. Trois requêtes constantes,
     * quelle que soit la profondeur ou le nombre de lignes :
     *   1. CTE récursive sur `sub_assemblies` (SubAssemblyTree::descendantIds)
     *   2. Chargement des SubAssembly pour calculer la qty cumulée par chaîne
     *   3. Chargement des Task en whereIn(quote_lines_id) OR whereIn(sub_assembly_id)
     *
     * Chaque entrée retournée : ['task' => Task, 'cum_qty' => float] où
     * `cum_qty` est le produit des qty des sous-ensembles entre la tâche et
     * la ligne racine (1 pour une tâche directement sur la ligne). Les
     * quatre charts du devis (temps productif, temps de réglage, coût,
     * prix) consomment ce même précalcul.
     */
    private function techCutTasksByLine(): array
    {
        if ($this->techCutTasksByLineCache !== null) {
            return $this->techCutTasksByLineCache;
        }

        $lines = $this->quote->quoteLines->filter->isArticle();
        $lineIds = $lines->pluck('id')->map(fn ($x) => (int) $x)->all();
        if (empty($lineIds)) {
            return $this->techCutTasksByLineCache = [];
        }

        $descendantIds = app(SubAssemblyTree::class)->descendantIds('quote_lines_id', $lineIds);

        // Chaque SubAssembly porte sa `qty` ; on remonte la chaîne pour obtenir
        // la ligne racine et le produit des qty entre le SA et la ligne.
        $saById = empty($descendantIds) ? collect() :
            SubAssembly::whereIn('id', $descendantIds)
                ->get(['id', 'sub_assembly_id', 'quote_lines_id', 'qty'])
                ->keyBy('id');

        $rootLineBySaId    = [];
        $cumulativeQtyBySa = [];
        foreach ($saById as $sa) {
            $current = $sa;
            $q = 1.0;
            $depth = 0;
            while ($current !== null && $depth++ < 50) {
                $q *= (float) ($current->qty ?? 1);
                if ($current->quote_lines_id) {
                    $rootLineBySaId[$sa->id] = (int) $current->quote_lines_id;
                    break;
                }
                $current = $saById->get($current->sub_assembly_id);
            }
            $cumulativeQtyBySa[$sa->id] = $q;
        }

        // Tasks productives (type 1/7) sur toutes les lignes en 2 requêtes :
        // directement sur la ligne (sub_assembly_id null) ou sur un descendant.
        $directTasks = Task::with('service')
            ->whereIn('quote_lines_id', $lineIds)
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
            $tasksByLine[(int) $t->quote_lines_id][] = ['task' => $t, 'cum_qty' => 1.0];
        }
        foreach ($nestedTasks as $t) {
            $saId = (int) $t->sub_assembly_id;
            $lineId = $rootLineBySaId[$saId] ?? null;
            if ($lineId === null) {
                continue; // chaîne cassée : on ignore plutôt que de fausser la somme
            }
            $tasksByLine[$lineId][] = [
                'task'    => $t,
                'cum_qty' => $cumulativeQtyBySa[$saId] ?? 1.0,
            ];
        }

        return $this->techCutTasksByLineCache = $tasksByLine;
    }

    /**
     * Patron commun des quatre agrégations par service ; ne scanne les tâches
     * qu'une fois (via `techCutTasksByLine`) et applique la fonction métier
     * fournie. `$valueFn` reçoit (Task, effectiveLineQty) où effectiveLineQty
     * = qty_ligne × cum_qty (produit des qty des sous-ensembles traversés).
     *
     * @param callable(Task, float): float $valueFn
     * @param bool $usePhp Si vrai, ignore operationQty (temps de réglage).
     */
    private function aggregateByService(callable $valueFn): array
    {
        $tableauService = [];
        $tasksByLine = $this->techCutTasksByLine();

        foreach ($this->quote->quoteLines->filter->isArticle() as $quoteLine) {
            $lineQty = (float) $quoteLine->qty;
            foreach ($tasksByLine[(int) $quoteLine->id] ?? [] as $row) {
                $task = $row['task'];
                $effectiveLineQty = $lineQty * $row['cum_qty'];
                $value = $valueFn($task, $effectiveLineQty);
                if (array_key_exists($task->label, $tableauService)) {
                    $tableauService[$task->label][1] += $value;
                } else {
                    $tableauService[$task->label] = [
                        $task->label,
                        $value,
                        $task->service['color'] ?? null,
                    ];
                }
            }
        }
        asort($tableauService);
        return $tableauService;
    }

    public function getTotalProductTimeByService()
    {
        // Temps productif propagé par operationQty (lot partagé entre deux machines).
        return $this->aggregateByService(
            fn (Task $t, float $eff) => (float) $t->unit_time * (float) $t->operationQty($eff)
        );
    }

    public function getTotalSettingTimeByService()
    {
        // Temps de réglage : indépendant de la quantité, on garde le comportement
        // historique (somme brute des seting_time, y compris sous-ensembles).
        return $this->aggregateByService(
            fn (Task $t) => (float) $t->seting_time
        );
    }

    public function getTotalCostByService()
    {
        return $this->aggregateByService(
            fn (Task $t, float $eff) => (float) $t->unit_cost * (float) $t->operationQty($eff)
        );
    }

    public function getTotalPriceByService()
    {
        return $this->aggregateByService(
            fn (Task $t, float $eff) => (float) $t->unit_price * (float) $t->operationQty($eff)
        );
    }
}
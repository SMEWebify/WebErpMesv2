<?php

namespace App\Services\Affairs;

use App\Models\Planning\Task;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\Purchases;
use App\Models\Workflow\InvoiceLines;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Opportunities;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Services\Planning\SubAssemblyTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Périmètre documentaire d'une affaire : tout ce qui descend de l'opportunité.
 *
 *   opportunité → devis (quotes.opportunities_id)
 *               → commandes (orders.quotes_id)
 *               → lignes de commande → tâches (tasks.order_lines_id)
 *               → lignes d'achat (purchase_lines.tasks_id, ou commande d'achat
 *                 rattachée par son en-tête à l'opportunité, à un devis ou à une
 *                 commande de l'affaire : achats sans tâche)
 *               → factures (invoices.order_id, ou une ligne de facture sur une
 *                 ligne de commande de l'affaire : une facture peut regrouper
 *                 plusieurs commandes et n'a alors pas d'order_id)
 *
 * Un devis créé sans opportunité n'appartient à aucune affaire : il reste un
 * devis courant et n'est jamais rattaché implicitement.
 *
 * Chaque liste d'identifiants est résolue en une requête et mémorisée, pour
 * que la synthèse et la timeline partagent la même définition du périmètre.
 */
class AffairScope
{
    private ?array $quoteIds = null;
    private ?array $orderIds = null;
    private ?array $orderLineIds = null;
    private ?array $taskIds = null;
    private ?array $purchaseLineIds = null;
    private ?array $invoiceIds = null;
    private ?array $subAssemblyIds = null;

    public function __construct(public readonly Opportunities $opportunity)
    {
    }

    /**
     * Tous les sous-ensembles descendants des lignes de commande de l'affaire,
     * à toutes les profondeurs. Résolu via CTE récursive, mémorisé.
     *
     * Les tâches (et par cascade les lignes d'achat) rangées sous un
     * sous-ensemble doivent faire partie du périmètre : sans ça, le bilan
     * d'affaire et la synthèse ignoreraient tout le travail multi-niveau.
     *
     * @return int[]
     */
    public function subAssemblyIds(): array
    {
        return $this->subAssemblyIds ??= $this->orderLineIds() === [] ? [] :
            app(SubAssemblyTree::class)->descendantIds('order_lines_id', $this->orderLineIds());
    }

    /** @return int[] */
    public function quoteIds(): array
    {
        return $this->quoteIds ??= Quotes::query()
            ->where('opportunities_id', $this->opportunity->id)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Commandes client (type 1) issues des devis de l'affaire. @return int[] */
    public function orderIds(): array
    {
        return $this->orderIds ??= $this->quoteIds() === [] ? [] : Orders::query()
            ->whereIn('quotes_id', $this->quoteIds())
            ->where('type', 1)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Lignes article des commandes de l'affaire. @return int[] */
    public function orderLineIds(): array
    {
        return $this->orderLineIds ??= $this->orderIds() === [] ? [] : OrderLines::query()
            ->whereIn('orders_id', $this->orderIds())
            ->articles()
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Tâches de l'affaire : directement sur une ligne de commande, ou sous
     * un sous-ensemble descendant (à toutes les profondeurs).
     *
     * @return int[]
     */
    public function taskIds(): array
    {
        if ($this->taskIds !== null) {
            return $this->taskIds;
        }
        if ($this->orderLineIds() === []) {
            return $this->taskIds = [];
        }
        $subAssemblyIds = $this->subAssemblyIds();
        return $this->taskIds = Task::query()
            ->where(function ($q) use ($subAssemblyIds) {
                $q->whereIn('order_lines_id', $this->orderLineIds());
                if (!empty($subAssemblyIds)) {
                    $q->orWhereIn('sub_assembly_id', $subAssemblyIds);
                }
            })
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return int[] */
    public function purchaseLineIds(): array
    {
        return $this->purchaseLineIds ??= self::purchaseLinesQuery(
            $this->opportunity->id, $this->quoteIds(), $this->orderIds(), $this->taskIds()
        )->pluck('purchase_lines.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Lignes d'achat de l'affaire : sur une de ses tâches, ou d'une commande
     * d'achat rattachée par son en-tête (PurchaseAffairLink).
     *
     * @param int[] $quoteIds
     * @param int[] $orderIds
     * @param int[] $taskIds
     */
    public static function purchaseLinesQuery(int $opportunityId, array $quoteIds, array $orderIds, array $taskIds): Builder
    {
        $linkedPurchases = Purchases::query()->select('id')->where(function ($q) use ($opportunityId, $quoteIds, $orderIds) {
            $q->where('opportunities_id', $opportunityId);
            if ($quoteIds !== []) {
                $q->orWhereIn('quotes_id', $quoteIds);
            }
            if ($orderIds !== []) {
                $q->orWhereIn('orders_id', $orderIds);
            }
        });

        return PurchaseLines::query()->where(function ($q) use ($taskIds, $linkedPurchases) {
            $q->whereIn('purchase_lines.purchases_id', $linkedPurchases);
            if ($taskIds !== []) {
                $q->orWhereIn('purchase_lines.tasks_id', $taskIds)
                    // Ligne regroupée (PurchaseTaskGrouping) : une de ses opérations
                    ->orWhereIn('purchase_lines.id', DB::table('purchase_line_tasks')
                        ->select('purchase_line_id')
                        ->whereNotNull('purchase_line_id')
                        ->whereIn('task_id', $taskIds));
            }
        });
    }

    /** @return int[] */
    public function invoiceIds(): array
    {
        if ($this->invoiceIds !== null) {
            return $this->invoiceIds;
        }
        if ($this->orderIds() === []) {
            return $this->invoiceIds = [];
        }

        return $this->invoiceIds = self::invoicesQuery($this->orderIds(), $this->orderLineIds())
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Factures de l'affaire : rattachées à une de ses commandes, ou portant
     * une ligne sur une de ses lignes de commande (facture multi-commandes).
     *
     * @param int[] $orderIds
     * @param int[] $orderLineIds
     */
    public static function invoicesQuery(array $orderIds, array $orderLineIds): Builder
    {
        return Invoices::query()->where(function ($q) use ($orderIds, $orderLineIds) {
            $q->whereIn('invoices.order_id', $orderIds);
            if ($orderLineIds !== []) {
                $q->orWhereIn('invoices.id', InvoiceLines::query()
                    ->select('invoices_id')
                    ->whereIn('order_line_id', $orderLineIds));
            }
        });
    }
}

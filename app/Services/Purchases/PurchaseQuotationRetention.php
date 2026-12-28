<?php

namespace App\Services\Purchases;

use App\Models\Planning\Task;
use App\Models\Purchases\PurchaseQuotationLines;
use Illuminate\Support\Facades\DB;

/**
 * Réponse fournisseur retenue pour le chiffrage d'un devis.
 *
 * Une ligne de demande de prix posée sur une tâche de devis (pas encore
 * commandé) peut être « retenue » : son prix unitaire devient le coût
 * unitaire de la tâche, donc la marge du devis (QuoteMargin). Une seule ligne
 * retenue par tâche ; en retenir une autre remplace la précédente.
 *
 * Refusé une fois le devis converti ou clos : le coût d'une commande se suit
 * par sa commande d'achat, pas par une demande de prix.
 */
class PurchaseQuotationRetention
{
    /** Statuts de devis où le chiffrage bouge encore : ouvert, envoyé. */
    public const QUOTE_EDITABLE = [1, 2];

    /** Raison du refus (clé de purchase_affair.retain_refused.*), null si possible. */
    public function blockingReason(PurchaseQuotationLines $line): ?string
    {
        // Ligne regroupée (PurchaseTaskGrouping) : chacune de ses opérations doit s'y prêter
        $tasks = $this->tasksOf($line);

        if ($tasks->isEmpty() || $tasks->contains(fn (Task $task) => ! $task->quote_lines_id || $task->order_lines_id)) {
            return 'not_quote_task';
        }

        // Offre remplacée par un indice suivant : c'est le prix du dernier qui compte
        if ($line->purchaseQuotation?->isSuperseded()) {
            return 'superseded';
        }

        foreach ($tasks as $task) {
            $quoteLine = $task->QuoteLines;
            if (! $quoteLine || $quoteLine->orderLine()->exists()) {
                return 'converted';
            }

            if (! in_array((int) $quoteLine->quote?->statu, self::QUOTE_EDITABLE, true)) {
                return 'quote_closed';
            }
        }

        return null;
    }

    /** @return \Illuminate\Support\Collection<int, Task> */
    private function tasksOf(PurchaseQuotationLines $line)
    {
        $ids = app(PurchaseTaskGrouping::class)->taskIds($line);
        if ($ids === []) {
            return collect();
        }

        return count($ids) === 1 && $line->tasks
            ? collect([$line->tasks])
            : Task::whereIn('id', $ids)->get();
    }

    /**
     * Retient la ligne : coût unitaire de la tâche = prix de la ligne.
     *
     * @throws \DomainException refus (message traduit)
     */
    public function retain(PurchaseQuotationLines $line): Task
    {
        if ($reason = $this->blockingReason($line)) {
            throw new \DomainException(__('purchase_affair.retain_refused.' . $reason));
        }

        return DB::transaction(function () use ($line) {
            $tasks = $this->tasksOf($line);
            $taskIds = $tasks->pluck('id')->all();

            // Une seule ligne retenue par opération, groupée ou non
            PurchaseQuotationLines::query()
                ->where(fn ($q) => $q
                    ->whereIn('tasks_id', $taskIds)
                    ->orWhereIn('id', DB::table('purchase_line_tasks')
                        ->whereNotNull('purchase_quotation_line_id')
                        ->whereIn('task_id', $taskIds)
                        ->select('purchase_quotation_line_id')))
                ->whereKeyNot($line->id)
                ->whereNotNull('retained_at')
                ->update(['retained_at' => null]);

            $line->forceFill(['retained_at' => now()])->save();

            // Coût unitaire = prix d'un article : vaut pour chaque opération du groupe
            foreach ($tasks as $task) {
                $task->unit_cost = $line->unit_price;
                $task->save();
            }

            return $tasks->firstWhere('id', $line->tasks_id) ?? $tasks->first();
        });
    }
}

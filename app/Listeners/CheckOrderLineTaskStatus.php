<?php

namespace App\Listeners;

use App\Events\TaskChangeStatu;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Workflow\OrderLines;
use App\Services\Planning\SubAssemblyTree;
use Illuminate\Support\Facades\Cache;

class CheckOrderLineTaskStatus
{
    /**
     * Recalcule order_lines.tasks_status en fonction de l'état des tâches.
     *
     *   1 = No task     — aucune tâche attachée
     *   2 = Created     — au moins une tâche, mais aucune démarrée
     *   3 = In progress — au moins une tâche démarrée ou terminée
     *   4 = Finished    — toutes les tâches terminées
     *
     * Volontairement synchrone : opération légère (3 counts + 1 update) et
     * critique pour l'UI (badge dans /orders/{id}/show). Un worker absent en
     * dev ne doit pas laisser la ligne bloquée sur un statut périmé.
     */
    public function handle(TaskChangeStatu $event): void
    {
        $task = Task::find($event->taskId);
        if (! $task) {
            return;
        }

        // Phase 9 : pointage sur une tâche de sous-ensemble doit aussi synchroniser
        // la ligne de commande racine. Avant, on sortait en silence et la ligne
        // restait figée à « No task » dès qu'elle n'avait que des tâches dans SA.
        $orderLineId = $task->order_lines_id
            ? (int) $task->order_lines_id
            : self::rootOrderLineIdFor($task);

        if ($orderLineId === null) {
            return;
        }

        self::syncOrderLine($orderLineId);
    }

    /**
     * Remonte la chaîne sub_assembly_id → sub_assembly_id → … jusqu'à trouver
     * la ligne de commande racine. Renvoie null si la chaîne est orpheline ou
     * descend d'un devis / article (hors scope de tasks_status).
     */
    private static function rootOrderLineIdFor(Task $task): ?int
    {
        $sa = $task->sub_assembly_id ? SubAssembly::find($task->sub_assembly_id) : null;
        $depth = 0;
        while ($sa !== null && $depth++ < 50) {
            if ($sa->order_lines_id) {
                return (int) $sa->order_lines_id;
            }
            if ($sa->quote_lines_id || $sa->products_id) {
                return null; // racine non-commande : pas de tasks_status à recalculer
            }
            $sa = $sa->sub_assembly_id ? SubAssembly::find($sa->sub_assembly_id) : null;
        }
        return null;
    }

    /**
     * Point d'entrée réutilisable, appelable après une suppression de tâche
     * (où l'event TaskChangeStatu n'a pas de sens : plus de tâche à référencer).
     *
     * Phase 9 : les comptages incluent les tâches rangées sous un sous-ensemble
     * descendant (à toutes profondeurs) via SubAssemblyTree::descendantIds.
     */
    public static function syncOrderLine(int $orderLineId): void
    {
        $finishedStatusId = Cache::rememberForever(
            'status_finished_id',
            fn () => Status::where('title', 'Finished')->value('id'),
        );

        $subAssemblyIds = app(SubAssemblyTree::class)->descendantIds('order_lines_id', [$orderLineId]);
        $scopedWhere = function ($q) use ($orderLineId, $subAssemblyIds) {
            $q->where('order_lines_id', $orderLineId);
            if (!empty($subAssemblyIds)) {
                $q->orWhereIn('sub_assembly_id', $subAssemblyIds);
            }
        };

        $totalCount = Task::where($scopedWhere)->count();

        if ($totalCount === 0) {
            $newStatus = 1;
        } else {
            $finishedCount = Task::where($scopedWhere)
                ->where('status_id', $finishedStatusId)
                ->count();

            if ($finishedCount === $totalCount) {
                $newStatus = 4;
            } else {
                // Seul le premier statut de la table (order = min) est
                // considéré "non démarré". Tout le reste vaut "En cours".
                $initialStatusId = Cache::rememberForever(
                    'status_initial_id',
                    fn () => Status::orderBy('order')->value('id'),
                );

                $startedCount = Task::where($scopedWhere)
                    ->where('status_id', '<>', $initialStatusId)
                    ->count();

                $newStatus = $startedCount > 0 ? 3 : 2;
            }
        }

        OrderLines::find($orderLineId)?->update(['tasks_status' => $newStatus]);
    }
}

<?php

namespace App\Services\Purchases;

use App\Models\Planning\Task;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseLineTask;
use App\Models\Purchases\PurchaseQuotationLines;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Regroupement des fractions d'un même article sur une seule ligne d'achat.
 *
 * Nest4Quote envoie la part de tôle de chaque pièce (0,0019 tôle). Arrondie au-dessus
 * opération par opération (`Task::purchaseQty()`), chaque pièce demandait une tôle
 * entière : 8 pièces = 8 tôles au lieu d'une. Les opérations matière (types 2-6, 8)
 * de même article, même unité et même coût unitaire dont la quantité n'est pas
 * entière sont donc additionnées, puis arrondies **une fois** au-dessus.
 *
 * La ligne garde `tasks_id` = première opération du groupe (ce qui lit `tasks_id`
 * continue de marcher) ; toutes les opérations, première comprise, sont rangées
 * dans `purchase_line_tasks` avec leur fraction. Une quantité entière, un seul
 * élément, une sous-traitance (type 7) : une ligne par opération, comme avant.
 */
class PurchaseTaskGrouping
{
    /** Types de poste matière / fourniture (MethodsServices) qu'on peut additionner. */
    public const MATERIAL_TYPES = [2, 3, 4, 5, 6, 8];

    /**
     * Groupes dans l'ordre des opérations reçues.
     *
     * @param  iterable<Task>  $tasks
     * @return list<array{tasks: list<Task>, shares: array<int, float>, qty: int}>
     */
    public function group(iterable $tasks): array
    {
        $groups = [];

        foreach ($tasks as $task) {
            $key = $this->groupKey($task) ?? 'task-' . $task->id;

            $groups[$key] ??= ['tasks' => [], 'shares' => []];
            $groups[$key]['tasks'][]            = $task;
            $groups[$key]['shares'][$task->id] = $this->requiredQty($task);
        }

        return array_values(array_map(function (array $group) {
            $group['qty'] = count($group['tasks']) === 1
                ? $group['tasks'][0]->purchaseQty()
                : $this->qtyFor($group['tasks']);

            return $group;
        }, $groups));
    }

    /**
     * Quantité à acheter pour des opérations regroupées : fractions additionnées,
     * arrondies une seule fois au-dessus.
     *
     * @param  iterable<Task>  $tasks
     */
    public function qtyFor(iterable $tasks): int
    {
        $sum = 0.0;
        foreach ($tasks as $task) {
            $sum += $this->requiredQty($task);
        }

        return (int) ceil(round($sum, 6));
    }

    /** Clé de regroupement, null si l'opération reste seule sur sa ligne. */
    public function groupKey(Task $task): ?string
    {
        if (! $task->component_id) {
            return null;
        }

        $type = (int) ($task->type ?: $task->service?->type);
        if (! in_array($type, self::MATERIAL_TYPES, true)) {
            return null;
        }

        $required = $this->requiredQty($task);
        if ($required <= 0 || floor($required) === $required) {
            return null;
        }

        return implode('|', [
            (int) $task->component_id,
            (int) $task->methods_units_id,
            number_format((float) $task->unit_cost, 6, '.', ''),
        ]);
    }

    /** Quantité de l'article attendue par l'opération, sans le bruit des flottants. */
    public function requiredQty(Task $task): float
    {
        return round((float) $task->getQualityRequiredAttribute(), 6);
    }

    /**
     * Range les opérations d'un groupe sur sa ligne (rien pour une opération seule).
     *
     * @param  array{tasks: list<Task>, shares: array<int, float>}  $group
     */
    public function attach(PurchaseLines|PurchaseQuotationLines $line, array $group): void
    {
        if (count($group['tasks']) < 2) {
            return;
        }

        $column = $line instanceof PurchaseLines ? 'purchase_line_id' : 'purchase_quotation_line_id';
        foreach ($group['shares'] as $taskId => $qty) {
            PurchaseLineTask::create([$column => $line->id, 'task_id' => $taskId, 'qty' => $qty]);
        }
    }

    /**
     * Recopie les opérations d'une ligne regroupée sur une autre (demande de prix →
     * commande d'achat, nouvel indice d'offre).
     */
    public function copy(PurchaseLines|PurchaseQuotationLines $from, PurchaseLines|PurchaseQuotationLines $to): void
    {
        $column = $to instanceof PurchaseLines ? 'purchase_line_id' : 'purchase_quotation_line_id';
        foreach ($from->groupedTasks()->get(['task_id', 'qty']) as $row) {
            PurchaseLineTask::create([$column => $to->id, 'task_id' => $row->task_id, 'qty' => $row->qty]);
        }
    }

    /**
     * Opérations couvertes par une ligne : celles du groupe, sinon sa seule tâche.
     *
     * @return list<int>
     */
    public function taskIds(PurchaseLines|PurchaseQuotationLines $line): array
    {
        $grouped = $line->groupedTasks()->pluck('task_id')->map(fn ($id) => (int) $id)->all();
        if ($grouped !== []) {
            return $grouped;
        }

        return $line->tasks_id ? [(int) $line->tasks_id] : [];
    }

    /**
     * Opérations couvertes par plusieurs lignes d'achat, en une requête.
     *
     * @param  Collection<int, int|null>  $taskByLine  id de ligne => tasks_id
     * @return array<int, list<int>> id de ligne => ids d'opération
     */
    public function taskIdsByPurchaseLine(Collection $taskByLine): array
    {
        $grouped = $taskByLine->isEmpty() ? collect() : DB::table('purchase_line_tasks')
            ->whereIn('purchase_line_id', $taskByLine->keys()->all())
            ->get(['purchase_line_id', 'task_id'])
            ->groupBy('purchase_line_id');

        $result = [];
        foreach ($taskByLine as $lineId => $taskId) {
            $ids = isset($grouped[$lineId])
                ? $grouped[$lineId]->pluck('task_id')->map(fn ($id) => (int) $id)->all()
                : ($taskId ? [(int) $taskId] : []);
            $result[(int) $lineId] = $ids;
        }

        return $result;
    }
}

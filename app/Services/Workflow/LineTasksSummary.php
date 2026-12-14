<?php

namespace App\Services\Workflow;

use App\Models\Planning\Task;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * Fenêtre « Tâches » d'une ligne de devis ou de commande : valeurs unitaires de
 * chaque tâche et montants pour une pièce de la ligne (règle du prix calculé,
 * `Task::perPartAmount()`), regroupés en opérations et matière.
 */
class LineTasksSummary
{
    /**
     * @param  Collection<int, Task>  $tasks  service chargé
     * @param  float|int|string|null  $lineQty
     * @return array{tasks: Collection, part_totals: array}
     */
    public static function build(Collection $tasks, $lineQty, string $currency, string $locale): array
    {
        $money = fn (?float $v) => $v === null ? null : Number::currency($v, $currency, $locale);
        $sum = ['operations' => 0.0, 'materials' => 0.0, 'cost' => 0.0];

        $rows = $tasks->map(function (Task $t) use ($lineQty, $money, &$sum) {
            $group = in_array((int) $t->type, [1, 7], true) ? 'operations' : 'materials';
            $partCost = $t->perPartAmount('unit_cost', $lineQty);
            $partPrice = $t->perPartAmount('unit_price', $lineQty);

            $sum[$group] += $partPrice ?? 0;
            $sum['cost'] += $partCost ?? 0;

            return [
                'id'         => $t->id,
                'ordre'      => $t->ordre,
                'label'      => $t->label,
                'group'      => $group,
                'service'    => $t->service ? [
                    'label'   => $t->service->label,
                    'color'   => $t->service->color,
                    'picture' => $t->service->picture,
                ] : null,
                'total_time' => $t->TotalTime(),
                'qty'        => $t->qty,
                'unit_price' => $money((float) $t->unit_price),
                'unit_cost'  => $money((float) $t->unit_cost),
                'margin'     => $t->unit_cost > 0 ? $t->Margin() : null,
                'part_cost'  => $money($partCost),
                'part_price' => $money($partPrice),
            ];
        });

        return [
            'tasks'       => $rows->values(),
            'part_totals' => [
                'operations' => $money($sum['operations']),
                'materials'  => $money($sum['materials']),
                'cost'       => $money($sum['cost']),
                'price'      => $money($sum['operations'] + $sum['materials']),
            ],
        ];
    }
}

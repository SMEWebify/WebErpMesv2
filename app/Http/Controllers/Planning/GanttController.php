<?php

namespace App\Http\Controllers\Planning;

use Illuminate\Http\Request;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Workflow\Orders;
use App\Models\Workflow\OrderLines;
use App\Http\Controllers\Controller;
use App\Services\Planning\DependencyEdge;
use App\Services\Planning\DependencyGraph;
use App\Services\Planning\SubAssemblyTree;
use App\Services\Production\ProductionRelease;
use Illuminate\Database\Eloquent\Builder;

class GanttController extends Controller
{
    /** Profondeur applicative max d'imbrication des SAs (cohérent avec SubAssemblyTree). */
    private const MAX_SA_DEPTH = 5;

    public function index(Request $request)
    {
        // Phase 8 : compte aussi les tâches des sous-ensembles sans date.
        $countTaskNullDate = Task::whereNull('end_date')
            ->where(function (Builder $query) {
                $query->whereNotNull('order_lines_id')
                      ->orWhereNotNull('sub_assembly_id');
            })
            ->where(function (Builder $query) {
                $query->where('tasks.type', 1)->orWhere('tasks.type', 7);
            })
            ->count();

        $orderList = Orders::orderBy('created_at', 'desc')->get(['id', 'code', 'label']);

        $orderId = $request->input('order_id');

        return view('workflow/gantt-index', compact('countTaskNullDate', 'orderList', 'orderId'));
    }

    public function getTasksByOrder(int $order_id)
    {
        $order = Orders::with([
            'orderLines' => function ($q) {
                $q->orderBy('ordre');
            },
        ])->findOrFail($order_id);

        $formattedTasks = [];

        // Root bar: the order itself
        $formattedTasks[] = [
            'id'           => 'order_' . $order->id,
            'label'        => '#' . $order->code . ($order->label ? ' — ' . $order->label : ''),
            'resource'     => 'Order',
            'start_date'   => $order->created_at ? new \DateTime($order->created_at) : null,
            'end_date'     => null,
            'duration'     => null,
            'progress'     => 0,
            'dependencies' => null,
        ];

        // Bon pour fabrication : signalé sur la barre de la ligne quand il est exigé.
        $flagUnreleased = ProductionRelease::enabled();
        $linksEnabled = (bool) config('planning.dependencies_enabled', true);
        $saTree = app(SubAssemblyTree::class);

        foreach ($order->orderLines as $orderLine) {

            $previousId = 'order_' . $order->id;
            $unreleased = $flagUnreleased && $orderLine->released_for_production_at === null;

            // Bar for the order line
            $formattedTasks[] = [
                'id'           => 'ol_' . $orderLine->id,
                'label'        => '#' . $orderLine->id . ' ' . $orderLine->label
                    . ($unreleased ? ' ' . __('production_release.gantt_unreleased') : ''),
                'resource'     => 'Order Line',
                'start_date'   => $orderLine->created_at ? new \DateTime($orderLine->created_at) : null,
                'end_date'     => $orderLine->delivery_date ? new \DateTime($orderLine->delivery_date) : null,
                'duration'     => null,
                'progress'     => $orderLine->getAveragePercentProgressTaskAttribute(),
                'dependencies' => $previousId,
            ];

            // Tasks of this order line (type 1 or 7), ordered by ordre.
            // Phase 8 : sous-ensembles multi-niveau inclus via descendantIds.
            $subAssemblyIds = $saTree->descendantIds('order_lines_id', [$orderLine->id]);
            $tasks = Task::with(['service', 'predecessorLinks'])
                ->where(function (Builder $q) use ($orderLine, $subAssemblyIds) {
                    $q->where('order_lines_id', $orderLine->id);
                    if (!empty($subAssemblyIds)) {
                        $q->orWhereIn('sub_assembly_id', $subAssemblyIds);
                    }
                })
                ->where(function (Builder $query) {
                    $query->where('tasks.type', 1)->orWhere('tasks.type', 7);
                })
                ->orderBy('ordre')
                ->orderBy('id')
                ->get();
            Task::preloadLineQuantities($tasks);

            // Flèches = liens effectifs du calcul des dates (CalculateTaskDates) :
            // liens saisis, puis liens implicites induits par la hiérarchie des
            // sous-ensembles (Phase 12), sinon l'opération précédente. Liens
            // désactivés : chaîne.
            if (! $linksEnabled) {
                $tasks->each(fn (Task $task) => $task->setRelation('predecessorLinks', collect()));
            }
            $virtualEdges = $linksEnabled ? $saTree->virtualAssemblyEdges($tasks) : [];
            $graph = DependencyGraph::fromTasks($tasks, $virtualEdges);

            // Phase 12 : barres « sous-ensemble » insérées entre la ligne et ses
            // tâches, pour montrer visuellement la hiérarchie et son span. Vert
            // dégradé par profondeur (depth 1 = foncé, 5 = très clair). La barre
            // n'a pas de dépendance métier : c'est un indicateur visuel, les
            // flèches continuent de relier des tâches.
            $saBars = $this->subAssemblyBars($orderLine, $subAssemblyIds, $graph->tasks());
            foreach ($saBars as $bar) {
                $formattedTasks[] = $bar;
            }

            foreach ($graph->tasks() as $id => $task) {
                $from = array_map(fn (DependencyEdge $edge) => 'task_' . $edge->from, $graph->incoming($id));

                $formattedTasks[] = [
                    'id'           => 'task_' . $task->id,
                    'label'        => '#' . $task->id . ' — ' . $task->label,
                    'resource'     => $task->service?->name ?? null,
                    'start_date'   => $task->start_date ? new \DateTime($task->start_date) : null,
                    'end_date'     => $task->end_date ? new \DateTime($task->end_date) : null,
                    'duration'     => $task->TotalTime(),
                    'progress'     => $task->progress(),
                    // Sans amont saisi ni virtuel, l'opération part de la ligne
                    // de commande (reliure visuelle habituelle).
                    'dependencies' => $from !== [] ? implode(',', array_unique($from)) : 'ol_' . $orderLine->id,
                ];
            }
        }

        return response()->json(['data' => $formattedTasks]);
    }

    /**
     * Barres « sous-ensemble » d'une ligne de commande, enveloppant par SA la
     * plage min(start) → max(end) des tâches de son sous-arbre. Une barre par
     * SA touché par au moins une tâche, triée par profondeur puis par ordre.
     * Rien pour une ligne sans sous-ensemble (format identique à avant Phase 12).
     *
     * @param  array<int,int>              $subAssemblyIds  descendance (CTE)
     * @param  array<int, Task>            $tasks           tâches déjà en main
     * @return array<int, array<string,mixed>>
     */
    private function subAssemblyBars(OrderLines $orderLine, array $subAssemblyIds, array $tasks): array
    {
        if (empty($subAssemblyIds)) {
            return [];
        }

        $sas = SubAssembly::whereIn('id', $subAssemblyIds)
            ->get(['id', 'sub_assembly_id', 'order_lines_id', 'ordre', 'code', 'label'])
            ->keyBy('id');
        if ($sas->isEmpty()) {
            return [];
        }

        // Profondeur de chaque SA depuis la ligne (1 = SA direct de la ligne).
        $depthOf = [];
        $compute = function (int $saId) use (&$compute, &$depthOf, $sas): int {
            if (isset($depthOf[$saId])) {
                return $depthOf[$saId];
            }
            $sa = $sas->get($saId);
            if ($sa === null) {
                return $depthOf[$saId] = 0;
            }
            if ($sa->order_lines_id) {
                return $depthOf[$saId] = 1;
            }
            if ($sa->sub_assembly_id) {
                return $depthOf[$saId] = min(self::MAX_SA_DEPTH, 1 + $compute((int) $sa->sub_assembly_id));
            }
            return $depthOf[$saId] = 0;
        };

        // Ensemble des tâches rangées sous chaque SA (direct + descendants).
        // Pour récupérer min/max dates. Les tâches sans date sont ignorées.
        $saSubtree = [];
        foreach ($sas as $sa) {
            $saSubtree[(int) $sa->id] = [(int) $sa->id];
        }
        // Chaque SA récupère les ids de son sous-arbre : on remonte depuis chaque
        // SA pour l'ajouter à ses ancêtres (couvre toutes profondeurs).
        foreach ($sas as $sa) {
            $current = $sa->sub_assembly_id ? (int) $sa->sub_assembly_id : null;
            $depth = 0;
            while ($current !== null && $depth++ < self::MAX_SA_DEPTH) {
                $saSubtree[$current][] = (int) $sa->id;
                $parent = $sas->get($current);
                $current = $parent && $parent->sub_assembly_id ? (int) $parent->sub_assembly_id : null;
            }
        }

        // Index tâches par sub_assembly_id direct (pour span des SAs).
        $tasksBySa = [];
        foreach ($tasks as $t) {
            if ($t->sub_assembly_id) {
                $tasksBySa[(int) $t->sub_assembly_id][] = $t;
            }
        }

        $bars = [];
        foreach ($sas as $sa) {
            $saId = (int) $sa->id;
            $depth = $compute($saId);
            if ($depth < 1) {
                continue;
            }

            // Span : min start / max end sur toutes les tâches du sous-arbre.
            $start = null;
            $end = null;
            foreach ($saSubtree[$saId] ?? [] as $descendantId) {
                foreach ($tasksBySa[$descendantId] ?? [] as $t) {
                    if ($t->start_date) {
                        $s = new \DateTime($t->start_date);
                        if ($start === null || $s < $start) {
                            $start = $s;
                        }
                    }
                    if ($t->end_date) {
                        $e = new \DateTime($t->end_date);
                        if ($end === null || $e > $end) {
                            $end = $e;
                        }
                    }
                }
            }

            $label = str_repeat('↳ ', $depth - 1)
                . '📦 ' . ($sa->code ?: ('SA#' . $saId))
                . ($sa->label ? ' — ' . $sa->label : '');

            // Dépendance visuelle : SA racine → barre ligne, SA imbriqué →
            // barre du SA parent. Pas de rôle planification (c'est le graphe
            // des tâches qui tient la logique).
            $dependsOn = $sa->sub_assembly_id
                ? 'sa_' . (int) $sa->sub_assembly_id
                : 'ol_' . $orderLine->id;

            $bars[] = [
                'id'           => 'sa_' . $saId,
                'label'        => $label,
                'resource'     => 'Sub-assembly L' . $depth,
                'start_date'   => $start,
                'end_date'     => $end,
                'duration'     => null,
                'progress'     => 0,
                'dependencies' => $dependsOn,
                'depth'        => $depth,
            ];
        }

        // Tri : profondeur croissante (racines d'abord), puis ordre, puis id.
        usort($bars, fn ($a, $b) => [$a['depth'], $a['id']] <=> [$b['depth'], $b['id']]);

        return $bars;
    }
}

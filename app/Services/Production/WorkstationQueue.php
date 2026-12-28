<?php

namespace App\Services\Production;

use App\Models\Methods\MethodsRessources;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\Workflow\OrderLines;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * File d'attente d'un poste (écran « Poste » de l'atelier) : opérations non
 * terminées des commandes en cours, affectées à la ressource, ou sans ressource
 * sur son poste de charge. Ce qui tourne d'abord, puis l'ordre du planning.
 * Lecture seule, requêtes en nombre constant ; quantités seulement (pas de temps).
 */
class WorkstationQueue
{
    /** Commandes dont les opérations s'affichent : ouverte, en cours, livrée en partie. */
    public const ORDER_STATUSES = [1, 2, 3];

    public const LIMIT = 50;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function for(MethodsRessources $resource): Collection
    {
        $finishedId = Status::where('title', 'Finished')->value('id');
        $activeLines = OrderLines::whereHas('order', fn ($q) => $q->whereIn('statu', self::ORDER_STATUSES))->select('id');

        $tasks = Task::with([
            'OrderLines:id,orders_id,label,qty,product_id',
            'OrderLines.order:id,code',
            'OrderLines.Product:id,code,label',
            'SubAssembly:id,order_lines_id,qty,child_id',
            'SubAssembly.OrderLines:id,orders_id,label,qty',
            'SubAssembly.OrderLines.order:id,code',
            'SubAssembly.Child:id,code,label',
            'status:id,title',
        ])
            ->when($finishedId, fn ($q) => $q->where('status_id', '!=', $finishedId))
            ->where(fn ($q) => $q
                ->whereIn('order_lines_id', $activeLines)
                ->orWhereIn('sub_assembly_id', SubAssembly::whereIn('order_lines_id', $activeLines)->select('id')))
            ->where(fn ($q) => $q
                ->whereHas('resources', fn ($r) => $r->where('methods_ressources.id', $resource->id))
                // Sans ressource affectée : proposée sur les postes de son poste de charge.
                ->orWhere(fn ($w) => $w->whereDoesntHave('resources')
                    ->where('methods_services_id', $resource->methods_services_id)))
            ->get();
        Task::preloadLineQuantities($tasks);

        if ($tasks->isEmpty()) {
            return collect();
        }

        $ids = $tasks->pluck('id');
        $good = TaskActivities::whereIn('task_id', $ids)
            ->where('type', TaskActivities::TYPE_DECLARE_GOOD)
            ->groupBy('task_id')
            ->pluck(DB::raw('SUM(good_qt)'), 'task_id');
        $running = $this->running($ids);
        $today = Carbon::today();

        return $tasks->map(function (Task $task) use ($good, $running, $today) {
            $line = $task->OrderLines ?? $task->SubAssembly?->OrderLines;
            $part = $task->OrderLines?->Product ?? $task->SubAssembly?->Child;
            $end = $task->end_date ? Carbon::parse($task->end_date) : null;
            $start = $task->start_date ? Carbon::parse($task->start_date) : null;

            return [
                'id'        => $task->id,
                'label'     => $task->label,
                'ordre'     => $task->ordre,
                'order'     => $line?->order?->code,
                'part'      => $part ? trim($part->code . ' ' . $part->label) : $line?->label,
                'required'  => (float) $task->getQualityRequiredAttribute(),
                'good'      => (float) ($good[$task->id] ?? 0),
                'status'    => $task->status?->title,
                'start'     => $start,
                'end'       => $end,
                'late'      => $end !== null && $end->lt($today),
                'running'   => $running[$task->id] ?? null,
            ];
        })
            ->sort(fn ($a, $b) => [$a['running'] === null, $a['start'] === null, $a['start'], $a['end'] === null, $a['end'], $a['id']]
                <=> [$b['running'] === null, $b['start'] === null, $b['start'], $b['end'] === null, $b['end'], $b['id']])
            ->take(self::LIMIT)
            ->values();
    }

    /**
     * Opérations dont une session est ouverte (un départ non refermé) : nom de
     * l'opérateur du dernier départ.
     *
     * @return array<int, string>
     */
    private function running(Collection $taskIds): array
    {
        $open = DB::table('task_activities')
            ->whereIn('task_id', $taskIds)
            ->whereIn('type', [TaskActivities::TYPE_START, TaskActivities::TYPE_END, TaskActivities::TYPE_FINISH])
            ->groupBy('task_id')
            ->havingRaw('SUM(CASE WHEN type = ? THEN 1 ELSE -1 END) > 0', [TaskActivities::TYPE_START])
            ->pluck('task_id');

        if ($open->isEmpty()) {
            return [];
        }

        return TaskActivities::with('user:id,name')
            ->whereIn('task_id', $open)
            ->where('type', TaskActivities::TYPE_START)
            ->orderByDesc('timestamp')
            ->get(['id', 'task_id', 'user_id', 'timestamp'])
            ->unique('task_id')
            ->mapWithKeys(fn ($start) => [(int) $start->task_id => $start->user?->name ?? '—'])
            ->all();
    }
}

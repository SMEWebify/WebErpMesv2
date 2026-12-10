<?php

namespace App\Services\Production;

use App\Models\Methods\MethodsServices;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\User;
use App\Services\TaskService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * « + du temps » de l'écran tâche : l'opérateur ajoute une durée qu'il a oublié
 * de pointer. Écrite comme une vraie paire START → END datée dans le passé
 * (source `manual_add`) : temps passé, TRS, export paie, rapports atelier, coût
 * réel la comptent sans rien changer à leur lecture.
 *
 * Placement : le créneau finit maintenant, ou juste avant le pointage le plus
 * récent de l'opérateur qu'il chevaucherait (toutes tâches confondues), jamais
 * plus loin que LOOKBACK_HOURS. Refus si la paire ne compterait pas exactement
 * la durée demandée sur la tâche (fin de tâche ou fin orpheline dans le créneau).
 */
class ManualTimeEntry
{
    /** Durées proposées à l'écran, en minutes. */
    public const PRESETS = [15, 30, 60, 120];

    /** Durée maximale d'un ajout, en minutes. */
    public const MAX_MINUTES = 720;

    /** Le créneau ne remonte pas plus loin que ça avant maintenant. */
    private const LOOKBACK_HOURS = 24;

    /** Tâches pointées par l'opérateur depuis ce nombre de jours : lues pour éviter les chevauchements. */
    private const RECENT_DAYS = 8;

    private const TIME_TYPES = [
        TaskActivities::TYPE_START,
        TaskActivities::TYPE_END,
        TaskActivities::TYPE_FINISH,
    ];

    public function __construct(private readonly TaskService $tasks) {}

    /**
     * @return array{start: Carbon, end: Carbon}
     *
     * @throws ManualTimeEntryException
     */
    public function add(Task $task, User $user, int $minutes): array
    {
        if ($minutes < 1 || $minutes > self::MAX_MINUTES) {
            throw new ManualTimeEntryException(__('manual_time.invalid_duration', ['max' => self::MAX_MINUTES]));
        }

        $task->loadMissing('service');
        if (! $task->order_lines_id || (int) ($task->service?->type) !== MethodsServices::TYPE_PRODUCTIVE) {
            throw new ManualTimeEntryException(__('manual_time.not_productive'));
        }

        return DB::transaction(function () use ($task, $user, $minutes) {
            // Deux ajouts simultanés du même opérateur ne se placent pas au même endroit.
            User::whereKey($user->getKey())->lockForUpdate()->first();

            $now      = Carbon::now()->startOfSecond();
            $duration = $minutes * 60;

            [$start, $end] = $this->place($this->busySessions((int) $user->getKey(), $now), $duration, $now);

            $resourceId = $this->tasks->resolveResourceId($task->getKey());
            $this->assertCountsExactly($task, (int) $user->getKey(), $resourceId, $start, $end, $now, $duration);

            $this->tasks->recordTaskActivity($task->getKey(), TaskActivities::TYPE_START, 0, 0, '', (int) $user->getKey(), $start, TaskActivities::SOURCE_MANUAL_ADD);
            $this->tasks->recordTaskActivity($task->getKey(), TaskActivities::TYPE_END, 0, 0, '', (int) $user->getKey(), $end, TaskActivities::SOURCE_MANUAL_ADD);

            return ['start' => $start, 'end' => $end];
        });
    }

    /**
     * Sessions de l'opérateur sur les tâches qu'il a pointées récemment, appariées
     * tâche par tâche comme le temps passé (une fin de tâche par un autre compte).
     *
     * @return list<array{task_id:int, start:Carbon, end:Carbon, open:bool}>
     */
    private function busySessions(int $userId, Carbon $now): array
    {
        $taskIds = TaskActivities::query()
            ->where('user_id', $userId)
            ->whereIn('type', self::TIME_TYPES)
            ->where('timestamp', '>=', $now->copy()->subDays(self::RECENT_DAYS))
            ->distinct()
            ->pluck('task_id');

        if ($taskIds->isEmpty()) {
            return [];
        }

        $activities = TaskActivities::query()
            ->whereIn('task_id', $taskIds)
            ->whereIn('type', self::TIME_TYPES)
            ->orderBy('task_id')
            ->orderBy('timestamp')
            ->orderBy('id')
            ->get(['id', 'task_id', 'type', 'timestamp', 'user_id', 'methods_ressources_id']);

        $busy = [];
        foreach ($activities->groupBy('task_id') as $taskId => $list) {
            foreach (Task::sessionsFrom($list, $now) as $session) {
                if (explode('|', $session['key'])[0] === (string) $userId) {
                    $busy[] = ['task_id' => (int) $taskId] + $session;
                }
            }
        }

        return $busy;
    }

    /**
     * Créneau le plus récent de $duration secondes, fini au plus tard maintenant,
     * qui ne chevauche aucune session de l'opérateur.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function place(array $busy, int $duration, Carbon $now): array
    {
        $floor = $now->copy()->subHours(self::LOOKBACK_HOURS);
        $end   = $now->copy();

        while (true) {
            $start = $end->copy()->subSeconds($duration);
            if ($start->lt($floor)) {
                throw new ManualTimeEntryException($this->noSlotMessage($busy, $duration));
            }

            $overlap = null;
            foreach ($busy as $session) {
                if ($session['start']->lt($end) && $session['end']->gt($start)
                    && ($overlap === null || $session['start']->gt($overlap['start']))) {
                    $overlap = $session;
                }
            }

            if ($overlap === null) {
                return [$start, $end];
            }

            // Une seconde avant le début du pointage existant : à horodatage égal,
            // notre FIN passerait après son START et lui volerait son début.
            $end = $overlap['start']->copy()->subSecond();
        }
    }

    private function noSlotMessage(array $busy, int $duration): string
    {
        $open = collect($busy)->where('open', true)->sortBy(fn ($s) => $s['start']->getTimestamp())->first();
        $label = self::formatMinutes(intdiv($duration, 60));

        if ($open) {
            $task = Task::find($open['task_id']);

            return __('manual_time.no_slot_open', [
                'duration' => $label,
                'task'     => $task ? trim('#' . $task->id . ' ' . ($task->label ?? '')) : '#' . $open['task_id'],
                'since'    => $open['start']->format('d/m H:i'),
            ]);
        }

        return __('manual_time.no_slot', ['duration' => $label, 'hours' => self::LOOKBACK_HOURS]);
    }

    /** La paire ajoutée doit ajouter exactement $duration au temps passé de la tâche. */
    private function assertCountsExactly(Task $task, int $userId, ?int $resourceId, Carbon $start, Carbon $end, Carbon $now, int $duration): void
    {
        $activities = TaskActivities::query()
            ->where('task_id', $task->getKey())
            ->whereIn('type', self::TIME_TYPES)
            ->orderBy('timestamp')
            ->orderBy('id')
            ->get(['id', 'type', 'timestamp', 'user_id', 'methods_ressources_id']);

        $pair = [
            (object) ['id' => PHP_INT_MAX - 1, 'type' => TaskActivities::TYPE_START, 'timestamp' => $start, 'user_id' => $userId, 'methods_ressources_id' => $resourceId],
            (object) ['id' => PHP_INT_MAX, 'type' => TaskActivities::TYPE_END, 'timestamp' => $end, 'user_id' => $userId, 'methods_ressources_id' => $resourceId],
        ];

        $with = $activities->all();
        array_push($with, ...$pair);
        usort($with, fn ($a, $b) => [Carbon::parse($a->timestamp)->getTimestamp(), $a->id] <=> [Carbon::parse($b->timestamp)->getTimestamp(), $b->id]);

        $added = Task::workedSecondsFrom($with, $now) - Task::workedSecondsFrom($activities, $now);
        if ($added !== $duration) {
            throw new ManualTimeEntryException(__('manual_time.conflict'));
        }
    }

    public static function formatMinutes(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes . ' min';
        }

        $hours = intdiv($minutes, 60);
        $rest  = $minutes % 60;

        return $rest === 0 ? $hours . ' h' : sprintf('%d h %02d', $hours, $rest);
    }
}

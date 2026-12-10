<?php

namespace Tests\Feature\Production;

use App\Models\Companies\Companies;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\Products\Products;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * « + du temps » de l'écran tâche (ManualTimeEntry) : une vraie paire START → END
 * datée dans le passé, placée sans chevaucher les pointages de l'opérateur.
 */
class ManualTimeEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private MethodsServices $bending;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        $this->travelTo(Carbon::parse('2026-12-10 14:00:00'));

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        \App\Models\Methods\MethodsUnits::factory()->create();
        \App\Models\Methods\MethodsFamilies::factory()->create();
        foreach (['Open', 'Started', 'In progress', 'Finished'] as $order => $title) {
            Status::create(['title' => $title, 'order' => $order]);
        }
        $this->bending = MethodsServices::factory()->create(['code' => 'PLI', 'label' => 'Pliage', 'type' => MethodsServices::TYPE_PRODUCTIVE]);
    }

    private function task(?MethodsServices $service = null): Task
    {
        $order = Orders::factory()->create(['companies_id' => Companies::factory()->create()->id, 'type' => 1, 'statu' => 1]);
        $orderLine = OrderLines::factory()->create([
            'orders_id' => $order->id, 'product_id' => Products::factory()->create()->id, 'qty' => 10,
            'delivered_qty' => 0, 'invoiced_qty' => 0, 'delivery_status' => 1, 'invoice_status' => 1,
            'line_type' => 'article', 'ind' => 'A',
        ]);

        return Task::factory()->create([
            'order_lines_id' => $orderLine->id, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'methods_services_id' => ($service ?? $this->bending)->id, 'type' => 1, 'ordre' => 20, 'code' => 'PLI',
            'status_id' => Status::where('title', 'Open')->value('id'),
        ]);
    }

    private function activity(Task $task, int $type, string $at, ?User $user = null): void
    {
        TaskActivities::create([
            'task_id' => $task->id, 'user_id' => ($user ?? $this->user)->id, 'type' => $type,
            'timestamp' => Carbon::parse($at), 'good_qt' => 0, 'bad_qt' => 0,
        ]);
    }

    private function addTime(Task $task, int $minutes)
    {
        return $this->postJson(route('production.task.statu.api.add_time', ['id' => $task->id]), ['minutes' => $minutes]);
    }

    /** @return list<array{0:int,1:string,2:?string}> type, horodatage, source */
    private function added(Task $task): array
    {
        return TaskActivities::where('task_id', $task->id)->where('source', TaskActivities::SOURCE_MANUAL_ADD)
            ->orderBy('id')->get()
            ->map(fn ($a) => [(int) $a->type, Carbon::parse($a->timestamp)->format('H:i:s'), $a->source])
            ->all();
    }

    public function test_time_ends_now_and_is_counted(): void
    {
        $task = $this->task();

        $this->addTime($task, 30)->assertOk()->assertJsonPath('start', Carbon::parse('2026-12-10 13:30:00')->toIso8601String());

        $this->assertSame([
            [TaskActivities::TYPE_START, '13:30:00', 'manual_add'],
            [TaskActivities::TYPE_END, '14:00:00', 'manual_add'],
        ], $this->added($task));
        $this->assertSame(1800, $task->fresh()->getTotalLogSeconds());
        // Le statut de la tâche n'est pas touché.
        $this->assertSame('Open', $task->fresh()->status->title);
    }

    public function test_time_is_placed_before_a_running_session(): void
    {
        $task = $this->task();
        $this->activity($task, TaskActivities::TYPE_START, '2026-12-10 13:00:00');

        $this->addTime($task, 30)->assertOk();

        $this->assertSame([
            [TaskActivities::TYPE_START, '12:29:59', 'manual_add'],
            [TaskActivities::TYPE_END, '12:59:59', 'manual_add'],
        ], $this->added($task));
        // Session en cours (1 h) + 30 min ajoutées : rien de la session n'est perdu.
        $this->assertSame(3600 + 1800, $task->fresh()->getTotalLogSeconds());
    }

    public function test_sessions_on_other_tasks_are_skipped(): void
    {
        $other = $this->task();
        $this->activity($other, TaskActivities::TYPE_START, '2026-12-10 13:00:00');
        $this->activity($other, TaskActivities::TYPE_END, '2026-12-10 13:50:00');
        $task = $this->task();

        $this->addTime($task, 15)->assertOk();

        // 13:50 → 14:00 ne suffit pas pour 15 min : placé avant 13:00.
        $this->assertSame([
            [TaskActivities::TYPE_START, '12:44:59', 'manual_add'],
            [TaskActivities::TYPE_END, '12:59:59', 'manual_add'],
        ], $this->added($task));
    }

    public function test_an_open_session_left_for_days_is_reported(): void
    {
        $other = $this->task();
        $this->activity($other, TaskActivities::TYPE_START, '2026-12-08 08:00:00');
        $task = $this->task();

        $this->addTime($task, 30)->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, '08/12 08:00'));
        $this->assertSame([], $this->added($task));
    }

    public function test_other_operators_do_not_block(): void
    {
        $task = $this->task();
        $colleague = User::factory()->create();
        $this->activity($task, TaskActivities::TYPE_START, '2026-12-10 13:00:00', $colleague);

        $this->addTime($task, 30)->assertOk();

        $this->assertSame([
            [TaskActivities::TYPE_START, '13:30:00', 'manual_add'],
            [TaskActivities::TYPE_END, '14:00:00', 'manual_add'],
        ], $this->added($task));
        $this->assertSame(3600 + 1800, $task->fresh()->getTotalLogSeconds());
    }

    public function test_a_finish_inside_the_slot_is_refused(): void
    {
        $task = $this->task();
        // Fin de tâche par le bureau, sans pointage de l'opérateur.
        $this->activity($task, TaskActivities::TYPE_FINISH, '2026-12-10 13:45:00', User::factory()->create());

        $this->addTime($task, 30)->assertStatus(422);
        $this->assertSame([], $this->added($task));
    }

    public function test_a_finished_task_accepts_time_after_its_end(): void
    {
        $task = $this->task();
        $this->activity($task, TaskActivities::TYPE_FINISH, '2026-12-10 09:00:00');

        $this->addTime($task, 60)->assertOk();
        $this->assertSame(3600, $task->fresh()->getTotalLogSeconds());
    }

    public function test_non_productive_operations_and_invalid_durations_are_refused(): void
    {
        $purchase = MethodsServices::factory()->create(['code' => 'ACH', 'label' => 'Achat', 'type' => 6]);

        $this->addTime($this->task($purchase), 30)->assertStatus(422);
        $this->addTime($this->task(), 0)->assertStatus(422);
        $this->addTime($this->task(), 721)->assertStatus(422);
        $this->assertSame(0, TaskActivities::where('source', TaskActivities::SOURCE_MANUAL_ADD)->count());
    }

    public function test_production_release_blocks_like_play(): void
    {
        config(['production.require_release' => true]);
        $task = $this->task();

        $this->addTime($task, 30)->assertStatus(422)->assertJsonPath('production_release', false);
        $this->assertSame([], $this->added($task));
    }

    public function test_sessions_from_matches_worked_seconds(): void
    {
        $now = Carbon::parse('2026-12-10 14:00:00');
        $acts = [
            (object) ['type' => 1, 'timestamp' => '2026-12-10 08:00:00', 'user_id' => 1, 'methods_ressources_id' => null],
            (object) ['type' => 1, 'timestamp' => '2026-12-10 08:30:00', 'user_id' => 2, 'methods_ressources_id' => null],
            (object) ['type' => 2, 'timestamp' => '2026-12-10 09:00:00', 'user_id' => 1, 'methods_ressources_id' => null],
            (object) ['type' => 1, 'timestamp' => '2026-12-10 13:00:00', 'user_id' => 1, 'methods_ressources_id' => null],
        ];

        $sessions = Task::sessionsFrom($acts, $now);

        $this->assertCount(3, $sessions);
        $this->assertSame(3600 + 5.5 * 3600 + 3600, (float) Task::workedSecondsFrom($acts, $now));
        $this->assertTrue(collect($sessions)->where('open', true)->count() === 2);
    }
}

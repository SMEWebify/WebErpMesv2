<?php

namespace Tests\Feature;

use App\Jobs\CalculateTaskDates;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\TaskDateCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Calcul des dates de tâches sur une base migrée.
 *
 * La ligne de commande ne porte pas de date de début : c'est la première
 * tâche qui la reçoit. L'ASAP triait et s'ancrait sur une colonne
 * `order_lines.start_date` qu'aucune migration ne crée, et le job échouait
 * dès qu'une ligne était à planifier (issue #1200).
 */
class CalculateTaskDatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        \App\Models\Methods\MethodsUnits::factory()->create();
        \App\Models\Methods\MethodsFamilies::factory()->create();
        Status::create(['title' => 'Open', 'order' => 1]);
    }

    private function makeLineWithTask(): Task
    {
        $order = Orders::factory()->create();
        $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'tasks_status' => 1]);

        return Task::factory()->create([
            'order_lines_id'  => $line->id,
            'quote_lines_id'  => null,
            'products_id'     => null,
            'type'            => 1,
            'not_recalculate' => 0,
            'ordre'           => 10,
        ]);
    }

    public function test_asap_plans_from_now_without_an_order_line_start_date(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 9, 0, 0)); // lundi 9h

        try {
            $task = $this->makeLineWithTask();

            (new CalculateTaskDates(null, TaskDateCalculator::DIRECTION_ASAP))->handle();

            $task->refresh();
            $this->assertNotNull($task->start_date);
            $this->assertNotNull($task->end_date);
            $this->assertTrue(Carbon::parse($task->start_date)->gte(Carbon::now()));
            $this->assertTrue(Carbon::parse($task->end_date)->gt(Carbon::parse($task->start_date)));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_alap_still_plans_from_the_internal_delay(): void
    {
        $task = $this->makeLineWithTask();

        (new CalculateTaskDates(null, TaskDateCalculator::DIRECTION_ALAP))->handle();

        $this->assertNotNull($task->refresh()->end_date);
    }

    /**
     * Phase 8 : une tâche rangée sous un sous-ensemble multi-niveau doit être
     * ordonnancée par CalculateTaskDates comme une tâche directe de la ligne.
     * Avant Phase 8, FiniteCapacityScheduler::chainOrderLine ne regardait que
     * `$line->Task` (relation order_lines_id) et laissait les tâches des
     * sous-ensembles sans start_date / end_date.
     */
    public function test_asap_plans_tasks_rangees_sous_un_sub_assembly(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 9, 0, 0));
        try {
            $order = Orders::factory()->create();
            $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'tasks_status' => 1]);

            // Racine de la chaîne : porte order_lines_id. Enfant : seulement sub_assembly_id.
            $saRoot  = \App\Models\Planning\SubAssembly::create([
                'ordre' => 10, 'order_lines_id' => $line->id, 'label' => 'A',
                'qty' => 1, 'unit_price' => 0,
            ]);
            $saChild = \App\Models\Planning\SubAssembly::create([
                'ordre' => 10, 'sub_assembly_id' => $saRoot->id, 'label' => 'A1',
                'qty' => 1, 'unit_price' => 0,
            ]);

            $taskLine = Task::factory()->create([
                'order_lines_id'  => $line->id, 'quote_lines_id' => null, 'products_id' => null,
                'type' => 1, 'not_recalculate' => 0, 'ordre' => 10,
            ]);
            $taskSaRoot = Task::factory()->create([
                'sub_assembly_id' => $saRoot->id, 'order_lines_id' => null, 'quote_lines_id' => null,
                'products_id' => null, 'type' => 1, 'not_recalculate' => 0, 'ordre' => 20,
            ]);
            $taskSaChild = Task::factory()->create([
                'sub_assembly_id' => $saChild->id, 'order_lines_id' => null, 'quote_lines_id' => null,
                'products_id' => null, 'type' => 1, 'not_recalculate' => 0, 'ordre' => 30,
            ]);

            (new CalculateTaskDates(null, TaskDateCalculator::DIRECTION_ASAP))->handle();

            $this->assertNotNull($taskLine->refresh()->start_date);
            $this->assertNotNull($taskSaRoot->refresh()->start_date, 'Tâche du sous-ensemble racine non ordonnancée');
            $this->assertNotNull($taskSaChild->refresh()->start_date, 'Tâche du sous-sous-ensemble non ordonnancée');
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Phase 12 : une opération d'assemblage au niveau de la ligne doit se
     * placer APRÈS les opérations des sous-ensembles qu'elle consomme, sur
     * toute la profondeur. Sans virtual edges + bascule systématique vers
     * `chainOrderLineWithDependencies` sur les lignes à SA, le scheduler
     * plaçait la Soudure avant les Découpes des pièces.
     */
    public function test_asap_plans_the_parent_assembly_after_its_nested_sub_assembly_tasks(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 9, 0, 0));
        try {
            $order = Orders::factory()->create();
            $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'tasks_status' => 1]);

            // Trois niveaux : OL → SA racine → SA imbriqué.
            $saRoot  = \App\Models\Planning\SubAssembly::create([
                'ordre' => 1, 'order_lines_id' => $line->id, 'label' => 'Platine',
                'qty' => 1, 'unit_price' => 0,
            ]);
            $saChild = \App\Models\Planning\SubAssembly::create([
                'ordre' => 1, 'sub_assembly_id' => $saRoot->id, 'label' => 'Patte',
                'qty' => 1, 'unit_price' => 0,
            ]);

            // Niveau 2 (le plus profond) : découpe de la patte.
            $decoupePatte = Task::factory()->create([
                'sub_assembly_id' => $saChild->id, 'order_lines_id' => null,
                'quote_lines_id' => null, 'products_id' => null,
                'type' => 1, 'not_recalculate' => 0, 'ordre' => 10,
            ]);
            // Niveau 1 : assemblage de la patte dans la platine (consomme la patte).
            $soudurePlatine = Task::factory()->create([
                'sub_assembly_id' => $saRoot->id, 'order_lines_id' => null,
                'quote_lines_id' => null, 'products_id' => null,
                'type' => 1, 'not_recalculate' => 0, 'ordre' => 100,
            ]);
            // Niveau 0 (ligne) : soudure finale, consomme la platine assemblée.
            $soudureFinale = Task::factory()->create([
                'order_lines_id' => $line->id, 'quote_lines_id' => null, 'products_id' => null,
                'type' => 1, 'not_recalculate' => 0, 'ordre' => 100,
            ]);

            (new CalculateTaskDates(null, TaskDateCalculator::DIRECTION_ASAP))->handle();

            $decoupePatte->refresh();
            $soudurePlatine->refresh();
            $soudureFinale->refresh();

            $this->assertNotNull($decoupePatte->end_date);
            $this->assertNotNull($soudurePlatine->start_date);
            $this->assertNotNull($soudureFinale->start_date);

            // Niveau le plus profond termine avant l'assemblage intermédiaire,
            // qui termine avant la soudure finale au niveau ligne.
            $this->assertTrue(
                Carbon::parse($decoupePatte->end_date)->lte(Carbon::parse($soudurePlatine->start_date)),
                'Découpe (niveau 2) doit finir avant soudure platine (niveau 1)',
            );
            $this->assertTrue(
                Carbon::parse($soudurePlatine->end_date)->lte(Carbon::parse($soudureFinale->start_date)),
                'Soudure platine (niveau 1) doit finir avant soudure finale (niveau 0)',
            );
        } finally {
            Carbon::setTestNow();
        }
    }
}

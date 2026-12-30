<?php

namespace Tests\Feature\Planning;

use App\Jobs\CalculateTaskDates;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use App\Services\OrderBusinessBalanceService;
use App\Services\TaskDateCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quantité vue par une tâche rangée sous un sous-ensemble.
 *
 * `Task::GetOrderQtyLine()` retombait sur la `qty` propre de la tâche (1 par
 * défaut à la saisie) au lieu de « quantité de la ligne × quantités des
 * sous-ensembles traversés » : le planning de charge, la durée planifiée et la
 * quantité à acheter ignoraient la quantité commandée. Le bilan d'affaire, qui
 * fait déjà son propre calcul, ne doit pas compter deux fois.
 */
class SubAssemblyTaskQuantityTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    private MethodsServices $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        $user = User::factory()->create();
        $user->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'planning-menu', 'guard_name' => 'web']));
        $this->actingAs($user);

        \App\Models\Methods\MethodsUnits::factory()->create();
        \App\Models\Methods\MethodsFamilies::factory()->create();
        Status::create(['title' => 'Open', 'order' => 1]);
        $this->service = MethodsServices::factory()->create(['type' => 1, 'label' => 'Découpe']);
    }

    /** Ligne de 10 pièces → sous-ensemble ×2 → sous-sous-ensemble ×3. */
    private function orderTree(): array
    {
        $order = Orders::factory()->create();
        $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'tasks_status' => 1, 'qty' => 10]);
        $root  = SubAssembly::create(['ordre' => 1, 'order_lines_id' => $line->id, 'label' => 'Platine', 'qty' => 2, 'unit_price' => 0]);
        $child = SubAssembly::create(['ordre' => 1, 'sub_assembly_id' => $root->id, 'label' => 'Patte', 'qty' => 3, 'unit_price' => 0]);

        return [$order, $line, $root, $child];
    }

    private function task(array $attrs): Task
    {
        return Task::factory()->create(array_merge([
            'order_lines_id' => null, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'type' => 1, 'not_recalculate' => 0, 'ordre' => 10,
            'qty' => 1, 'planned_qty' => null, 'unit_time' => 1, 'seting_time' => 0.5,
            'methods_services_id' => $this->service->id,
        ], $attrs));
    }

    public function test_an_operation_under_nested_sub_assemblies_takes_the_ordered_quantity(): void
    {
        [, $line, $root, $child] = $this->orderTree();

        $direct = $this->task(['order_lines_id' => $line->id]);
        $level1 = $this->task(['sub_assembly_id' => $root->id]);
        $level2 = $this->task(['sub_assembly_id' => $child->id]);

        $this->assertSame(10.5, (float) $direct->TotalTime(), 'Tâche directe inchangée');
        $this->assertEqualsWithDelta(20.0, $level1->GetOrderQtyLine(), 0.0001);  // 10 × 2
        $this->assertSame(20.5, (float) $level1->TotalTime());
        $this->assertEqualsWithDelta(60.0, $level2->GetOrderQtyLine(), 0.0001);  // 10 × 2 × 3
        $this->assertSame(60.5, (float) $level2->TotalTime());
    }

    public function test_a_material_under_a_sub_assembly_buys_qty_per_copy_times_copies(): void
    {
        [, , , $child] = $this->orderTree();

        // 3 pièces par exemplaire, 60 exemplaires : avant, qty × qty = 9.
        $material = $this->task(['sub_assembly_id' => $child->id, 'type' => 2, 'qty' => 3]);

        $this->assertSame(180, $material->purchaseQty());
    }

    public function test_load_planning_shows_the_sub_assembly_hours(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 9, 0, 0));
        try {
            [$order, , $root] = $this->orderTree();
            $level1 = $this->task(['sub_assembly_id' => $root->id]);

            (new CalculateTaskDates($order->id, TaskDateCalculator::DIRECTION_ASAP))->handle();
            $level1->refresh();

            // Durée planifiée = 20,5 h ouvrées, plus seulement 1,5 h.
            $this->assertNotNull($level1->end_date);
            $this->assertTrue(Carbon::parse($level1->end_date)->gt(Carbon::parse($level1->start_date)->addDay()));

            $response = $this->getJson(route('production.load.planning.data', [
                'start_date' => '2026-10-01', 'end_date' => '2026-12-31',
            ]))->assertOk();

            $hours = array_sum($response->json('hoursPerRowDay.' . $this->service->id) ?? []);
            $this->assertEqualsWithDelta(20.5, $hours, 0.0001);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_business_balance_is_not_multiplied_twice(): void
    {
        [$order, $line, $root] = $this->orderTree();
        $this->task(['order_lines_id' => $line->id]);   // 10,5 h
        $this->task(['sub_assembly_id' => $root->id]);  // 20,5 h

        $balance = app(OrderBusinessBalanceService::class)->getBusinessBalance($order);

        $this->assertEqualsWithDelta(31.0, $balance['Découpe']['total_hours'], 0.0001);
    }

    public function test_a_quote_sub_assembly_uses_the_quote_line_quantity(): void
    {
        $quote = Quotes::factory()->create();
        $line  = QuoteLines::factory()->create(['quotes_id' => $quote->id, 'qty' => 4]);
        $sa    = SubAssembly::create(['ordre' => 1, 'quote_lines_id' => $line->id, 'label' => 'A', 'qty' => 5, 'unit_price' => 0]);

        $task = $this->task(['sub_assembly_id' => $sa->id]);

        $this->assertEqualsWithDelta(20.0, $task->GetOrderQtyLine(), 0.0001);
    }

    public function test_an_article_routing_sub_assembly_keeps_the_task_quantity(): void
    {
        $product = \App\Models\Products\Products::factory()->create();
        $sa = SubAssembly::create(['ordre' => 1, 'products_id' => $product->id, 'label' => 'A', 'qty' => 5, 'unit_price' => 0]);

        $task = $this->task(['sub_assembly_id' => $sa->id, 'qty' => 7]);

        $this->assertEqualsWithDelta(7.0, $task->GetOrderQtyLine(), 0.0001);
    }

    public function test_preloading_resolves_a_whole_collection_without_a_query_per_task(): void
    {
        [, , $root, $child] = $this->orderTree();
        foreach (range(1, 6) as $i) {
            $this->task(['sub_assembly_id' => $i % 2 ? $root->id : $child->id, 'ordre' => $i]);
        }

        $tasks = Task::whereNotNull('sub_assembly_id')->get();

        DB::enableQueryLog();
        Task::preloadLineQuantities($tasks);
        $preloadQueries = count(DB::getQueryLog());
        DB::flushQueryLog();

        $total = $tasks->sum(fn (Task $task) => $task->TotalTime());
        $readQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // 2 niveaux de sous-ensembles + 1 lecture des lignes racines.
        $this->assertLessThanOrEqual(4, $preloadQueries);
        $this->assertSame(0, $readQueries);
        $this->assertEqualsWithDelta(3 * 20.5 + 3 * 60.5, $total, 0.0001);
    }

    /**
     * Avancement d'une commande (fiche, Gantt) : les tâches de sous-ensemble ne
     * remontent plus leur quantité une à une, et l'avancement d'une ligne n'est
     * calculé qu'une fois. Il reste une lecture du temps pointé par tâche.
     */
    public function test_order_progress_reads_sub_assembly_quantities_once(): void
    {
        $count = function (int $tasks): int {
            [$order, , , $child] = $this->orderTree();
            for ($i = 0; $i < $tasks; $i++) {
                $this->task(['sub_assembly_id' => $child->id, 'ordre' => 10 + $i]);
            }
            $order = Orders::find($order->id);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $order->average_percent_progress_lines;
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $one = $count(1);
        $eleven = $count(11);

        // Une seule requête par tâche en plus (temps pointé) ; avant : huit
        $this->assertLessThanOrEqual(10, $eleven - $one);
    }

    public function test_preloading_an_article_routing_sub_assembly_is_not_looked_up_again(): void
    {
        $product = \App\Models\Products\Products::factory()->create();
        $sa = SubAssembly::create(['ordre' => 1, 'products_id' => $product->id, 'label' => 'A', 'qty' => 5, 'unit_price' => 0]);
        foreach (range(1, 4) as $i) {
            $this->task(['sub_assembly_id' => $sa->id, 'qty' => 7, 'ordre' => $i]);
        }

        $tasks = Task::whereNotNull('sub_assembly_id')->get();
        Task::preloadLineQuantities($tasks);

        DB::enableQueryLog();
        $quantities = $tasks->map(fn (Task $task) => $task->GetOrderQtyLine())->all();
        $readQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame([7.0, 7.0, 7.0, 7.0], $quantities);
        $this->assertSame(0, $readQueries);
    }

    public function test_resource_hours_indicator_counts_the_sub_assembly_quantity(): void
    {
        [, , $root] = $this->orderTree();
        $resource = \App\Models\Methods\MethodsRessources::factory()->create(['label' => 'Laser 1']);
        $this->task(['sub_assembly_id' => $root->id])->resources()->attach($resource->id); // 20,5 h

        \Illuminate\Support\Facades\Cache::forget('task_resource_hours');
        $hours = app(\App\Services\TaskKPIService::class)->getResourceHours();

        $this->assertEqualsWithDelta(20.5, $hours['Laser 1'] ?? 0, 0.0001);
    }
}

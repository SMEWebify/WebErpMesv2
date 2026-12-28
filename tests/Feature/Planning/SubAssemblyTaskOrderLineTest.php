<?php

namespace Tests\Feature\Planning;

use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Services\Planning\SubAssemblyTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Une opération de sous-ensemble ne porte que `sub_assembly_id` : sa commande
 * se retrouve en remontant la chaîne. Avant, l'écran tâche la prenait pour une
 * tâche de devis (aucune action possible) et les écrans d'achat (attente de
 * réception, fiche réception, attente de facture) l'affichaient « Générique ».
 */
class SubAssemblyTaskOrderLineTest extends TestCase
{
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
        $this->actingAs(User::factory()->create());

        \App\Models\Methods\MethodsUnits::factory()->create();
        \App\Models\Methods\MethodsFamilies::factory()->create();
        Status::create(['title' => 'Open', 'order' => 1]);
        $this->service = MethodsServices::factory()->create(['type' => 3, 'label' => 'Matière']);
    }

    private function task(array $attrs): Task
    {
        return Task::factory()->create(array_merge([
            'order_lines_id' => null, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'type' => 3, 'ordre' => 10, 'qty' => 1, 'methods_services_id' => $this->service->id,
        ], $attrs));
    }

    /** @return array{0: Orders, 1: OrderLines, 2: Task, 3: Task} ligne, tâche directe, tâche de sous-sous-ensemble */
    private function orderTree(): array
    {
        $order = Orders::factory()->create();
        $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 4]);
        $root  = SubAssembly::create(['ordre' => 1, 'order_lines_id' => $line->id, 'label' => 'Châssis', 'qty' => 1, 'unit_price' => 0]);
        $child = SubAssembly::create(['ordre' => 1, 'sub_assembly_id' => $root->id, 'label' => 'Patte', 'qty' => 2, 'unit_price' => 0]);

        return [$order, $line, $this->task(['order_lines_id' => $line->id]), $this->task(['sub_assembly_id' => $child->id])];
    }

    public function test_order_lines_are_resolved_through_sub_assemblies_for_a_whole_list(): void
    {
        [$order, $line, $direct, $nested] = $this->orderTree();

        $quoteSa = SubAssembly::create(['ordre' => 1, 'quote_lines_id' => QuoteLines::factory()->create()->id, 'label' => 'Devis', 'qty' => 1, 'unit_price' => 0]);
        $quoteTask = $this->task(['sub_assembly_id' => $quoteSa->id]);

        $tasks = Task::whereIn('id', [$direct->id, $nested->id, $quoteTask->id])->get();

        DB::enableQueryLog();
        $map = app(SubAssemblyTree::class)->orderLinesForTasks($tasks->push(null));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($line->id, $map[$direct->id]->id);
        $this->assertSame($line->id, $map[$nested->id]->id);
        $this->assertSame($order->code, $map[$nested->id]->order->code);
        $this->assertArrayNotHasKey($quoteTask->id, $map, 'Tâche de devis : pas de commande');
        // tâche directe (1) + un niveau de sous-ensemble par remontée (3) + lignes et commandes (2)
        $this->assertLessThanOrEqual(6, $queries);
    }

    public function test_the_task_screen_treats_a_sub_assembly_task_as_an_order_task(): void
    {
        [$order, $line, , $nested] = $this->orderTree();

        $this->getJson(route('production.task.statu.api.show', $nested->id))
            ->assertOk()
            ->assertJsonPath('order_lines_id', null)
            ->assertJsonPath('root_order_line_id', $line->id)
            ->assertJsonPath('order_lines.id', $line->id)
            ->assertJsonPath('order_lines.order.code', $order->code);
    }

    public function test_a_quote_task_stays_without_order(): void
    {
        $quoteTask = $this->task(['quote_lines_id' => QuoteLines::factory()->create()->id]);

        $this->getJson(route('production.task.statu.api.show', $quoteTask->id))
            ->assertOk()
            ->assertJsonPath('root_order_line_id', null)
            ->assertJsonPath('order_lines', null);
    }
}

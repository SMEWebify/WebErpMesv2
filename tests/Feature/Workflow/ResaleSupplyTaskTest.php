<?php

namespace Tests\Feature\Workflow;

use App\Models\Accounting\AccountingVat;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use App\Services\Quotes\QuoteLineToOrderLineConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Achat-revente : un article acheté sans gamme, posé sur une ligne de
 * commande, reçoit une tâche de fourniture qui le fait apparaître dans la
 * Demande d'achat, au prix d'achat de la fiche article.
 */
class ResaleSupplyTaskTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private Orders $order;
    private MethodsServices $supplies;
    private Status $open;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());

        AccountingVat::factory()->create(['rate' => 20, 'default' => 1]);
        MethodsUnits::factory()->create(['default' => 1]);
        MethodsFamilies::factory()->create();

        $this->open     = Status::create(['title' => 'Open', 'order' => 1]);
        $this->supplies = MethodsServices::factory()->create(['type' => MethodsServices::TYPE_SUPPLIES, 'margin' => 0, 'ordre' => 1]);
        $this->order    = Orders::factory()->create(['type' => 1, 'statu' => 1]);
    }

    private function product(array $attributes = []): Products
    {
        return Products::factory()->create($attributes + [
            'label'               => 'Tôle S235 2 mm',
            'purchased'           => 1,
            'sold'                => 1,
            'purchased_price'     => 100,
            'selling_price'       => 120,
            'methods_services_id' => $this->supplies->id,
        ]);
    }

    private function storeLine(Products $product, float $qty = 3)
    {
        return $this->postJson(route('orders.lines.json.store', ['orderId' => $this->order->id]), [
            'ordre' => 1, 'label' => $product->label, 'qty' => $qty, 'selling_price' => 120,
            'discount' => 0, 'product_id' => $product->id,
        ]);
    }

    public function test_a_purchased_product_without_routing_gets_a_supply_task(): void
    {
        $product = $this->product();

        $lineId = $this->storeLine($product)->assertCreated()->json('line.id');

        $task = Task::where('order_lines_id', $lineId)->sole();
        $this->assertSame($this->supplies->id, (int) $task->methods_services_id);
        $this->assertSame(MethodsServices::TYPE_SUPPLIES, (int) $task->type);
        $this->assertSame($product->id, (int) $task->component_id);
        $this->assertEquals(100, (float) $task->unit_cost);
        $this->assertEquals(1, (float) $task->qty);
        $this->assertSame($this->open->id, (int) $task->status_id);
        $this->assertSame(2, (int) OrderLines::find($lineId)->tasks_status);
        // Le prix de vente de la ligne n'est pas touché.
        $this->assertEquals(120, (float) OrderLines::find($lineId)->getRawOriginal('selling_price'));
    }

    public function test_the_task_shows_up_in_the_purchase_request_with_the_line_quantity(): void
    {
        $lineId = $this->storeLine($this->product(), 3)->json('line.id');

        $tasks = $this->getJson(route('purchases.request.tasks'))->assertOk()->json('tasks');

        $this->assertCount(1, $tasks);
        $this->assertSame($lineId, $tasks[0]['order_line_id']);
        $this->assertEquals(3, $tasks[0]['qty_required']);
    }

    public function test_the_product_own_material_service_is_preferred(): void
    {
        $sheet   = MethodsServices::factory()->create(['type' => MethodsServices::TYPE_RAW_SHEET, 'margin' => 20]);
        $product = $this->product(['methods_services_id' => $sheet->id]);

        $lineId = $this->storeLine($product)->json('line.id');

        $task = Task::where('order_lines_id', $lineId)->sole();
        $this->assertSame($sheet->id, (int) $task->methods_services_id);
        $this->assertSame(MethodsServices::TYPE_RAW_SHEET, (int) $task->type);
        $this->assertEquals(120, (float) $task->unit_price); // 100 × (1 + 20 %)
    }

    public function test_a_productive_service_on_the_product_falls_back_to_supplies(): void
    {
        $laser   = MethodsServices::factory()->create(['type' => MethodsServices::TYPE_PRODUCTIVE]);
        $product = $this->product(['methods_services_id' => $laser->id]);

        $lineId = $this->storeLine($product)->json('line.id');

        $this->assertSame($this->supplies->id, (int) Task::where('order_lines_id', $lineId)->value('methods_services_id'));
    }

    public function test_nothing_is_created_for_a_product_that_is_not_purchased(): void
    {
        $lineId = $this->storeLine($this->product(['purchased' => 2]))->assertCreated()->json('line.id');

        $this->assertSame(0, Task::where('order_lines_id', $lineId)->count());
    }

    public function test_nothing_is_created_for_a_product_with_its_own_routing(): void
    {
        $product = $this->product();
        Task::factory()->create(['products_id' => $product->id, 'quote_lines_id' => null, 'order_lines_id' => null]);

        $lineId = $this->storeLine($product)->assertCreated()->json('line.id');

        $this->assertSame(0, Task::where('order_lines_id', $lineId)->count());
    }

    public function test_nothing_is_created_without_a_supply_service(): void
    {
        $laser   = MethodsServices::factory()->create(['type' => MethodsServices::TYPE_PRODUCTIVE]);
        $product = $this->product(['methods_services_id' => $laser->id]);
        // Tous les postes Fourniture : la fabrique de famille en crée un de type aléatoire.
        MethodsServices::where('type', MethodsServices::TYPE_SUPPLIES)->delete();

        $lineId = $this->storeLine($product)->assertCreated()->json('line.id');

        $this->assertSame(0, Task::where('order_lines_id', $lineId)->count());
    }

    public function test_quote_conversion_provisions_the_task_only_without_quote_routing(): void
    {
        $product = $this->product();
        $quote   = Quotes::factory()->create(['statu' => 1]);
        $bare    = QuoteLines::factory()->create(['quotes_id' => $quote->id, 'product_id' => $product->id]);
        $routed  = QuoteLines::factory()->create(['quotes_id' => $quote->id, 'product_id' => $product->id]);
        Task::factory()->create(['quote_lines_id' => $routed->id, 'order_lines_id' => null, 'products_id' => null]);

        $converter = app(QuoteLineToOrderLineConverter::class);
        $fromBare   = $converter->convert($bare, $this->order->id, 10);
        $fromRouted = $converter->convert($routed, $this->order->id, 10);

        $this->assertSame($this->supplies->id, (int) Task::where('order_lines_id', $fromBare->id)->sole()->methods_services_id);
        // La gamme du devis est recopiée telle quelle, sans tâche en plus.
        $this->assertSame(1, Task::where('order_lines_id', $fromRouted->id)->count());
    }
}

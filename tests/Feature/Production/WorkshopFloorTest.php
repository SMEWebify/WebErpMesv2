<?php

namespace Tests\Feature\Production;

use App\Http\Middleware\RestrictWorkshopOnly;
use App\Models\Companies\Companies;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsRessources;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\Planning\TaskResources;
use App\Models\Products\Products;
use App\Models\Products\StockLocation;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseReceiptLines;
use App\Models\Purchases\Purchases;
use App\Models\Quality\QualityFailure;
use App\Models\Quality\QualityNonConformity;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Files\FileRole;
use App\Services\Production\ScanCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Interface atelier : écran « Poste », non-conformité déclarée au poste, mise en
 * stock après une réception, code de la fiche suiveuse douché dans Documents.
 */
class WorkshopFloorTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = ['Accept' => 'text/html,application/xhtml+xml'];

    private User $user;
    private array $statuses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        Storage::fake(config('files.disk'));
        Permission::findOrCreate(RestrictWorkshopOnly::PERMISSION, 'web');

        foreach (['Open', 'In progress', 'Finished'] as $i => $title) {
            $this->statuses[$title] = Status::create(['title' => $title, 'order' => $i + 1])->id;
        }
        MethodsUnits::factory()->create();
        MethodsFamilies::factory()->create();

        // Opérateur « atelier seulement » : chaque écran doit lui rester ouvert.
        $this->user = User::factory()->create(['name' => 'Opérateur Un']);
        $this->user->givePermissionTo(RestrictWorkshopOnly::PERMISSION);
        $this->actingAs($this->user);
    }

    private function task(MethodsServices $service, string $label, array $attributes = [], int $orderStatu = 2): Task
    {
        $order = Orders::factory()->create(['statu' => $orderStatu, 'type' => 1]);
        $line = OrderLines::factory()->create([
            'orders_id' => $order->id, 'product_id' => Products::factory()->create(['label' => 'Platine ' . $label])->id,
            'qty' => 10, 'ordre' => 1, 'label' => 'Ligne ' . $label, 'delivered_qty' => 0, 'invoiced_qty' => 0,
            'delivery_status' => 1, 'invoice_status' => 1, 'line_type' => 'article',
        ]);

        return Task::factory()->create($attributes + [
            'order_lines_id' => $line->id, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'component_id' => null, 'label' => $label, 'ordre' => 10, 'qty' => 1,
            'methods_services_id' => $service->id, 'status_id' => $this->statuses['Open'],
        ]);
    }

    public function test_the_station_lists_its_operations_running_first_then_by_planning(): void
    {
        $service = MethodsServices::factory()->create(['type' => 1]);
        $other = MethodsServices::factory()->create(['type' => 1]);
        $laser = MethodsRessources::factory()->create(['label' => 'Laser 1', 'methods_services_id' => $service->id]);
        $press = MethodsRessources::factory()->create(['label' => 'Presse 2', 'methods_services_id' => $other->id]);

        $later = $this->task($service, 'Découpe tardive', ['start_date' => now()->addDays(3), 'end_date' => now()->addDays(4)]);
        $soon = $this->task($service, 'Découpe proche', ['start_date' => now()->addDay(), 'end_date' => now()->subDay()]);
        $running = $this->task($service, 'Découpe en cours', ['start_date' => now()->addDays(5)]);
        $unassigned = $this->task($service, 'Découpe sans machine', ['start_date' => now()->addDays(2)]);
        $elsewhere = $this->task($service, 'Découpe ailleurs');
        $finished = $this->task($service, 'Découpe finie', ['status_id' => $this->statuses['Finished']]);
        $closedOrder = $this->task($service, 'Découpe soldée', [], 4);

        foreach ([$later, $soon, $running, $finished, $closedOrder] as $task) {
            $task->resources()->attach($laser->id, ['role' => TaskResources::ROLE_MACHINE, 'source' => TaskResources::SOURCE_MANUAL]);
        }
        $elsewhere->resources()->attach($press->id, ['role' => TaskResources::ROLE_MACHINE, 'source' => TaskResources::SOURCE_MANUAL]);
        TaskActivities::create(['task_id' => $running->id, 'user_id' => $this->user->id, 'type' => TaskActivities::TYPE_START, 'timestamp' => now()]);
        TaskActivities::create(['task_id' => $soon->id, 'user_id' => $this->user->id, 'type' => TaskActivities::TYPE_DECLARE_GOOD, 'good_qt' => 4, 'timestamp' => now()]);

        $response = $this->get(route('workshop.station.show', $laser), self::PAGE)->assertOk()
            ->assertSeeInOrder(['Découpe en cours', 'Découpe proche', 'Découpe sans machine', 'Découpe tardive'])
            ->assertSee('Opérateur Un')
            ->assertDontSee('Découpe ailleurs')
            ->assertDontSee('Découpe finie')
            ->assertDontSee('Découpe soldée');
        $this->assertStringContainsString('4 / 10', $response->getContent());

        $this->get(route('workshop.station'), self::PAGE)->assertOk()->assertSee('Laser 1')->assertSee('Presse 2');
    }

    public function test_the_operator_reports_a_non_conformity_with_photos(): void
    {
        $service = MethodsServices::factory()->create(['type' => 1]);
        $task = $this->task($service, 'Pliage');
        $failure = QualityFailure::create(['code' => 'COTE', 'label' => 'Cote hors tolérance']);

        $this->get(route('workshop.nc.create', ['task' => $task->id]), self::PAGE)->assertOk()->assertSee('Cote hors tolérance');

        $this->post(route('workshop.nc.store', ['task' => $task->id]), [
            'qty'         => 3,
            'failure_id'  => $failure->id,
            'description' => 'Angle à 88° au lieu de 90°',
            'photos'      => [UploadedFile::fake()->image('defaut-1.jpg'), UploadedFile::fake()->image('defaut-2.jpg')],
        ])->assertRedirect(route('workshop.task.statu.id', ['id' => $task->id]))->assertSessionHas('success');

        $nc = QualityNonConformity::firstOrFail();
        $this->assertSame($task->id, (int) $nc->task_id);
        $this->assertSame($task->order_lines_id, (int) $nc->order_lines_id);
        $this->assertSame($failure->id, (int) $nc->failure_id);
        $this->assertSame(3, (int) $nc->qty);
        $this->assertSame(1, (int) $nc->type);
        $this->assertSame('Angle à 88° au lieu de 90°', $nc->failure_comment);
        $this->assertSame(2, $nc->files()->wherePivot('role', FileRole::PHOTO)->count());
    }

    public function test_a_non_conformity_needs_a_description(): void
    {
        $task = $this->task(MethodsServices::factory()->create(['type' => 1]), 'Pliage');

        $this->post(route('workshop.nc.store', ['task' => $task->id]), ['qty' => 1])->assertSessionHasErrors('description');
        $this->assertSame(0, QualityNonConformity::count());
    }

    private function receivedLine(Products $product): PurchaseReceiptLines
    {
        $supplier = Companies::factory()->create(['statu_supplier' => 2]);
        $purchaseLine = PurchaseLines::create([
            'purchases_id' => Purchases::factory()->create(['companies_id' => $supplier->id])->id, 'tasks_id' => 0,
            'ordre' => 1, 'code' => '', 'product_id' => $product->id, 'label' => 'Tôle S235', 'qty' => 6, 'receipt_qty' => 6,
            'selling_price' => 40, 'discount' => 0, 'unit_price_after_discount' => 40, 'total_selling_price' => 240,
        ]);
        $receipt = PurchaseReceipt::create(['code' => 'REC-W1', 'label' => 'REC-W1', 'companies_id' => $supplier->id, 'user_id' => $this->user->id]);

        return PurchaseReceiptLines::create([
            'purchase_receipt_id' => $receipt->id, 'purchase_line_id' => $purchaseLine->id, 'ordre' => 10, 'receipt_qty' => 6,
        ]);
    }

    public function test_received_items_are_put_into_a_new_location_with_their_heat_number(): void
    {
        $product = Products::factory()->create(['tracability_type' => 1]);
        $line = $this->receivedLine($product);
        $location = StockLocation::factory()->create(['label' => 'Rack tôles']);

        $this->get(route('workshop.receipt.stock', $line->purchase_receipt_id), self::PAGE)->assertOk()->assertSee('Rack tôles');

        $this->post(route('workshop.receipt.stock.store', ['receipt' => $line->purchase_receipt_id, 'line' => $line->id]), [
            'target' => 'loc:' . $location->id, 'heat_number' => 'C-7781',
        ])->assertRedirect(route('workshop.receipt.stock', $line->purchase_receipt_id))->assertSessionHas('success');

        $line->refresh();
        $this->assertNotNull($line->stock_location_products_id);
        $move = StockMove::where('purchase_receipt_line_id', $line->id)->firstOrFail();
        $this->assertSame(6.0, (float) $move->qty);
        $this->assertSame(3, (int) $move->typ_move);
        $this->assertSame('C-7781', $move->batch?->heat_number);
        $this->assertSame($this->user->id, (int) $move->user_id);

        // Deuxième appui : rien de plus.
        $this->post(route('workshop.receipt.stock.store', ['receipt' => $line->purchase_receipt_id, 'line' => $line->id]), [
            'target' => 'loc:' . $location->id,
        ])->assertSessionHas('error');
        $this->assertSame(1, StockMove::where('purchase_receipt_line_id', $line->id)->count());
    }

    public function test_received_items_go_onto_an_existing_stock_line_of_the_same_item_only(): void
    {
        $product = Products::factory()->create();
        $line = $this->receivedLine($product);
        $existing = StockLocationProducts::factory()->create(['products_id' => $product->id]);
        $foreign = StockLocationProducts::factory()->create(['products_id' => Products::factory()->create()->id]);

        $this->post(route('workshop.receipt.stock.store', ['receipt' => $line->purchase_receipt_id, 'line' => $line->id]), [
            'target' => 'slp:' . $foreign->id,
        ])->assertNotFound();

        $this->post(route('workshop.receipt.stock.store', ['receipt' => $line->purchase_receipt_id, 'line' => $line->id]), [
            'target' => 'slp:' . $existing->id,
        ])->assertSessionHas('success');

        $this->assertSame($existing->id, (int) $line->fresh()->stock_location_products_id);
    }

    public function test_the_scanned_production_sheet_code_finds_its_order(): void
    {
        $service = MethodsServices::factory()->create(['type' => 1, 'code' => 'PLI']);
        $task = $this->task($service, 'Pliage', ['ordre' => 20], 4);
        Orders::factory()->create(['code' => 'CMD-AUTRE', 'statu' => 2]);
        $orderCode = $task->OrderLines->order->code;

        $code = ScanCode::forTask($task->fresh());
        $this->assertNotNull($code);

        $this->get(route('workshop.documents', ['q' => $code]), self::PAGE)->assertOk()
            ->assertSee($orderCode)->assertDontSee('CMD-AUTRE');
    }
}

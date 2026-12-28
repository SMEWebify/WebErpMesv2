<?php

namespace Tests\Feature\Purchases;

use App\Models\Accounting\AccountingVat;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseLineTask;
use App\Models\Purchases\PurchaseQuotationLines;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\PurchasesQuotation;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Affairs\AffairScope;
use App\Services\OrderBusinessBalanceService;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fractions de tôle (Nest4Quote : 0,0019 tôle par pièce) achetées ensemble :
 * additionnées par article, arrondies une seule fois au-dessus.
 */
class PurchaseTaskGroupingTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private Companies $supplier;
    private Orders $order;
    private Products $sheet;
    private int $unitId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());

        $this->unitId = MethodsUnits::factory()->create()->id;
        \App\Models\Methods\MethodsFamilies::factory()->create();
        Status::firstOrCreate(['title' => 'Open', 'order' => 1]);
        Status::firstOrCreate(['title' => 'Supplied', 'order' => 2]);
        Status::firstOrCreate(['title' => 'Finished', 'order' => 3]);

        AccountingVat::factory()->create(['default' => 1]);
        $this->supplier = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $this->supplier->id, 'default' => 1]);
        CompaniesAddresses::factory()->create(['companies_id' => $this->supplier->id, 'default' => 1]);

        $this->order = Orders::factory()->create();
        $this->sheet = Products::factory()->create(['purchased' => 1]);
    }

    /** Ligne de commande de 1 pièce et sa matière (fraction de tôle). */
    private function materialTask(float $qty, ?Products $component = null, float $unitCost = 180): Task
    {
        $line = OrderLines::factory()->create(['orders_id' => $this->order->id, 'line_type' => 'article', 'qty' => 1]);

        return Task::factory()->create([
            'order_lines_id'   => $line->id,
            'quote_lines_id'   => null,
            'sub_assembly_id'  => null,
            'planned_qty'      => null,
            'type'             => 3,
            'component_id'     => ($component ?? $this->sheet)->id,
            'methods_units_id' => $this->unitId,
            'qty'              => $qty,
            'unit_cost'        => $unitCost,
            'status_id'        => Status::where('title', 'Open')->value('id'),
        ]);
    }

    private function createPurchase(array $taskIds): Purchases
    {
        $this->postJson(route('purchases.request.store'), [
            'document_type' => 'PU',
            'code'          => 'PO-GRP-' . uniqid(),
            'label'         => 'Tôles',
            'companies_id'  => $this->supplier->id,
            'task_ids'      => $taskIds,
        ])->assertOk();

        return Purchases::latest('id')->firstOrFail();
    }

    public function test_sheet_fractions_of_the_same_article_are_bought_as_one_sheet(): void
    {
        $a = $this->materialTask(0.0019);
        $b = $this->materialTask(0.0019);
        $c = $this->materialTask(0.0013);

        $purchase = $this->createPurchase([$a->id, $b->id, $c->id]);

        $lines = PurchaseLines::where('purchases_id', $purchase->id)->get();
        $this->assertCount(1, $lines, 'une seule ligne pour l\'article');
        $line = $lines->first();
        $this->assertSame(1, (int) $line->qty, '0,0051 tôle → 1 tôle, pas 3');
        $this->assertSame($a->id, (int) $line->tasks_id);
        $this->assertEqualsWithDelta(180.0, (float) $line->total_selling_price, 0.001);

        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], $line->groupedTasks()->pluck('task_id')->all());
        $this->assertEqualsWithDelta(0.0019, (float) $line->groupedTasks()->where('task_id', $b->id)->value('qty'), 0.000001);

        $supplied = Status::where('title', 'Supplied')->value('id');
        $this->assertSame(3, Task::whereIn('id', [$a->id, $b->id, $c->id])->where('status_id', $supplied)->count());
    }

    public function test_whole_quantities_and_other_articles_keep_one_line_per_operation(): void
    {
        $other = Products::factory()->create(['purchased' => 1]);
        $whole = $this->materialTask(2);
        $alone = $this->materialTask(0.3, $other);
        $priced = $this->materialTask(0.4, null, 200);  // autre coût unitaire : pas mélangé
        $sub = $this->materialTask(0.5);
        $sub->forceFill(['type' => 7])->save();          // sous-traitance : jamais regroupée

        $purchase = $this->createPurchase([$whole->id, $alone->id, $priced->id, $sub->id]);

        $lines = PurchaseLines::where('purchases_id', $purchase->id)->orderBy('ordre')->get();
        $this->assertSame([2, 1, 1, 1], $lines->pluck('qty')->map(fn ($q) => (int) $q)->all());
        $this->assertSame(0, PurchaseLineTask::count(), 'aucune ligne regroupée');
    }

    public function test_receiving_a_grouped_line_finishes_all_its_operations(): void
    {
        $a = $this->materialTask(0.0019);
        $b = $this->materialTask(0.0019);
        $line = PurchaseLines::where('purchases_id', $this->createPurchase([$a->id, $b->id])->id)->sole();

        app(PurchaseReceiptService::class)->createPurchaseReceipt(
            [$line->id => ['purchase_line_id' => $line->id]],
            ['code' => 'REC-GRP', 'label' => 'REC-GRP', 'companies_id' => $this->supplier->id, 'user_id' => auth()->id()],
        );

        $finished = Status::where('title', 'Finished')->value('id');
        $this->assertSame(2, Task::whereIn('id', [$a->id, $b->id])->where('status_id', $finished)->count());
        $this->assertSame(1, (int) $line->fresh()->receipt_qty);
    }

    public function test_a_grouped_line_belongs_to_the_affair_of_each_operation_and_shares_its_cost(): void
    {
        $a = $this->materialTask(0.002);
        $b = $this->materialTask(0.006);
        $line = PurchaseLines::where('purchases_id', $this->createPurchase([$a->id, $b->id])->id)->sole();

        // Synthèse d'affaire : la ligne est trouvée par la seconde opération aussi
        $found = AffairScope::purchaseLinesQuery(0, [], [], [$b->id])->pluck('purchase_lines.id')->all();
        $this->assertContains($line->id, $found);

        // Bilan : coût reçu (1 tôle à 180) réparti 1/4 – 3/4, jamais compté deux fois
        $line->update(['receipt_qty' => 1]);
        $totals = collect(app(OrderBusinessBalanceService::class)->getBusinessBalance($this->order))
            ->sum('realized_purchase_cost');
        $this->assertEqualsWithDelta(180.0, $totals, 0.02);
    }

    public function test_a_grouped_request_for_quotation_converts_to_a_grouped_purchase_order(): void
    {
        $a = $this->materialTask(0.0019);
        $b = $this->materialTask(0.0019);
        Status::firstOrCreate(['title' => 'RFQ in progress', 'order' => 4]);

        $this->postJson(route('purchases.request.store'), [
            'document_type'      => 'PQ',
            'code'               => 'RFQ-GRP-' . uniqid(),
            'label'              => 'Tôles',
            'selected_companies' => [$this->supplier->id],
            'task_ids'           => [$a->id, $b->id],
        ])->assertOk();

        $quotation = PurchasesQuotation::latest('id')->firstOrFail();
        $quotationLine = PurchaseQuotationLines::where('purchases_quotation_id', $quotation->id)->sole();
        $this->assertSame(1, (int) $quotationLine->qty_to_order);
        $this->assertSame(2, $quotationLine->groupedTasks()->count());

        $service = app(PurchaseOrderService::class);
        $purchase = $service->createPurchaseOrderFromQuotation($quotation);
        $service->processPurchaseQuotationLines(collect([$quotationLine]), $purchase, Status::where('title', 'Supplied')->value('id'), []);

        $line = PurchaseLines::where('purchases_id', $purchase->id)->sole();
        $this->assertSame(1, (int) $line->qty);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $line->groupedTasks()->pluck('task_id')->all());
    }

    public function test_a_duplicated_grouped_purchase_line_keeps_its_operations(): void
    {
        $a = $this->materialTask(0.0019);
        $b = $this->materialTask(0.0019);
        $purchase = $this->createPurchase([$a->id, $b->id]);
        $line = PurchaseLines::where('purchases_id', $purchase->id)->sole();

        $this->postJson(route('purchases.lines.json.duplicate', ['purchaseId' => $purchase->id, 'id' => $line->id]))
            ->assertCreated();

        $copy = PurchaseLines::where('purchases_id', $purchase->id)->where('id', '!=', $line->id)->sole();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $copy->groupedTasks()->pluck('task_id')->all());
        $this->assertSame(2, $line->groupedTasks()->count(), 'la ligne d\'origine garde son groupe');
    }

    public function test_a_duplicated_grouped_request_for_quotation_keeps_its_operations(): void
    {
        $a = $this->materialTask(0.0019);
        $b = $this->materialTask(0.0019);
        Status::firstOrCreate(['title' => 'RFQ in progress', 'order' => 4]);

        $this->postJson(route('purchases.request.store'), [
            'document_type'      => 'PQ',
            'code'               => 'RFQ-DUP-' . uniqid(),
            'label'              => 'Tôles',
            'selected_companies' => [$this->supplier->id],
            'task_ids'           => [$a->id, $b->id],
        ])->assertOk();
        $quotation = PurchasesQuotation::latest('id')->firstOrFail();

        $this->get(route('purchases.quotations.duplicate', ['id' => $quotation->id]))->assertRedirect();

        $copy = PurchasesQuotation::where('id', '!=', $quotation->id)->latest('id')->firstOrFail();
        $copyLine = PurchaseQuotationLines::where('purchases_quotation_id', $copy->id)->sole();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $copyLine->groupedTasks()->pluck('task_id')->all());
    }
}

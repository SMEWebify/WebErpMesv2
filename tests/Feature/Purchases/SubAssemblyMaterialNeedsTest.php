<?php

namespace Tests\Feature\Purchases;

use App\Models\Accounting\AccountingVat;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Products\StockLocation;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\Products\StockReservation;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 13 du chantier multi-niveau — besoin matière.
 *
 * Deux portes couvertes :
 *   - Réservations de stock : une tâche consommatrice rangée sous un SA doit
 *     réserver le composant (quantité multipliée par la chaîne des qtys des
 *     sous-ensembles traversés). Jusqu'à Phase 13 la tâche était simplement
 *     ignorée (whereNotNull('order_lines_id')), et le composant apparaissait
 *     disponible à tort sur l'écran stock.
 *   - Demande d'achat : les tâches des SAs doivent apparaître dans la liste
 *     « opérations à acheter » et être acceptées à la création de la commande
 *     ferme (PU). Aujourd'hui elles étaient filtrées puis refusées.
 */
class SubAssemblyMaterialNeedsTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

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
        Status::firstOrCreate(['title' => 'Open', 'order' => 1]);
        Status::firstOrCreate(['title' => 'Finished', 'order' => 2]);
    }

    private function sa(array $attrs): SubAssembly
    {
        return SubAssembly::create(array_merge([
            'ordre' => 10, 'qty' => 1, 'unit_price' => 0,
        ], $attrs));
    }

    private function task(array $attrs): Task
    {
        $openId = Status::where('title', 'Open')->value('id');
        return Task::factory()->create(array_merge([
            'quote_lines_id'  => null,
            'order_lines_id'  => null,
            'products_id'     => null,
            'sub_assembly_id' => null,
            'type'            => 2,
            'status_id'       => $openId,
        ], $attrs));
    }

    // -------------------------------------------------------------------------
    // StockReservationService
    // -------------------------------------------------------------------------

    public function test_a_task_under_a_sub_assembly_reserves_the_component(): void
    {
        $product = Products::factory()->create(['purchased' => 1]);

        $order = Orders::factory()->create();
        $line = OrderLines::factory()->create([
            'orders_id' => $order->id, 'line_type' => 'article', 'qty' => 5,
        ]);
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1, 'qty' => 2]);

        // Composant : 3 par pièce du SA, 2 pièces de SA par ligne, 5 lignes = 30.
        $this->task([
            'sub_assembly_id' => $sa->id,
            'component_id'    => $product->id,
            'qty'             => 3,
            'ordre'           => 10,
        ]);

        app(StockReservationService::class)->recomputeForProduct($product->id);

        $reservations = StockReservation::where('products_id', $product->id)->get();
        $this->assertCount(1, $reservations);
        $this->assertSame(30.0, (float) $reservations->first()->qty_requested);
    }

    public function test_nested_sub_assembly_reservation_multiplies_qty_through_the_chain(): void
    {
        $product = Products::factory()->create(['purchased' => 1]);

        $order = Orders::factory()->create();
        $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'line_type' => 'article', 'qty' => 5]);
        $saA   = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1, 'qty' => 2]);
        $saB   = $this->sa(['sub_assembly_id' => $saA->id, 'ordre' => 1, 'qty' => 4]);

        // Composant : 3 × 4 × 2 × 5 = 120.
        $this->task([
            'sub_assembly_id' => $saB->id,
            'component_id'    => $product->id,
            'qty'             => 3,
            'ordre'           => 10,
        ]);

        app(StockReservationService::class)->recomputeForProduct($product->id);

        $reservations = StockReservation::where('products_id', $product->id)->get();
        $this->assertCount(1, $reservations);
        $this->assertSame(120.0, (float) $reservations->first()->qty_requested);
    }

    public function test_recompute_chain_loading_is_bounded(): void
    {
        $product = Products::factory()->create(['purchased' => 1]);
        $order = Orders::factory()->create();
        $line = OrderLines::factory()->create(['orders_id' => $order->id, 'line_type' => 'article', 'qty' => 1]);

        // 5 niveaux d'imbrication, une seule tâche consommatrice tout en bas :
        // la chaîne se résout en un nombre borné de requêtes (SubAssembly::whereIn
        // par niveau), pas une requête par (tâche × niveau).
        $saA = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);
        $saB = $this->sa(['sub_assembly_id' => $saA->id, 'ordre' => 1]);
        $saC = $this->sa(['sub_assembly_id' => $saB->id, 'ordre' => 1]);
        $saD = $this->sa(['sub_assembly_id' => $saC->id, 'ordre' => 1]);
        $saE = $this->sa(['sub_assembly_id' => $saD->id, 'ordre' => 1]);

        $this->task(['sub_assembly_id' => $saE->id, 'component_id' => $product->id, 'qty' => 1, 'ordre' => 10]);

        app(StockReservationService::class)->recomputeForProduct($product->id);

        // Compte les requêtes à SubAssembly pendant un second recompute.
        \DB::enableQueryLog();
        app(StockReservationService::class)->recomputeForProduct($product->id);
        $saQueries = collect(\DB::getQueryLog())
            ->filter(fn ($q) => str_contains($q['query'], 'from "sub_assemblies"'))
            ->count();

        // Au plus SAFE_DEPTH remontées, dans la pratique la profondeur réelle (5).
        // Rejeu de recompute peut doubler via observer, max toléré 12 (= 2 × 6).
        $this->assertLessThanOrEqual(12, $saQueries,
            "Trop de requêtes SubAssembly : {$saQueries} pour 5 niveaux (attendu ≤ 12).");
    }

    // -------------------------------------------------------------------------
    // Purchase request (PurchasesRFQController::requestTasks + storePurchaseApi)
    // -------------------------------------------------------------------------

    public function test_the_purchase_request_list_includes_tasks_from_sub_assemblies(): void
    {
        $order = Orders::factory()->create();
        $line = OrderLines::factory()->create(['orders_id' => $order->id, 'line_type' => 'article', 'qty' => 1]);
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);

        $firstStatus = Status::where('title', 'Open')->first();
        $taskDirect = $this->task(['order_lines_id' => $line->id, 'status_id' => $firstStatus->id, 'type' => 7, 'ordre' => 10]);
        $taskUnderSa = $this->task(['sub_assembly_id' => $sa->id, 'status_id' => $firstStatus->id, 'type' => 7, 'ordre' => 10]);

        $json = $this->getJson(route('purchases.request.tasks'))->assertOk()->json('tasks');
        $ids = array_column($json, 'id');

        $this->assertContains($taskDirect->id, $ids, 'Tâche directe absente de la liste');
        $this->assertContains($taskUnderSa->id, $ids, 'Tâche de sous-ensemble absente de la liste');

        $saRow = collect($json)->firstWhere('id', $taskUnderSa->id);
        $this->assertTrue((bool) $saRow['via_sub_assembly']);
        $this->assertSame($line->id, $saRow['order_line_id'], 'La racine ligne n\'a pas été résolue');
    }

    public function test_a_firm_purchase_order_accepts_a_task_rooted_through_a_sub_assembly(): void
    {
        AccountingVat::factory()->create(['default' => 1]);
        $supplier = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $supplier->id, 'default' => 1]);
        CompaniesAddresses::factory()->create(['companies_id' => $supplier->id, 'default' => 1]);
        Status::firstOrCreate(['title' => 'Supplied', 'order' => 3]);

        $order = Orders::factory()->create();
        $line = OrderLines::factory()->create(['orders_id' => $order->id, 'line_type' => 'article', 'qty' => 1]);
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);
        $taskUnderSa = $this->task(['sub_assembly_id' => $sa->id, 'type' => 7, 'ordre' => 10]);

        $response = $this->postJson(route('purchases.request.store'), [
            'document_type' => 'PU',
            'code'          => 'PO-PHASE13-' . uniqid(),
            'label'         => 'Test SA',
            'companies_id'  => $supplier->id,
            'task_ids'      => [$taskUnderSa->id],
        ]);

        // Pas 422 (tâche refusée) : la commande doit passer, avec sa redirection.
        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('redirect'));
    }

    public function test_a_firm_purchase_order_still_refuses_a_pure_quote_task(): void
    {
        AccountingVat::factory()->create(['default' => 1]);
        $supplier = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $supplier->id, 'default' => 1]);
        CompaniesAddresses::factory()->create(['companies_id' => $supplier->id, 'default' => 1]);
        Status::firstOrCreate(['title' => 'Supplied', 'order' => 3]);

        // Tâche de devis pur : ni order_lines_id ni sub_assembly_id d'OL.
        $quote = \App\Models\Workflow\Quotes::factory()->create(['statu' => 1]);
        $ql = \App\Models\Workflow\QuoteLines::factory()->create(['quotes_id' => $quote->id, 'line_type' => 'article', 'qty' => 1]);
        $t  = $this->task(['quote_lines_id' => $ql->id, 'type' => 7, 'ordre' => 10]);

        $response = $this->postJson(route('purchases.request.store'), [
            'document_type' => 'PU',
            'code'          => 'PO-PHASE13-Q-' . uniqid(),
            'label'         => 'Test quote',
            'companies_id'  => $supplier->id,
            'task_ids'      => [$t->id],
        ]);

        $response->assertStatus(422);
    }
}

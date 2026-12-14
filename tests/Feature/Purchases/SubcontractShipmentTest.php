<?php

namespace Tests\Feature\Purchases;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\SubcontractShipment;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Purchases\SubcontractShipmentException;
use App\Services\Purchases\SubcontractShipments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Bon d'envoi au sous-traitant : lignes reprises de la commande d'achat, jamais plus
 * que le reste à envoyer, envoi qui fige le bon et passe les opérations en
 * « Outsourced », pièces chez le sous-traitant = envoyé − reçu, annulation qui rend
 * leur statut aux opérations. La réception de la commande d'achat ne change pas.
 */
class SubcontractShipmentTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    private User $user;
    private Companies $supplier;
    private SubcontractShipments $service;
    /** @var array<string, int> */
    private array $statuses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        Storage::fake(config('files.disk'));

        foreach (['Open', 'Started', 'In progress', 'Finished', 'Suspended', 'To RFQ', 'RFQ in progress', 'Outsourced', 'Supplied'] as $i => $title) {
            $this->statuses[$title] = Status::create(['title' => $title, 'order' => $i + 1])->id;
        }

        \App\Models\Methods\MethodsUnits::factory()->create();
        \App\Models\Methods\MethodsFamilies::factory()->create();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->supplier = $this->supplier('Galva Ouest');
        $this->service = app(SubcontractShipments::class);
        app()->setLocale('fr');
    }

    private function supplier(string $label): Companies
    {
        $company = Companies::factory()->create(['label' => $label, 'statu_supplier' => 2]);
        CompaniesAddresses::factory()->create(['companies_id' => $company->id, 'default' => 1]);
        CompaniesContacts::factory()->create(['companies_id' => $company->id, 'default' => 1]);

        return $company;
    }

    /** Opération (type 7 par défaut) d'une ligne de commande client, article de 2,5 kg. */
    private function task(int $type = MethodsServices::TYPE_SUB_CONTRACTING, string $status = 'In progress'): Task
    {
        $order = Orders::factory()->create([
            'companies_id' => Companies::factory()->create(['statu_customer' => 2])->id, 'type' => 1, 'statu' => 2,
        ]);
        $line = OrderLines::factory()->create([
            'orders_id' => $order->id, 'product_id' => Products::factory()->create(['weight' => 2.5])->id,
            'qty' => 10, 'ordre' => 1, 'label' => 'Platine', 'delivered_qty' => 0, 'invoiced_qty' => 0,
            'delivery_status' => 1, 'invoice_status' => 1, 'line_type' => 'article',
        ]);

        return Task::factory()->create([
            'order_lines_id' => $line->id, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'component_id' => null, 'label' => 'Galvanisation', 'ordre' => 20, 'qty' => 10,
            'methods_services_id' => MethodsServices::factory()->create(['type' => $type])->id,
            'status_id' => $this->statuses[$status],
        ]);
    }

    private function purchaseLine(Task $task, ?Companies $supplier = null, int $qty = 10, int $statu = 2): PurchaseLines
    {
        $supplier ??= $this->supplier;
        $purchase = Purchases::factory()->create([
            'companies_id' => $supplier->id, 'statu' => $statu,
            'companies_addresses_id' => CompaniesAddresses::where('companies_id', $supplier->id)->value('id'),
            'companies_contacts_id'  => CompaniesContacts::where('companies_id', $supplier->id)->value('id'),
        ]);

        return PurchaseLines::create([
            'purchases_id' => $purchase->id, 'tasks_id' => $task->id, 'ordre' => 10, 'code' => '',
            'label' => 'Galvanisation', 'qty' => $qty, 'receipt_qty' => 0, 'selling_price' => 3, 'discount' => 0,
            'unit_price_after_discount' => 3, 'total_selling_price' => 3 * $qty,
        ]);
    }

    private function receive(PurchaseLines $line): void
    {
        $this->postJson(route('purchases.waiting.receipt.json.store'), [
            'code' => 'RC-' . $line->id, 'label' => 'RC-' . $line->id, 'companies_id' => $line->purchase->companies_id,
            'user_id' => $this->user->id, 'line_ids' => [$line->id],
        ])->assertOk();
    }

    public function test_a_note_from_a_purchase_order_takes_its_subcontracted_lines(): void
    {
        $task = $this->task();
        $line = $this->purchaseLine($task);

        $shipment = $this->service->create(0, $this->user, $line->purchase);

        $this->assertSame((int) $this->supplier->id, (int) $shipment->companies_id);
        $this->assertSame((int) $line->purchase->companies_addresses_id, (int) $shipment->companies_addresses_id);
        $this->assertTrue($shipment->isDraft());
        $this->assertNotEmpty($shipment->code);
        $lines = $shipment->lines()->get();
        $this->assertCount(1, $lines);
        $this->assertSame(10, $lines[0]->qty);
        $this->assertSame((int) $line->id, (int) $lines[0]->purchase_line_id);
        $this->assertEqualsWithDelta(25.0, $lines[0]->weight_kg, 0.001, 'poids de la pièce × nombre');
        // Préparer n'envoie rien
        $this->assertSame($this->statuses['In progress'], (int) $task->fresh()->status_id);
        $this->assertCount(0, $this->service->outstanding());
    }

    public function test_only_open_subcontracted_lines_of_this_supplier_are_offered(): void
    {
        $offered = $this->purchaseLine($this->task());
        $this->purchaseLine($this->task(), $this->supplier('Autre'));                  // autre fournisseur
        $this->purchaseLine($this->task(), null, 10, 5);                               // commande annulée
        $this->purchaseLine($this->task(MethodsServices::TYPE_SUB_CONTRACTING, 'Finished')); // opération terminée
        $this->purchaseLine($this->task(MethodsServices::TYPE_RAW_MATERIAL));          // achat matière
        $received = $this->purchaseLine($this->task());
        $received->update(['receipt_qty' => 10]);                                      // déjà reçue

        $ids = $this->service->candidates((int) $this->supplier->id)->pluck('purchase_line_id')->all();

        $this->assertSame([(int) $offered->id], $ids);
    }

    public function test_never_more_than_ordered_across_notes(): void
    {
        $line = $this->purchaseLine($this->task());
        $first = $this->service->create((int) $this->supplier->id, $this->user);
        $this->service->addLine($first, $line->id, 6);

        $second = $this->service->create((int) $this->supplier->id, $this->user);
        $candidate = $this->service->candidates((int) $this->supplier->id)->firstWhere('purchase_line_id', $line->id);
        $this->assertSame(4, $candidate['remaining'], 'une pièce sur un bon en préparation est réservée');

        $this->expectException(SubcontractShipmentException::class);
        $this->service->addLine($second, $line->id, 5);
    }

    public function test_shipping_freezes_the_note_and_moves_the_operation_to_outsourced(): void
    {
        $task = $this->task();
        $line = $this->purchaseLine($task);
        $shipment = $this->service->create(0, $this->user, $line->purchase);

        $this->post(route('purchases.subcontracting.ship', $shipment))->assertRedirect(route('purchases.subcontracting.show', $shipment));

        $shipment->refresh();
        $this->assertTrue($shipment->isShipped());
        $this->assertSame($this->user->id, (int) $shipment->shipped_by);
        $this->assertNotNull($shipment->shipped_at);
        $this->assertSame($this->statuses['Outsourced'], (int) $task->fresh()->status_id);
        $this->assertSame($this->statuses['In progress'], (int) $shipment->lines()->first()->previous_status_id);

        $this->expectException(SubcontractShipmentException::class);
        $this->service->updateLine($shipment->lines()->first(), 5, null, null);
    }

    public function test_an_empty_note_is_not_shipped(): void
    {
        $line = $this->purchaseLine($this->task());
        $shipment = $this->service->create(0, $this->user, $line->purchase);
        $this->service->removeLine($shipment->lines()->first());

        $this->post(route('purchases.subcontracting.ship', $shipment))->assertSessionHas('error');
        $this->assertTrue($shipment->fresh()->isDraft());
    }

    public function test_parts_at_supplier_are_shipped_minus_received_and_the_receipt_is_unchanged(): void
    {
        $task = $this->task();
        $line = $this->purchaseLine($task);
        $shipment = $this->service->create(0, $this->user, $line->purchase);
        $shipment->update(['planned_return_date' => now()->subDay()->toDateString()]);
        $this->service->ship($shipment, $this->user);

        $out = $this->service->outstanding();
        $this->assertCount(1, $out);
        $this->assertSame(10, $out[0]['at_supplier']);
        $this->assertSame('Galva Ouest', $out[0]['supplier']);
        $this->assertTrue($out[0]['late']);

        $this->receive($line);

        $this->assertCount(0, $this->service->outstanding());
        $this->assertSame(10, (int) $line->fresh()->receipt_qty);
        $this->assertSame($this->statuses['Finished'], (int) $task->fresh()->status_id);
    }

    public function test_a_receipt_without_any_note_works_as_before(): void
    {
        $task = $this->task();
        $line = $this->purchaseLine($task);

        $this->receive($line);

        $this->assertSame(10, (int) $line->fresh()->receipt_qty);
        $this->assertSame($this->statuses['Finished'], (int) $task->fresh()->status_id);
        $this->assertSame(0, SubcontractShipment::count());
    }

    public function test_cancelling_a_shipment_gives_back_the_previous_status(): void
    {
        $task = $this->task();
        $line = $this->purchaseLine($task);
        $shipment = $this->service->create(0, $this->user, $line->purchase);
        $this->service->ship($shipment, $this->user);

        $this->post(route('purchases.subcontracting.cancel', $shipment), ['cancel_reason' => 'x'])->assertSessionHas('error');
        $this->assertTrue($shipment->fresh()->isShipped());

        $this->post(route('purchases.subcontracting.cancel', $shipment), ['cancel_reason' => 'Camion annulé'])->assertSessionHas('success');

        $shipment->refresh();
        $this->assertTrue($shipment->isCancelled());
        $this->assertSame('Camion annulé', $shipment->cancel_reason);
        $this->assertSame($this->statuses['In progress'], (int) $task->fresh()->status_id);
        $this->assertCount(0, $this->service->outstanding());
        // Annulé : les pièces redeviennent à envoyer
        $this->assertSame(10, $this->service->candidates((int) $this->supplier->id)->first()['remaining']);
    }

    public function test_a_task_still_at_supplier_on_another_note_stays_outsourced_on_cancel(): void
    {
        $task = $this->task();
        $line = $this->purchaseLine($task);
        $first = $this->service->create((int) $this->supplier->id, $this->user);
        $this->service->addLine($first, $line->id, 4);
        $this->service->ship($first, $this->user);
        $second = $this->service->create((int) $this->supplier->id, $this->user);
        $this->service->addLine($second, $line->id, 6);
        $this->service->ship($second, $this->user);

        $this->service->cancel($second, $this->user, 'Erreur de saisie');

        $this->assertSame($this->statuses['Outsourced'], (int) $task->fresh()->status_id);
        $this->assertSame(4, $this->service->outstanding()[0]['at_supplier']);
    }

    public function test_a_draft_is_deleted_a_shipped_note_is_not(): void
    {
        $line = $this->purchaseLine($this->task());
        $draft = $this->service->create(0, $this->user, $line->purchase);
        $this->delete(route('purchases.subcontracting.destroy', $draft))->assertRedirect(route('purchases.subcontracting'));
        $this->assertSame(0, SubcontractShipment::count());
        $this->assertSame(0, DB::table('subcontract_shipment_lines')->count());

        $shipped = $this->service->create(0, $this->user, $line->purchase);
        $this->service->ship($shipped, $this->user);
        $this->delete(route('purchases.subcontracting.destroy', $shipped))->assertSessionHas('error');
        $this->assertSame(1, SubcontractShipment::count());
    }

    public function test_address_of_another_company_is_refused(): void
    {
        $line = $this->purchaseLine($this->task());
        $shipment = $this->service->create((int) $this->supplier->id, $this->user);
        $other = CompaniesAddresses::factory()->create(['companies_id' => Companies::factory()->create()->id]);

        $this->post(route('purchases.subcontracting.update', $shipment), ['companies_addresses_id' => $other->id])->assertSessionHas('error');
        $this->assertNotSame((int) $other->id, (int) $shipment->fresh()->companies_addresses_id);

        // Après l'envoi, le n° de suivi reste modifiable
        $this->service->addLine($shipment, $line->id, 2);
        $this->service->ship($shipment, $this->user);
        $this->post(route('purchases.subcontracting.update', $shipment), ['tracking_number' => 'XY123'])->assertSessionHas('success');
        $this->assertSame('XY123', $shipment->fresh()->tracking_number);
    }

    public function test_screens_and_pdf_render(): void
    {
        $line = $this->purchaseLine($this->task());
        $shipment = $this->service->create(0, $this->user, $line->purchase);
        $this->service->ship($shipment, $this->user);

        $this->get(route('purchases.subcontracting'))->assertOk()->assertSee($shipment->code)->assertSee('Galva Ouest');
        $this->get(route('purchases.subcontracting.show', $shipment))->assertOk()->assertSee('Galvanisation');
        $this->get(route('purchases.show', ['id' => $line->purchases_id]))->assertOk()->assertSee($shipment->code);
    }

    public function test_pdf_renders(): void
    {
        $line = $this->purchaseLine($this->task());
        $shipment = $this->service->create(0, $this->user, $line->purchase);

        $pdf = $this->get(route('purchases.subcontracting.pdf', $shipment));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
    }

    public function test_a_supplier_with_nothing_to_ship_gets_no_note(): void
    {
        $idle = $this->supplier('Sans commande');
        $this->purchaseLine($this->task());

        $this->post(route('purchases.subcontracting.store'), ['companies_id' => $idle->id])->assertSessionHas('error');
        $this->assertSame(0, SubcontractShipment::count());

        // Seul le fournisseur qui a des pièces à envoyer est proposé à la création
        $this->assertSame([(int) $this->supplier->id => 1], $this->service->suppliersToShip()->all());
        $this->post(route('purchases.subcontracting.store'), ['companies_id' => $this->supplier->id])->assertRedirect();
        $this->assertSame(1, SubcontractShipment::count());
    }

    public function test_creation_form_explains_when_nothing_is_to_ship(): void
    {
        $this->get(route('purchases.subcontracting'))->assertOk()->assertSee(__('subcontracting.nothing_to_ship_any'));
    }

    public function test_store_from_purchase_with_nothing_left_is_refused(): void
    {
        $line = $this->purchaseLine($this->task());
        $line->update(['receipt_qty' => 10]);

        $this->post(route('purchases.subcontracting.store'), ['purchases_id' => $line->purchases_id])->assertSessionHas('error');
        $this->assertSame(0, SubcontractShipment::count());
    }
}

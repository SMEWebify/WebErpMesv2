<?php

namespace Tests\Feature\Production;

use App\Http\Middleware\RestrictWorkshopOnly;
use App\Models\Companies\Companies;
use App\Models\Planning\Status;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\SubcontractShipment;
use App\Models\User;
use App\Models\Workflow\Orders;
use App\Services\Files\FileRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Interface atelier : réception fournisseur et documents (fiche suiveuse, bon
 * d'envoi en sous-traitance), ouverts à l'opérateur « atelier seulement ».
 */
class WorkshopReceiptDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = ['Accept' => 'text/html,application/xhtml+xml'];

    private User $user;
    private Companies $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        Storage::fake(config('files.disk'));
        Permission::findOrCreate(RestrictWorkshopOnly::PERMISSION, 'web');
        // La réception passe les tâches liées à « Finished »
        Status::create(['title' => 'Finished', 'order' => 1]);

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(RestrictWorkshopOnly::PERMISSION);
        $this->actingAs($this->user);
        $this->supplier = Companies::factory()->create(['label' => 'Aciers du Nord', 'statu_supplier' => 2]);
    }

    private function line(?Companies $supplier = null, string $label = 'Tôle S235 3 mm', int $qty = 4): PurchaseLines
    {
        $purchase = Purchases::factory()->create(['companies_id' => ($supplier ?? $this->supplier)->id, 'statu' => 2]);

        return PurchaseLines::create([
            'purchases_id' => $purchase->id, 'tasks_id' => 0, 'ordre' => 1, 'code' => '',
            'label' => $label, 'qty' => $qty, 'receipt_qty' => 0, 'selling_price' => 50, 'discount' => 0,
            'unit_price_after_discount' => 50, 'total_selling_price' => 50 * $qty,
        ]);
    }

    public function test_the_operator_picks_a_supplier_then_sees_its_lines(): void
    {
        $this->line();
        $this->line(Companies::factory()->create(['label' => 'Visserie Ouest', 'statu_supplier' => 2]), 'Vis M8');

        $this->get(route('workshop.receipt'), self::PAGE)->assertOk()
            ->assertSee('Aciers du Nord')->assertSee('Visserie Ouest')->assertDontSee('Tôle S235');

        $this->get(route('workshop.receipt', ['supplier' => $this->supplier->id]), self::PAGE)->assertOk()
            ->assertSee('Tôle S235 3 mm')->assertDontSee('Vis M8');
    }

    public function test_ticked_lines_are_received_with_the_delivery_note(): void
    {
        $line = $this->line();
        $other = $this->line(null, 'Tôle non arrivée');

        $this->post(route('workshop.receipt.store'), [
            'companies_id'         => $this->supplier->id,
            'line_ids'             => [$line->id],
            'delivery_note_number' => 'BL-7781',
            'delivery_note_file'   => UploadedFile::fake()->image('bl.jpg'),
        ])->assertRedirect(route('workshop.receipt'))->assertSessionHas('success');

        $receipt = PurchaseReceipt::firstOrFail();
        $this->assertSame($this->user->id, (int) $receipt->user_id);
        $this->assertSame('BL-7781', $receipt->delivery_note_number);
        $this->assertSame($receipt->code, $receipt->label);
        $this->assertSame(4.0, (float) $line->fresh()->receipt_qty);
        $this->assertSame(0.0, (float) $other->fresh()->receipt_qty);
        $this->assertSame(FileRole::SUPPLIER_DELIVERY_NOTE, $receipt->files()->first()->pivot->role);
    }

    public function test_lines_of_another_supplier_or_already_received_are_ignored(): void
    {
        $foreign = $this->line(Companies::factory()->create(['statu_supplier' => 2]));
        $received = $this->line();
        $received->update(['receipt_qty' => 4]);

        $this->post(route('workshop.receipt.store'), [
            'companies_id' => $this->supplier->id,
            'line_ids'     => [$foreign->id, $received->id],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, PurchaseReceipt::count());
        $this->assertSame(0.0, (float) $foreign->fresh()->receipt_qty);
    }

    public function test_nothing_ticked_is_refused(): void
    {
        $this->post(route('workshop.receipt.store'), ['companies_id' => $this->supplier->id])
            ->assertSessionHasErrors('line_ids');

        $this->assertSame(0, PurchaseReceipt::count());
    }

    public function test_documents_list_orders_in_progress_and_open_shipping_notes(): void
    {
        Orders::factory()->create(['code' => 'CMD-EN-COURS', 'statu' => 2]);
        Orders::factory()->create(['code' => 'CMD-SOLDEE', 'statu' => 4]);
        $this->shipment('ST-OUVERT', SubcontractShipment::STATU_SHIPPED);
        $this->shipment('ST-ANNULE', SubcontractShipment::STATU_CANCELLED);

        $this->get(route('workshop.documents'), self::PAGE)->assertOk()
            ->assertSee('CMD-EN-COURS')->assertDontSee('CMD-SOLDEE')
            ->assertSee('ST-OUVERT')->assertDontSee('ST-ANNULE');

        $this->get(route('workshop.documents', ['q' => 'ouvert']), self::PAGE)->assertOk()
            ->assertSee('ST-OUVERT')->assertDontSee('CMD-EN-COURS');
    }

    public function test_the_operator_opens_the_pdfs_without_being_sent_back(): void
    {
        $order = Orders::factory()->create(['statu' => 2]);
        $shipment = $this->shipment('ST-PDF', SubcontractShipment::STATU_DRAFT);

        $sheet = $this->get(route('workshop.documents.production-sheet', ['order' => $order->id]), self::PAGE);
        $sheet->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $sheet->headers->get('Content-Type'));

        $note = $this->get(route('workshop.documents.subcontract-shipment', ['shipment' => $shipment->id]), self::PAGE);
        $note->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $note->headers->get('Content-Type'));
    }

    private function shipment(string $code, int $statu): SubcontractShipment
    {
        return SubcontractShipment::forceCreate([
            'code' => $code, 'companies_id' => $this->supplier->id, 'statu' => $statu, 'user_id' => $this->user->id,
        ]);
    }
}

<?php

namespace Tests\Feature\Purchases;

use App\Models\Companies\Companies;
use App\Models\Planning\Status;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseReceiptLines;
use App\Models\Purchases\Purchases;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bon de réception créé depuis la fiche commande d'achat : possible une fois la
 * commande envoyée (lignes figées), refusé sur une commande annulée.
 */
class PurchaseOrderReceiptTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private Companies $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());
        $this->supplier = Companies::factory()->create(['statu_supplier' => 2]);
        Status::create(['title' => 'Finished', 'order' => 1]);
    }

    private function purchase(int $statu): Purchases
    {
        return Purchases::factory()->create(['companies_id' => $this->supplier->id, 'statu' => $statu]);
    }

    private function line(Purchases $purchase): PurchaseLines
    {
        return PurchaseLines::create([
            'purchases_id' => $purchase->id, 'tasks_id' => 0, 'ordre' => 1, 'code' => '',
            'label' => 'Tôle 3 mm', 'qty' => 4, 'receipt_qty' => 0, 'selling_price' => 100, 'discount' => 0,
            'unit_price_after_discount' => 100, 'total_selling_price' => 400,
        ]);
    }

    private function receive(Purchases $purchase, array $lineIds)
    {
        return $this->postJson(route('purchases.lines.json.store-receipt', ['purchaseId' => $purchase->id]), [
            'line_ids' => $lineIds,
        ]);
    }

    /** @test */
    public function a_sent_order_can_be_received_from_its_page()
    {
        $purchase = $this->purchase(2);
        $line = $this->line($purchase);

        $this->receive($purchase, [$line->id])->assertOk()->assertJsonStructure(['redirect']);

        $this->assertSame(1, PurchaseReceiptLines::where('purchase_line_id', $line->id)->count());
    }

    /** @test */
    public function an_order_in_progress_can_still_be_received()
    {
        $purchase = $this->purchase(1);
        $line = $this->line($purchase);

        $this->receive($purchase, [$line->id])->assertOk();
    }

    /** @test */
    public function a_cancelled_order_cannot_be_received()
    {
        $purchase = $this->purchase(5);
        $line = $this->line($purchase);

        $this->receive($purchase, [$line->id])->assertStatus(422);

        $this->assertSame(0, PurchaseReceiptLines::where('purchase_line_id', $line->id)->count());
    }

    /** @test */
    public function a_line_of_another_order_is_refused()
    {
        $purchase = $this->purchase(2);
        $other = $this->line($this->purchase(2));

        $this->receive($purchase, [$other->id])->assertForbidden();

        $this->assertSame(0, PurchaseReceiptLines::where('purchase_line_id', $other->id)->count());
    }
}

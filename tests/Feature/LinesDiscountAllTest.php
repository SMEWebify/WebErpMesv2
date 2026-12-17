<?php

namespace Tests\Feature;

use App\Models\Accounting\AccountingVat;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Methods\MethodsUnits;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * « Remise sur toutes les lignes » des écrans de lignes de devis et de commande :
 * la remise saisie remplace celle de chaque ligne article.
 */
class LinesDiscountAllTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private User $user;
    private AccountingVat $vat;
    private MethodsUnits $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        config(['receivables.include_open_orders' => true]);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->vat  = AccountingVat::factory()->create(['rate' => 20, 'default' => 1]);
        $this->unit = MethodsUnits::factory()->create(['default' => 1]);
    }

    private function quoteLine(Quotes $quote, int $ordre, array $extra = []): QuoteLines
    {
        return QuoteLines::create(array_merge([
            'quotes_id' => $quote->id, 'ordre' => $ordre, 'code' => 'A' . $ordre, 'label' => 'Article ' . $ordre,
            'qty' => 1, 'selling_price' => 100, 'discount' => 5,
            'methods_units_id' => $this->unit->id, 'accounting_vats_id' => $this->vat->id,
        ], $extra));
    }

    private function order(array $companyAttributes = []): Orders
    {
        $company = Companies::factory()->create(['statu_customer' => 2] + $companyAttributes);

        return Orders::factory()->create([
            'companies_id' => $company->id, 'type' => 1, 'statu' => 1,
            'companies_contacts_id'  => CompaniesContacts::factory()->create(['companies_id' => $company->id])->id,
            'companies_addresses_id' => CompaniesAddresses::factory()->create(['companies_id' => $company->id])->id,
        ]);
    }

    private function orderLine(Orders $order, int $ordre, float $price, float $discount): OrderLines
    {
        $id = $this->postJson(route('orders.lines.json.store', ['orderId' => $order->id]), [
            'ordre' => $ordre, 'label' => 'Ligne ' . $ordre, 'qty' => 1, 'selling_price' => $price,
            'discount' => $discount, 'accounting_vats_id' => $this->vat->id,
        ])->assertCreated()->json('line.id');

        return OrderLines::findOrFail($id);
    }

    // ---------------------------------------------------------------------
    // Devis
    // ---------------------------------------------------------------------

    public function test_quote_discount_replaces_every_article_line_discount(): void
    {
        $quote   = Quotes::factory()->create(['statu' => 1, 'user_id' => $this->user->id]);
        $first   = $this->quoteLine($quote, 1);
        $second  = $this->quoteLine($quote, 2, ['discount' => 20]);
        $section = $this->quoteLine($quote, 3, ['line_type' => 'section', 'code' => '', 'label' => 'S']);

        $this->postJson(route('quotes.lines.json.discount', ['quoteId' => $quote->id]), ['discount' => 10])
            ->assertOk()->assertJsonPath('updated', 2);

        $this->assertEquals(10, $first->fresh()->discount);
        $this->assertEquals(10, $second->fresh()->discount);
        $this->assertEquals(0, $section->fresh()->discount);
    }

    public function test_quote_discount_zero_removes_discounts(): void
    {
        $quote = Quotes::factory()->create(['statu' => 1, 'user_id' => $this->user->id]);
        $line  = $this->quoteLine($quote, 1);

        $this->postJson(route('quotes.lines.json.discount', ['quoteId' => $quote->id]), ['discount' => 0])->assertOk();

        $this->assertEquals(0, $line->fresh()->discount);
    }

    public function test_quote_discount_is_refused_outside_status_1_or_above_100(): void
    {
        $quote = Quotes::factory()->create(['statu' => 1, 'user_id' => $this->user->id]);
        $line  = $this->quoteLine($quote, 1);
        $url   = route('quotes.lines.json.discount', ['quoteId' => $quote->id]);

        $this->postJson($url, ['discount' => 101])->assertUnprocessable();
        $this->postJson($url, ['discount' => -1])->assertUnprocessable();

        $quote->update(['statu' => 2]);
        $this->postJson($url, ['discount' => 10])->assertForbidden();

        $this->assertEquals(5, $line->fresh()->discount);
    }

    // ---------------------------------------------------------------------
    // Commandes
    // ---------------------------------------------------------------------

    public function test_order_discount_skips_invoiced_lines(): void
    {
        $order    = $this->order();
        $open     = $this->orderLine($order, 1, 100, 0);
        $invoiced = $this->orderLine($order, 2, 100, 0);
        DB::table('order_lines')->where('id', $invoiced->id)->update(['invoiced_qty' => 1]);

        $this->postJson(route('orders.lines.json.discount', ['orderId' => $order->id]), ['discount' => 15])
            ->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('skipped', 1);

        $this->assertEquals(15, $open->fresh()->discount);
        $this->assertEquals(0, $invoiced->fresh()->discount);
    }

    public function test_order_discount_lowering_is_checked_against_the_credit_limit(): void
    {
        // Plafond 1 000 € TTC ; ligne 1 000 HT à 50 % = 600 TTC.
        $order = $this->order(['credit_limit' => 1000, 'credit_block_level' => 'block']);
        $line  = $this->orderLine($order, 1, 1000, 50);
        $url   = route('orders.lines.json.discount', ['orderId' => $order->id]);

        // Retirer la remise : 1 200 TTC > 1 000 → refus, rien d'écrit.
        $this->postJson($url, ['discount' => 0])->assertStatus(409);
        $this->assertEquals(50, $line->fresh()->discount);

        // Augmenter la remise baisse le montant : jamais contrôlé.
        $this->postJson($url, ['discount' => 60])->assertOk();
        $this->assertEquals(60, $line->fresh()->discount);
    }

    public function test_order_discount_is_refused_on_an_internal_order(): void
    {
        $order = $this->order();
        $order->update(['type' => 2]);

        $this->postJson(route('orders.lines.json.discount', ['orderId' => $order->id]), ['discount' => 10])
            ->assertForbidden();
    }
}

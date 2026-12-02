<?php

namespace Tests\Feature\Api;

use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\User;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\InvoiceLines;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Lectures par jeton : pagination par curseur, updated_since, et chaque lecture
 * exige sa capacité et la permission métier du propriétaire du jeton.
 */
class ApiReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_quotes_are_paged_by_cursor(): void
    {
        $this->authenticateApiUser(['quotes:read']);
        Quotes::factory()->count(3)->create();

        $first = $this->getJson(route('api.quote.index', ['per_page' => 2]))->assertOk();
        $this->assertCount(2, $first->json('data'));
        $this->assertNotNull($first->json('meta.next_cursor'));

        $second = $this->getJson(route('api.quote.index', ['per_page' => 2, 'cursor' => $first->json('meta.next_cursor')]))->assertOk();
        $this->assertCount(1, $second->json('data'));
        $this->assertNull($second->json('meta.next_cursor'));

        $ids = collect($first->json('data'))->pluck('id')->merge(collect($second->json('data'))->pluck('id'));
        $this->assertSame(Quotes::orderBy('id')->pluck('id')->all(), $ids->all());
    }

    public function test_updated_since_returns_only_recent_changes(): void
    {
        $this->authenticateApiUser(['quotes:read']);
        $old = Quotes::factory()->create();
        $old->forceFill(['updated_at' => Carbon::parse('2026-01-01')])->saveQuietly();
        $recent = Quotes::factory()->create();

        $data = $this->getJson(route('api.quote.index', ['updated_since' => '2026-06-01']))->assertOk()->json('data');

        $this->assertSame([$recent->id], collect($data)->pluck('id')->all());
    }

    public function test_a_quote_is_found_by_its_external_reference(): void
    {
        $this->authenticateApiUser(['quotes:read']);
        $quote = Quotes::factory()->create();
        $quote->forceFill(['external_system' => 'alma', 'external_id' => 'D-7'])->save();
        Quotes::factory()->create();

        $data = $this->getJson(route('api.quote.index', ['system' => 'alma', 'external_id' => 'D-7']))->assertOk()->json('data');

        $this->assertSame([$quote->id], collect($data)->pluck('id')->all());
    }

    public function test_each_read_needs_its_ability_and_the_owner_permission(): void
    {
        $user = User::factory()->create();
        Permission::firstOrCreate(['name' => 'quotes-menu', 'guard_name' => 'web']);

        Sanctum::actingAs($user, ['quotes:write']);
        $this->getJson(route('api.quote.index'))->assertForbidden();

        Sanctum::actingAs($user, ['quotes:read']);
        $this->getJson(route('api.quote.index'))->assertForbidden();

        $user->givePermissionTo('quotes-menu');
        Sanctum::actingAs($user->fresh(), ['quotes:read']);
        $this->getJson(route('api.quote.index'))->assertOk();
    }

    public function test_a_wildcard_token_reads_clients_as_before_but_companies_need_the_permission(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->getJson(route('api.clients.index'))->assertOk();
        $this->getJson(route('api.companies.index'))->assertForbidden();
        $this->getJson(route('api.stock.index'))->assertForbidden();
    }

    public function test_clients_carry_commercial_terms_and_activity_for_quoting_tools(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $conditions = \App\Models\Accounting\AccountingPaymentConditions::create([
            'code' => '30FM', 'label' => '30 jours fin de mois', 'number_of_month' => 0, 'number_of_day' => 30, 'month_end' => 1, 'default' => 0,
        ]);
        $client = \App\Models\Companies\Companies::factory()->create([
            'statu_customer' => 2, 'discount' => 5, 'intra_community_vat' => 'FR12345678901',
            'accounting_payment_conditions_id' => $conditions->id, 'delivery_constraint' => 'Quai fermé le vendredi',
        ]);
        \App\Models\Companies\CompaniesContacts::factory()->create(['companies_id' => $client->id, 'function' => 'Acheteur']);
        Quotes::factory()->create(['companies_id' => $client->id]);

        $row = collect($this->getJson(route('api.clients.index'))->assertOk()->json())->firstWhere('id', $client->id);

        // Champs historiques inchangés, champs ajoutés présents.
        $this->assertSame($client->code, $row['code']);
        $this->assertSame('FR12345678901', $row['intra_community_vat']);
        $this->assertEquals(5, $row['discount']);
        $this->assertSame('30 jours fin de mois', $row['payment_conditions']['label']);
        $this->assertSame('Quai fermé le vendredi', $row['delivery_constraint']);
        $this->assertSame(1, $row['quotes_count']);
        $this->assertSame('Acheteur', $row['contacts'][0]['function']);
    }

    public function test_an_invoice_comes_with_lines_and_totals(): void
    {
        $this->authenticateApiUser(['invoices:read']);
        $invoice = Invoices::factory()->create();
        InvoiceLines::create([
            'invoices_id' => $invoice->id, 'ordre' => 1, 'label' => 'Flanc', 'code' => 'L1',
            'qty' => 4, 'unit_price' => 100, 'discount' => 10, 'vat_rate' => 20,
        ]);

        $this->getJson(route('api.invoices.show', $invoice))
            ->assertOk()
            ->assertJsonPath('data.total_ht', 360)
            ->assertJsonPath('data.total_vat', 72)
            ->assertJsonPath('data.total_ttc', 432)
            ->assertJsonPath('data.lines.0.label', 'Flanc');
    }

    public function test_deliveries_are_listed(): void
    {
        $this->authenticateApiUser(['deliveries:read']);
        $delivery = Deliverys::factory()->create();

        $this->getJson(route('api.deliveries.index'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $delivery->id)
            ->assertJsonPath('data.0.code', $delivery->code);
    }

    public function test_stock_lines_come_with_their_quantity(): void
    {
        $user = $this->authenticateApiUser(['stock:read']);
        \App\Models\Methods\MethodsUnits::factory()->create();
        \App\Models\Methods\MethodsFamilies::factory()->create(['methods_services_id' => \App\Models\Methods\MethodsServices::factory()->create()->id]);
        \App\Models\Products\StockLocation::query()->exists() || \App\Models\Products\StockLocation::factory()->create();
        $line = StockLocationProducts::factory()->create();
        StockMove::create(['user_id' => $user->id, 'qty' => 10, 'stock_location_products_id' => $line->id, 'typ_move' => 3]);
        StockMove::create(['user_id' => $user->id, 'qty' => 4, 'stock_location_products_id' => $line->id, 'typ_move' => 2]);

        $this->getJson(route('api.stock.index'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $line->id)
            ->assertJsonPath('data.0.qty', 6)
            ->assertJsonMissingPath('data.0.unit_cost');
    }

    public function test_listing_rejects_a_page_size_over_one_hundred(): void
    {
        $this->authenticateApiUser(['quotes:read']);

        $this->getJson(route('api.quote.index', ['per_page' => 500]))->assertStatus(422);
    }
}

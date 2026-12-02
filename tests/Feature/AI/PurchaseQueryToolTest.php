<?php

namespace Tests\Feature\AI;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseQuotationLines;
use App\Models\Purchases\PurchaseRfqGroup;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\PurchasesQuotation;
use App\Models\User;
use App\Services\AI\Tools\ERPToolRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Outil achats de l'assistant : mêmes règles que les écrans (date de référence des
 * retards, dernier indice des offres), aucune coordonnée de contact, requêtes en
 * nombre constant.
 */
class PurchaseQueryToolTest extends TestCase
{
    private Companies $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        config(['purchases.ack_overdue_days' => 3, 'purchases.require_qualified_supplier' => false]);

        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('purchases-menu', 'web'));
        $this->actingAs($user);

        $this->supplier = Companies::factory()->create(['code' => 'ACIER', 'label' => 'Aciers du Nord', 'statu_supplier' => 2]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tool(array $input): array
    {
        return app(ERPToolRegistry::class)->dispatch('get_purchasing', $input);
    }

    private function purchase(?Companies $supplier = null, int $statu = 2, string $orderedAt = '2026-11-20 09:00:00'): Purchases
    {
        $purchase = Purchases::factory()->create(['companies_id' => ($supplier ?? $this->supplier)->id, 'statu' => $statu]);
        DB::table('purchases')->where('id', $purchase->id)->update(['ordered_at' => $orderedAt]);

        return $purchase->fresh();
    }

    private function line(Purchases $purchase, array $attributes = []): PurchaseLines
    {
        return PurchaseLines::create($attributes + [
            'purchases_id' => $purchase->id, 'tasks_id' => 0, 'ordre' => 1, 'code' => 'T3',
            'label' => 'Tôle 3 mm', 'qty' => 4, 'receipt_qty' => 0, 'selling_price' => 100, 'discount' => 0,
            'unit_price_after_discount' => 100, 'total_selling_price' => 400,
            'delivery_date' => '2026-11-25',
        ]);
    }

    public function test_a_line_is_late_against_the_confirmed_date_not_the_requested_one(): void
    {
        $purchase = $this->purchase();
        $this->line($purchase, ['label' => 'Repoussée par AR', 'confirmed_delivery_date' => '2026-12-10']);
        $this->line($purchase, ['label' => 'En retard', 'ordre' => 2]);
        $this->line($purchase, ['label' => 'Reçue', 'ordre' => 3, 'receipt_qty' => 4]);
        // Commande pas encore passée : rien n'est attendu du fournisseur
        $this->line($this->purchase(statu: 1), ['label' => 'Brouillon']);

        $result = $this->tool(['view' => 'late_lines']);

        $this->assertTrue($result['found']);
        $this->assertSame(['En retard'], array_column($result['lines'], 'label'));
        $this->assertSame(7, $result['lines'][0]['days_late']);
        $this->assertSame('ACIER - Aciers du Nord', $result['lines'][0]['supplier']);

        $open = $this->tool(['view' => 'open_lines']);
        $this->assertEqualsCanonicalizing(['Repoussée par AR', 'En retard'], array_column($open['lines'], 'label'));
    }

    public function test_the_supplier_filter_and_the_limit_apply(): void
    {
        $other = Companies::factory()->create(['code' => 'INOX', 'label' => 'Inox Service', 'statu_supplier' => 2]);
        $this->line($this->purchase($other), ['label' => 'Inox 2 mm']);
        foreach (range(1, 3) as $i) {
            $this->line($this->purchase(), ['label' => "Acier {$i}", 'ordre' => $i]);
        }

        $result = $this->tool(['view' => 'late_lines', 'supplier' => 'inox']);
        $this->assertSame(['Inox 2 mm'], array_column($result['lines'], 'label'));

        $limited = $this->tool(['view' => 'late_lines', 'limit' => 2]);
        $this->assertCount(2, $limited['lines']);
        $this->assertTrue($limited['truncated']);

        $this->assertFalse($this->tool(['view' => 'late_lines', 'supplier' => 'inconnu'])['found']);
    }

    public function test_missing_acknowledgements_follow_the_overdue_list(): void
    {
        $this->line($this->purchase(), ['label' => 'Sans AR']);
        $acknowledged = $this->purchase();
        $line = $this->line($acknowledged, ['label' => 'Avec AR']);
        DB::table('purchase_lines')->where('id', $line->id)->update(['supplier_ack_at' => '2026-11-21']);
        // Passée hier : pas encore en retard d'AR
        $this->line($this->purchase(orderedAt: '2026-12-01 09:00:00'), ['label' => 'Récente']);

        $result = $this->tool(['view' => 'missing_ack']);

        $this->assertCount(1, $result['purchases']);
        $this->assertSame(12, $result['purchases'][0]['days_without_ack']);
    }

    public function test_supplier_scores_rank_the_least_punctual_first(): void
    {
        $late = Companies::factory()->create(['code' => 'LENT', 'label' => 'Lent', 'statu_supplier' => 2]);
        foreach ([[$this->supplier, '2026-11-24'], [$late, '2026-11-28']] as [$supplier, $receivedAt]) {
            $line = $this->line($this->purchase($supplier), ['receipt_qty' => 4]);
            $receiptId = DB::table('purchase_receipts')->insertGetId([
                'code' => 'R-' . $supplier->id, 'label' => 'R', 'companies_id' => $supplier->id,
                'statu' => 1, 'user_id' => auth()->id(), 'created_at' => $receivedAt, 'updated_at' => $receivedAt,
            ]);
            DB::table('purchase_receipt_lines')->insert([
                'purchase_receipt_id' => $receiptId, 'purchase_line_id' => $line->id, 'receipt_qty' => 4, 'ordre' => 1,
                'created_at' => $receivedAt, 'updated_at' => $receivedAt,
            ]);
        }

        $result = $this->tool(['view' => 'supplier_scores']);

        $this->assertSame(['LENT - Lent', 'ACIER - Aciers du Nord'], array_column($result['suppliers'], 'supplier'));
        $this->assertEquals(0, $result['suppliers'][0]['on_time_rate']);
        $this->assertEquals(100, $result['suppliers'][1]['on_time_rate']);
        $this->assertArrayNotHasKey('qualification', $result['suppliers'][0], 'option inactive : rien affiché');
    }

    public function test_rfq_comparison_only_keeps_the_latest_revision_of_each_offer(): void
    {
        $other = Companies::factory()->create(['code' => 'INOX', 'label' => 'Inox Service', 'statu_supplier' => 2]);
        $group = PurchaseRfqGroup::create(['code' => 'RFQ-7', 'label' => 'Tôles décembre', 'user_id' => auth()->id()]);

        // Même opération chez les deux fournisseurs : les offres se regroupent sur une ligne
        $offer = function (Companies $supplier, string $code, float $price) use ($group) {
            $quotation = PurchasesQuotation::create([
                'code' => $code, 'label' => 'Tôles', 'companies_id' => $supplier->id,
                'companies_contacts_id' => CompaniesContacts::factory()->create(['companies_id' => $supplier->id])->id,
                'companies_addresses_id' => CompaniesAddresses::factory()->create(['companies_id' => $supplier->id])->id,
                'user_id' => auth()->id(), 'rfq_group_id' => $group->id,
            ]);
            PurchaseQuotationLines::create([
                'purchases_quotation_id' => $quotation->id, 'tasks_id' => 41, 'ordre' => 10,
                'label' => 'Tôle DC01', 'qty_to_order' => 4, 'unit_price' => $price, 'total_price' => $price * 4,
            ]);

            return $quotation;
        };

        $old = $offer($this->supplier, 'DP-1', 15);
        DB::table('purchases_quotations')->where('id', $old->id)->update(['superseded_at' => now()]);
        $offer($this->supplier, 'DP-1-2', 22);
        $offer($other, 'DP-2', 20);

        $result = $this->tool(['view' => 'rfq_comparison', 'reference' => 'RFQ-7']);

        $this->assertEqualsCanonicalizing(['DP-1-2', 'DP-2'], array_column($result['quotations'], 'code'));
        $this->assertCount(1, $result['lines']);
        $this->assertEqualsCanonicalizing([22.0, 20.0], array_column($result['lines'][0]['offers'], 'unit_price'));
        $this->assertSame('INOX - Inox Service', $result['lines'][0]['lowest_unit_price_supplier']);

        // Code d'une demande de prix : sa consultation
        $this->assertSame('RFQ-7 - Tôles décembre', $this->tool(['view' => 'rfq_comparison', 'reference' => 'DP-2'])['rfq']);
        // Sans référence : les dernières consultations
        $this->assertSame(2, $this->tool(['view' => 'rfq_comparison'])['rfq_groups'][0]['offers_count']);
    }

    public function test_no_contact_detail_is_returned(): void
    {
        CompaniesContacts::factory()->create(['companies_id' => $this->supplier->id, 'mail' => 'acheteur@aciers.test']);
        $this->line($this->purchase());

        foreach (['late_lines', 'open_lines', 'missing_ack', 'supplier_scores'] as $view) {
            $this->assertStringNotContainsString('@', json_encode($this->tool(['view' => $view])), $view);
        }
    }

    public function test_the_number_of_queries_does_not_grow_with_the_data(): void
    {
        $count = function (string $view): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->tool(['view' => $view]);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->line($this->purchase());
        // Premier appel : chargement des permissions, hors mesure
        $this->tool(['view' => 'late_lines']);
        $before = array_map($count, ['late_lines', 'missing_ack']);

        foreach (range(1, 5) as $i) {
            $other = Companies::factory()->create(['statu_supplier' => 2]);
            $this->line($this->purchase($other), ['ordre' => $i]);
        }

        $this->assertSame($before, array_map($count, ['late_lines', 'missing_ack']));
    }

    public function test_an_unknown_view_is_an_error_not_an_exception(): void
    {
        $this->assertArrayHasKey('error', $this->tool(['view' => 'stock_dormant']));
    }
}

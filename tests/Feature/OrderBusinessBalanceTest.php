<?php

namespace Tests\Feature;

use App\Models\Accounting\AccountingVat;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\OrderBusinessBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Number;
use Tests\TestCase;

/**
 * Bilan d'affaire de la fiche commande : montant TTC, marges sur le HT.
 */
class OrderBusinessBalanceTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    public function test_margins_are_computed_on_the_amount_excluding_vat(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());

        $vat   = AccountingVat::factory()->create(['rate' => 20]);
        $order = Orders::factory()->create(['statu' => 1, 'type' => 1]);
        OrderLines::factory()->create([
            'orders_id' => $order->id, 'qty' => 10, 'selling_price' => 100, 'discount' => 0,
            'accounting_vats_id' => $vat->id, 'use_calculated_price' => 0,
        ]);

        $html = $this->get(route('orders.show', ['id' => $order->id]))->assertOk()->getContent();
        $money = fn (float $v) => e(Number::currency($v, 'EUR', config('app.locale')));

        // Montant 1 200 TTC ; sans coût, les deux marges valent le HT (1 000), pas le TTC.
        preg_match_all('/business-balance-info__label">([^<]+)<\/p>\s*<p class="business-balance-info__value">\s*([^<]+?)\s*</', $html, $cards, PREG_SET_ORDER);
        $values = collect($cards)->mapWithKeys(fn ($c) => [trim(html_entity_decode($c[1])) => trim($c[2])]);

        $this->assertSame($money(1200), $values[__('general_content.amount_trans_key')]);
        $this->assertSame($money(1000), $values[html_entity_decode(__('general_content.forecast_margin_trans_key'))]);
        $this->assertSame($money(1000), $values[html_entity_decode(__('general_content.current_margin_trans_key'))]);
    }

    /**
     * Phase 7 : le bilan doit sommer aussi les tâches rangées sous un
     * sous-ensemble (directement rattaché à la ligne) ou un sous-sous-ensemble.
     */
    public function test_business_balance_includes_tasks_from_nested_sub_assemblies(): void
    {
        $order = Orders::factory()->create(['statu' => 1, 'type' => 1]);
        $line  = OrderLines::factory()->create([
            'orders_id' => $order->id, 'qty' => 1, 'selling_price' => 0, 'discount' => 0,
        ]);
        $service = MethodsServices::factory()->create(['label' => 'SVC-TEST']);

        // Convention héritée : sous-ensemble racine porte order_lines_id,
        // les enfants ne portent que sub_assembly_id.
        $sa  = SubAssembly::create([
            'ordre' => 10, 'order_lines_id' => $line->id, 'label' => 'A',
            'qty' => 1, 'unit_price' => 0,
        ]);
        $sa2 = SubAssembly::create([
            'ordre' => 10, 'sub_assembly_id' => $sa->id, 'label' => 'A1',
            'qty' => 1, 'unit_price' => 0,
        ]);

        // Trois tâches : une directement sur la ligne, une sur SA, une sur SA2.
        Task::create([
            'label' => 'Op directe', 'ordre' => 10, 'type' => 1,
            'order_lines_id' => $line->id, 'methods_services_id' => $service->id,
            'seting_time' => 1, 'unit_time' => 2, 'unit_cost' => 10, 'unit_price' => 15,
            'qty' => 1,
        ]);
        Task::create([
            'label' => 'Op SA', 'ordre' => 10, 'type' => 1,
            'sub_assembly_id' => $sa->id, 'methods_services_id' => $service->id,
            'seting_time' => 0, 'unit_time' => 3, 'unit_cost' => 20, 'unit_price' => 30,
            'qty' => 1,
        ]);
        Task::create([
            'label' => 'Op SA2', 'ordre' => 10, 'type' => 1,
            'sub_assembly_id' => $sa2->id, 'methods_services_id' => $service->id,
            'seting_time' => 0, 'unit_time' => 4, 'unit_cost' => 5, 'unit_price' => 7,
            'qty' => 1,
        ]);

        $balance = (new OrderBusinessBalanceService())->getBusinessBalance($order->fresh());
        $svc = $balance['SVC-TEST'];

        // Les trois tâches doivent remonter dans le bilan : si une seule
        // (directe) remontait, total_cost = 10 et pas 10+20+5 = 35.
        $this->assertEqualsWithDelta(35, $svc['total_cost'], 0.01);
        $this->assertEqualsWithDelta(52, $svc['total_price'], 0.01);
    }

    /**
     * Prévu = même calcul que la marge du devis (QuoteMargin) : nomenclature à sa
     * quantité par pièce (fraction de tôle), sous-ensemble × sa quantité. Avant,
     * une tôle entière était comptée par pièce et une opération de sous-ensemble
     * une seule fois pour toute la ligne.
     */
    public function test_planned_amounts_use_bom_quantity_and_sub_assembly_quantity(): void
    {
        $order = Orders::factory()->create(['statu' => 1, 'type' => 1]);
        $line  = OrderLines::factory()->create([
            'orders_id' => $order->id, 'qty' => 10, 'selling_price' => 0, 'discount' => 0,
        ]);
        $material = MethodsServices::factory()->create(['label' => 'MATIERE', 'type' => 3]);
        $laser    = MethodsServices::factory()->create(['label' => 'LASER', 'type' => 1]);

        // Demi-tôle par pièce, tôle à 100 € (vendue 120 €).
        Task::create([
            'label' => 'Tôle', 'ordre' => 10, 'type' => 3,
            'order_lines_id' => $line->id, 'methods_services_id' => $material->id,
            'seting_time' => 0, 'unit_time' => 0, 'unit_cost' => 100, 'unit_price' => 120,
            'qty' => 0.5,
        ]);
        // Opération directe sur une partie du lot (planned_qty).
        Task::create([
            'label' => 'Laser lot', 'ordre' => 20, 'type' => 1,
            'order_lines_id' => $line->id, 'methods_services_id' => $laser->id,
            'seting_time' => 0.5, 'unit_time' => 0.1, 'unit_cost' => 4, 'unit_price' => 5,
            'qty' => 1, 'planned_qty' => 6,
        ]);

        // 2 sous-ensembles par pièce, chacun 3 sous-sous-ensembles.
        $sa  = SubAssembly::create(['ordre' => 10, 'order_lines_id' => $line->id, 'label' => 'A', 'qty' => 2, 'unit_price' => 0]);
        $sa2 = SubAssembly::create(['ordre' => 10, 'sub_assembly_id' => $sa->id, 'label' => 'A1', 'qty' => 3, 'unit_price' => 0]);
        Task::create([
            'label' => 'Laser SA', 'ordre' => 10, 'type' => 1,
            'sub_assembly_id' => $sa->id, 'methods_services_id' => $laser->id,
            'seting_time' => 0, 'unit_time' => 0.2, 'unit_cost' => 10, 'unit_price' => 12,
            'qty' => 1,
        ]);
        Task::create([
            'label' => 'Tôle SA2', 'ordre' => 20, 'type' => 3,
            'sub_assembly_id' => $sa2->id, 'methods_services_id' => $material->id,
            'seting_time' => 0, 'unit_time' => 0, 'unit_cost' => 100, 'unit_price' => 120,
            'qty' => 0.25,
        ]);

        $balance = (new OrderBusinessBalanceService())->getBusinessBalance($order->fresh());

        // Matière : 10 × 0,5 × 100 + 10 × 2 × 3 × 0,25 × 100 = 500 + 1 500.
        $this->assertEqualsWithDelta(2000, $balance['MATIERE']['total_cost'], 0.01);
        $this->assertEqualsWithDelta(2400, $balance['MATIERE']['total_price'], 0.01);

        // Laser : 6 × 4 (lot) + 10 × 2 × 10 (sous-ensemble) = 24 + 200.
        $this->assertEqualsWithDelta(224, $balance['LASER']['total_cost'], 0.01);
        $this->assertEqualsWithDelta(30 + 240, $balance['LASER']['total_price'], 0.01);
        // Heures : 6 × 0,1 + 0,5 réglage + 20 × 0,2.
        $this->assertEqualsWithDelta(1.1 + 4, $balance['LASER']['total_hours'], 0.01);
    }
}

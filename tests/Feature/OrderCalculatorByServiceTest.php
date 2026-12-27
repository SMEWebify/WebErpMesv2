<?php

namespace Tests\Feature;

use App\Models\Methods\MethodsServices;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\OrderCalculatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Totaux par poste des opérations d'une commande (graphiques de la fiche commande) :
 * même libellé = une seule entrée, temps / coût / prix × quantité de la ligne
 * (ou quantité propre de l'opération), réglage compté une fois.
 */
class OrderCalculatorByServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_are_summed_by_label(): void
    {
        $order   = Orders::factory()->create();
        $service = MethodsServices::factory()->create(['color' => '#123456']);
        $lineA   = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 10]);
        $lineB   = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 4]);

        $op = fn (OrderLines $line, array $a) => Task::factory()->create($a + [
            'order_lines_id' => $line->id, 'quote_lines_id' => null, 'products_id' => null,
            'methods_services_id' => $service->id, 'type' => 1, 'label' => 'Laser', 'planned_qty' => null,
        ]);
        $op($lineA, ['unit_time' => 0.5, 'seting_time' => 1, 'unit_cost' => 2, 'unit_price' => 3]);
        $op($lineB, ['unit_time' => 0.25, 'seting_time' => 2, 'unit_cost' => 1, 'unit_price' => 5]);
        $op($lineB, ['label' => 'Pliage', 'planned_qty' => 2, 'unit_time' => 1, 'seting_time' => 0.5, 'unit_cost' => 4, 'unit_price' => 6]);

        $calc = new OrderCalculatorService($order->fresh());

        // Laser : 10 × 0,5 + 4 × 0,25 ; Pliage : quantité propre 2 × 1.
        $this->assertEquals(['Pliage' => ['Pliage', 2.0, '#123456'], 'Laser' => ['Laser', 6.0, '#123456']], $calc->getTotalProductTimeByService());
        $this->assertEquals(['Pliage' => ['Pliage', 0.5, '#123456'], 'Laser' => ['Laser', 3.0, '#123456']], $calc->getTotalSettingTimeByService());
        $this->assertEquals(['Pliage' => ['Pliage', 8.0, '#123456'], 'Laser' => ['Laser', 24.0, '#123456']], $calc->getTotalCostByService());
        $this->assertEquals(['Pliage' => ['Pliage', 12.0, '#123456'], 'Laser' => ['Laser', 50.0, '#123456']], $calc->getTotalPriceByService());
    }

    /**
     * Commande issue d'un devis à sous-ensembles : les opérations rangées sous un
     * sous-ensemble ne portent que `sub_assembly_id`. Les graphiques étaient vides.
     */
    public function test_operations_of_nested_sub_assemblies_are_counted(): void
    {
        $order   = Orders::factory()->create();
        $service = MethodsServices::factory()->create(['color' => '#123456']);
        $line    = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 10]);

        $root  = SubAssembly::create(['ordre' => 1, 'order_lines_id' => $line->id, 'child_id' => 1, 'qty' => 2, 'unit_price' => 0]);
        $child = SubAssembly::create(['ordre' => 1, 'sub_assembly_id' => $root->id, 'child_id' => 1, 'qty' => 3, 'unit_price' => 0]);

        $op = fn (array $a) => Task::factory()->create($a + [
            'order_lines_id' => null, 'quote_lines_id' => null, 'products_id' => null,
            'methods_services_id' => $service->id, 'type' => 1, 'planned_qty' => null,
            'seting_time' => 1, 'unit_cost' => 0, 'unit_price' => 0,
        ]);
        $op(['sub_assembly_id' => $root->id, 'label' => 'Soudure', 'unit_time' => 1]);
        $op(['sub_assembly_id' => $child->id, 'label' => 'Laser', 'unit_time' => 0.5]);
        // Hors gamme technique : jamais compté.
        $op(['sub_assembly_id' => $child->id, 'label' => 'Tôle', 'type' => 3, 'unit_time' => 9]);

        $calc = new OrderCalculatorService($order->fresh());

        // Soudure : 10 × 2 × 1 ; Laser : 10 × 2 × 3 × 0,5.
        $this->assertEquals(
            ['Soudure' => ['Soudure', 20.0, '#123456'], 'Laser' => ['Laser', 30.0, '#123456']],
            $calc->getTotalProductTimeByService()
        );
        $this->assertEquals(
            ['Soudure' => ['Soudure', 1.0, '#123456'], 'Laser' => ['Laser', 1.0, '#123456']],
            $calc->getTotalSettingTimeByService()
        );
    }
}

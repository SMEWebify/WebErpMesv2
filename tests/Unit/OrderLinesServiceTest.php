<?php

namespace Tests\Unit;

use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\OrderLinesService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderLinesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_incoming_orders_excludes_canceled_orders(): void
    {
        Carbon::setTestNow('2026-03-10');

        $openOrder = Orders::factory()->create(['statu' => 1]);
        $canceledOrder = Orders::factory()->create(['statu' => 6]);

        OrderLines::factory()->create([
            'orders_id' => $openOrder->id,
            'delivery_date' => '2026-03-11',
            'delivery_status' => 1,
        ]);

        OrderLines::factory()->create([
            'orders_id' => $canceledOrder->id,
            'delivery_date' => '2026-03-11',
            'delivery_status' => 1,
        ]);

        $service = new OrderLinesService();
        $incomingOrders = $service->getIncomingOrders();

        $this->assertCount(1, $incomingOrders);
        $this->assertSame($openOrder->id, $incomingOrders->first()->orders_id);
    }

    public function test_week_deliveries_cover_five_working_days(): void
    {
        // Jeudi : jeudi, vendredi, lundi, mardi, mercredi
        Carbon::setTestNow('2026-03-12');

        $order = Orders::factory()->create(['statu' => 1]);
        $canceled = Orders::factory()->create(['statu' => 6]);

        $line = fn ($orderId, $date, $status = 1) => OrderLines::factory()->create([
            'orders_id' => $orderId,
            'delivery_date' => $date,
            'delivery_status' => $status,
        ]);

        $line($order->id, '2026-03-12');
        $line($order->id, '2026-03-12');          // même commande, même jour : une seule carte
        $line($order->id, '2026-03-14');          // samedi → lundi
        $line($order->id, '2026-03-18');          // mercredi, dernier jour
        $line($order->id, '2026-03-19');          // hors fenêtre
        $line($order->id, '2026-03-11');          // en retard : pas dans la semaine
        $line($order->id, '2026-03-13', 3);       // déjà livrée
        $line($canceled->id, '2026-03-13');       // commande annulée

        $week = (new OrderLinesService())->getWeekDeliveries();

        $this->assertSame(
            ['2026-03-12', '2026-03-13', '2026-03-16', '2026-03-17', '2026-03-18'],
            array_column($week, 'date')
        );
        $this->assertCount(1, $week[0]['orders']);
        $this->assertSame(2, $week[0]['orders'][0]['lines']);
        $this->assertSame([], $week[1]['orders']);
        $this->assertSame('2026-03-14', $week[2]['orders'][0]['delivery_date']);
        $this->assertSame([], $week[3]['orders']);
        $this->assertCount(1, $week[4]['orders']);
    }

    public function test_late_orders_summary_lists_most_late_first(): void
    {
        Carbon::setTestNow('2026-03-12');

        $recent = Orders::factory()->create(['statu' => 1]);
        $oldest = Orders::factory()->create(['statu' => 2]);
        $canceled = Orders::factory()->create(['statu' => 6]);

        $line = fn ($orderId, $date, $status = 1) => OrderLines::factory()->create([
            'orders_id' => $orderId,
            'delivery_date' => $date,
            'delivery_status' => $status,
        ]);

        $line($recent->id, '2026-03-10');
        $line($oldest->id, '2026-03-01');
        $line($oldest->id, '2026-03-05');
        $line($oldest->id, '2026-02-01', 3);     // livrée : ne compte pas
        $line($oldest->id, '2026-03-20');        // pas encore en retard
        $line($canceled->id, '2026-02-01');

        $summary = (new OrderLinesService())->getLateOrdersSummary();

        $this->assertSame(2, $summary['total']);
        $this->assertSame([$oldest->id, $recent->id], array_column($summary['orders'], 'orders_id'));
        $this->assertSame('2026-03-01', $summary['orders'][0]['delivery_date']);
        $this->assertSame(11, $summary['orders'][0]['days_late']);
        $this->assertSame(2, $summary['orders'][0]['late_lines']);
        $this->assertSame(2, $summary['orders'][1]['days_late']);
    }
}

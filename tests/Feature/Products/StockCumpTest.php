<?php

namespace Tests\Feature\Products;

use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CUMP recalculé à chaque entrée (StockService::createStockMove) : l'entrée
 * déjà écrite ne compte pas dans le stock « d'avant ».
 */
class StockCumpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private StockLocationProducts $slp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $service = MethodsServices::factory()->create(['type' => 3]);
        MethodsFamilies::factory()->create(['methods_services_id' => $service->id]);
        MethodsUnits::factory()->create();
        $this->slp = StockLocationProducts::factory()->create(['unit_cost' => 0]);
    }

    private function move(int $type, float $qty, float $price = 0): void
    {
        app(StockService::class)->createStockMove([
            'user_id' => $this->user->id, 'qty' => $qty, 'stock_location_products_id' => $this->slp->id,
            'typ_move' => $type, 'component_price' => $price,
        ]);
    }

    private function cump(): float
    {
        return (float) $this->slp->fresh()->unit_cost;
    }

    public function test_the_first_entry_sets_the_cump_to_its_price(): void
    {
        $this->move(3, 5, 100);

        $this->assertEquals(100.0, $this->cump());
    }

    public function test_entries_are_averaged_on_the_stock_before_them(): void
    {
        $this->move(3, 5, 100);
        $this->move(3, 5, 200);
        $this->assertEquals(150.0, $this->cump());

        $this->move(2, 4);
        $this->move(3, 4, 50);
        // (6 × 150 + 4 × 50) / 10
        $this->assertEquals(110.0, $this->cump());
    }

    public function test_an_entry_at_the_cump_leaves_it_unchanged(): void
    {
        $this->move(3, 3, 80);
        $this->move(5, 2, 80);

        $this->assertEquals(80.0, $this->cump());
    }

    public function test_an_entry_on_an_empty_or_negative_stock_takes_its_price(): void
    {
        $this->move(3, 2, 100);
        $this->move(2, 3);
        $this->move(3, 5, 60);

        $this->assertEquals(60.0, $this->cump());
    }

    public function test_an_entry_without_price_on_an_empty_stock_keeps_the_known_cump(): void
    {
        $this->move(3, 2, 100);
        $this->move(2, 2);
        $this->move(5, 1, 0);

        $this->assertEquals(100.0, $this->cump());
        $this->assertSame(3, StockMove::count());
    }
}

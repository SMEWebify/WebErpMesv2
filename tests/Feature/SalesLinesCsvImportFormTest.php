<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Onglet « Importation de lignes » des fiches devis et commande : formulaire partagé
 * (include/sales-lines-csv-import), chacun vers sa propre route d'import.
 */
class SalesLinesCsvImportFormTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());
    }

    public function test_the_quote_and_the_order_post_to_their_own_import_route(): void
    {
        $quote = Quotes::factory()->create(['statu' => 1]);
        $order = Orders::factory()->create(['statu' => 1]);

        $this->get(route('quotes.show', ['id' => $quote->id]))->assertOk()
            ->assertSee(route('quotes.lines.import', ['idQuote' => $quote->id]), false)
            ->assertSee('name="selling_price"', false);

        $this->get(route('orders.show', ['id' => $order->id]))->assertOk()
            ->assertSee(route('orders.lines.import', ['idOrder' => $order->id]), false)
            ->assertSee('name="delivery_date"', false);
    }
}

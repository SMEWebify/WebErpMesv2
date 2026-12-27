<?php

namespace Tests\Feature;

use App\Models\Companies\Companies;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsUnits;
use App\Models\Products\CustomerPriceList;
use App\Models\Products\Products;
use App\Models\User;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Grille tarifaire du tiroir des lignes de devis et de commande
 * (App\Services\Products\CustomerPriceGrid) : prix du client, de son segment et
 * généraux ; jamais ceux d'un autre client ni d'un autre segment.
 */
class CustomerPriceGridTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private Products $product;
    private Companies $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());

        MethodsUnits::factory()->create();
        MethodsFamilies::factory()->create();
        $this->product  = Products::factory()->create();
        $this->customer = Companies::factory()->create(['client_type' => 2]);
        $other          = Companies::factory()->create(['client_type' => 2]);

        $price = fn (array $a) => CustomerPriceList::create($a + ['products_id' => $this->product->id, 'min_qty' => 1, 'max_qty' => null]);
        $price(['companies_id' => $this->customer->id, 'price' => 8]);
        $price(['companies_id' => $other->id, 'price' => 7]);
        $price(['customer_type' => 2, 'price' => 9]);
        $price(['customer_type' => 3, 'price' => 6]);
        $price(['price' => 10]);
    }

    public function test_quote_and_order_lines_get_the_same_grid(): void
    {
        $quote = Quotes::factory()->create(['companies_id' => $this->customer->id]);
        $order = Orders::factory()->create(['companies_id' => $this->customer->id]);

        foreach ([
            route('quotes.lines.json.price-list', ['quoteId' => $quote->id, 'productId' => $this->product->id]),
            route('orders.lines.json.price-list', ['orderId' => $order->id, 'productId' => $this->product->id]),
        ] as $url) {
            $grid = $this->getJson($url)->assertOk()->json('price_list');

            $this->assertEqualsCanonicalizing([8.0, 9.0, 10.0], array_column($grid, 'price'));
            $this->assertEqualsCanonicalizing(['company', 'segment', 'general'], array_column($grid, 'scope'));
        }
    }
}

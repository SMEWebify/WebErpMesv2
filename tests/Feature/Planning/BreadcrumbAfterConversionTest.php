<?php

namespace Tests\Feature\Planning;

use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Régression : après conversion d'un devis en commande, drill-down dans un
 * sous-ensemble de la commande renvoyait vers « quotes.show » dans le
 * breadcrumb. L'ancien `documentRootBreadcrumbStep` cherchait un devis avec
 * l'id de page avant d'essayer la commande — et à id égaux (cas fréquent sur
 * une petite instance), affichait le devis à la place de la commande.
 *
 * Phase 13b : le type réel du document est déduit de la racine de la chaîne
 * du sous-ensemble (sa clé portée `order_lines_id` / `quote_lines_id` /
 * `products_id`), pas de l'id de page de l'URL.
 */
class BreadcrumbAfterConversionTest extends TestCase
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

    public function test_the_breadcrumb_of_a_sub_assembly_points_to_the_order_not_the_quote_when_ids_collide(): void
    {
        // Setup : un devis et une commande avec le MÊME id (cas qu'on
        // retrouve en prod quand les documents ont été créés dans le même
        // ordre). Le bug fallback faisait partir vers le devis.
        $quote = Quotes::factory()->create(['statu' => 3]); // Gagné (converti)
        $order = Orders::factory()->create(['id' => $quote->id, 'statu' => 1]);
        $this->assertSame($quote->id, $order->id, 'Les id doivent coller pour reproduire le bug');

        $ql = QuoteLines::factory()->create(['quotes_id' => $quote->id, 'line_type' => 'article', 'qty' => 1]);
        $ol = OrderLines::factory()->create(['orders_id' => $order->id, 'quote_lines_id' => $ql->id, 'line_type' => 'article', 'qty' => 1]);

        // SA rattaché à la ligne de COMMANDE (comme après conversion).
        $sa = SubAssembly::create([
            'order_lines_id' => $ol->id, 'ordre' => 1, 'qty' => 1,
            'unit_price' => 0, 'code' => 'SA-ORDER',
        ]);
        Task::factory()->create([
            'sub_assembly_id' => $sa->id, 'order_lines_id' => null,
            'quote_lines_id' => null, 'products_id' => null,
            'type' => 1, 'ordre' => 10,
        ]);

        // Drill-down vers le SA : URL conserve id_page = id de la commande.
        $response = $this->getJson(route('task.manage.json.initial', [
            'id_type' => 'sub_assembly_id',
            'id_page' => $order->id, // id de page = id de la commande
            'id_line' => $sa->id,
        ]))->assertOk();

        $breadcrumb = $response->json('breadcrumb');
        $this->assertNotEmpty($breadcrumb, 'Breadcrumb vide');

        // Premier élément = document racine. Après le fix, doit pointer vers
        // la commande (orders.show), pas vers le devis (quotes.show).
        $documentStep = $breadcrumb[0];
        $this->assertSame('document', $documentStep['type']);
        $this->assertStringContainsString('/orders/', $documentStep['url'],
            'Le breadcrumb d\'un SA d\'une commande doit renvoyer vers la commande, pas le devis');
        $this->assertStringNotContainsString('/quotes/', $documentStep['url'],
            'Le breadcrumb pointe vers le devis alors que le SA est sous une commande');
    }
}

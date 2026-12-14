<?php

namespace Tests\Feature;

use App\Models\Companies\Companies;
use App\Models\Purchases\Purchases;
use App\Models\User;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Même faille que GHSA-rqxq-q992-xj2h, sur les ventes et les achats : quotes-menu,
 * orders-menu, order-confirmations-menu, deliverys-menu, returns-menu,
 * invoices-menu et purchases-menu ne masquaient que l'entrée de menu, donc un rôle
 * sans eux (asset_manager) lisait et modifiait ces documents par l'URL.
 */
class SalesPurchasesAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Préfixe d'URL → permission(s) exigée(s) par chaque route. */
    private const MODULES = [
        'quotes'              => 'quotes-menu',
        'orders'              => 'orders-menu',
        'pre-orders'          => 'orders-menu',
        'order-confirmations' => 'order-confirmations-menu',
        'deliverys'           => 'deliverys-menu',
        'returns'             => 'returns-menu',
        'invoices'            => 'invoices-menu',
        'proformas'           => 'invoices-menu',
        'credit-notes'        => 'invoices-menu',
        'purchases'           => 'purchases-menu',
    ];

    /** Routes de ces préfixes volontairement ouvertes à un autre droit, ou à tous. */
    private const SHARED = [
        // Sélecteur société → adresse / contact de plusieurs fiches (CRM, ventes, achats).
        'invoices.company-ac'                    => null,
        // Écran Retours.
        'deliverys.json.lines'                   => 'deliverys-menu|returns-menu',
        // Visa documentaire des réceptions (menu Qualité).
        'purchases.receipt.document-check'       => 'reception-document-check',
        'purchases.receipt.document-check.json'  => 'reception-document-check',
        'purchase.receipts.lines.document-check' => 'reception-document-check',
    ];

    private const PDF = [
        'pdf.quote'              => 'quotes-menu',
        'pdf.order'              => 'orders-menu',
        'pdf.orders.confirm'     => 'order-confirmations-menu',
        'pdf.delivery'           => 'deliverys-menu',
        'pdf.invoice'            => 'invoices-menu',
        'pdf.proforma'           => 'invoices-menu',
        'pdf.credit.note'        => 'invoices-menu',
        'pdf.facturex'           => 'invoices-menu',
        'pdf.purchase.quotation' => 'purchases-menu',
        'pdf.purchase'           => 'purchases-menu',
        'pdf.receipt'            => 'purchases-menu',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        foreach (array_unique(self::MODULES) as $permission) {
            Permission::findOrCreate($permission);
        }
        Permission::findOrCreate('asset_manager');
        Role::findOrCreate('asset_manager')->givePermissionTo('asset_manager');
    }

    private function assetManager(): User
    {
        $user = User::factory()->create();
        $user->assignRole('asset_manager');

        return $user;
    }

    /**
     * Garde-fou : une route ajoutée plus tard dans un de ces groupes sans sa
     * permission fait échouer ce test.
     */
    public function test_every_sales_and_purchases_route_requires_its_module_permission(): void
    {
        $prefixes = implode('|', array_map('preg_quote', array_keys(self::MODULES)));
        $checked = 0;
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            if (!preg_match('#^(?:[a-z]{2}/)?(' . $prefixes . ')(/|$)#', $route->uri(), $m)) {
                continue;
            }
            $checked++;
            $name = $route->getName();
            $expected = array_key_exists($name, self::SHARED) ? self::SHARED[$name] : self::MODULES[$m[1]];
            if ($expected === null) {
                continue;
            }
            if (!in_array('permission:' . $expected, $route->gatherMiddleware(), true)) {
                $missing[] = $route->uri() . ' (' . $name . ') → permission:' . $expected;
            }
        }

        $this->assertGreaterThan(100, $checked);
        $this->assertSame([], $missing, "Routes sans leur permission :\n" . implode("\n", $missing));
    }

    public function test_every_document_pdf_requires_its_module_permission(): void
    {
        foreach (self::PDF as $name => $permission) {
            $this->assertContains(
                'permission:' . $permission,
                Route::getRoutes()->getByName($name)->gatherMiddleware(),
                $name
            );
        }
    }

    public function test_a_role_without_the_module_permission_cannot_list_the_documents(): void
    {
        $user = $this->assetManager();

        foreach (['quotes.json.list', 'orders.json.list', 'order.confirmations.json.list', 'deliverys.json.list',
                  'returns.json.list', 'invoices.json.list', 'proformas.json.list', 'credit-notes.json.list',
                  'purchases.json.list'] as $name) {
            $this->actingAs($user)->getJson(route($name))->assertForbidden();
        }
    }

    public function test_a_role_without_the_module_permission_cannot_open_the_documents(): void
    {
        $user = $this->assetManager();

        $this->actingAs($user)->get(route('quotes.show', ['id' => Quotes::factory()->create()->id]))->assertForbidden();
        $this->actingAs($user)->get(route('orders.show', ['id' => Orders::factory()->create()->id]))->assertForbidden();
        $this->actingAs($user)->get(route('deliverys.show', ['id' => Deliverys::factory()->create()->id]))->assertForbidden();
        $this->actingAs($user)->get(route('invoices.show', ['id' => Invoices::factory()->create()->id]))->assertForbidden();
        $this->actingAs($user)->get(route('purchases.show', ['id' => Purchases::factory()->create()->id]))->assertForbidden();
        $this->actingAs($user)->get(route('pdf.invoice', ['Document' => Invoices::factory()->create()->id]))->assertForbidden();
    }

    public function test_a_role_without_the_module_permission_cannot_edit_an_invoice(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 1, 'label' => 'Original']);

        $this->actingAs($this->assetManager())
            ->post(route('invoices.update', ['id' => $invoice->id]), ['id' => $invoice->id, 'label' => 'Tampered'])
            ->assertForbidden();

        $this->assertSame('Original', $invoice->fresh()->label);
    }

    public function test_a_role_without_the_module_permission_cannot_edit_a_purchase(): void
    {
        $purchase = Purchases::factory()->create(['label' => 'Original']);

        $this->actingAs($this->assetManager())
            ->post(route('purchase.update', ['id' => $purchase->id]), ['id' => $purchase->id, 'label' => 'Tampered'])
            ->assertForbidden();

        $this->assertSame('Original', $purchase->fresh()->label);
    }

    public function test_the_company_address_contact_lookup_stays_available_to_every_role(): void
    {
        // Fiches piste, opportunité, devis, commande et achat (form-select-companie).
        $company = Companies::factory()->create();

        $this->actingAs($this->assetManager())
            ->getJson(route('invoices.company-ac', ['companies_id' => $company->id]))
            ->assertOk();
    }

    public function test_the_module_permission_grants_access(): void
    {
        $user = $this->assetManager();
        $user->givePermissionTo(['quotes-menu', 'invoices-menu', 'purchases-menu']);

        $this->actingAs($user)->getJson(route('quotes.json.list'))->assertOk();
        $this->actingAs($user)->getJson(route('invoices.json.list'))->assertOk();
        $this->actingAs($user)->getJson(route('purchases.json.list'))->assertOk();
    }

    public function test_returns_can_read_delivery_lines_without_the_delivery_module(): void
    {
        $user = $this->assetManager();
        Permission::findOrCreate('returns-menu');
        $user->givePermissionTo('returns-menu');

        $this->actingAs($user)
            ->getJson(route('deliverys.json.lines', ['id' => Deliverys::factory()->create()->id]))
            ->assertOk();
    }
}

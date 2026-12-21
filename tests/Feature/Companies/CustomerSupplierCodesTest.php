<?php

namespace Tests\Feature\Companies;

use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\Companies\CustomerSupplierCode;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\Purchases;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Documents\DocumentPdfService;
use App\Services\Purchases\PurchaseCustomerCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Code d'un client chez un fournisseur (client DEC chez nous, DECO chez le
 * fournisseur 1, COUPE chez le fournisseur 2) et notre code client chez le
 * fournisseur : imprimés sur la commande d'achat, en en-tête si elle ne concerne
 * qu'un client, sous chaque ligne sinon.
 */
class CustomerSupplierCodesTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private Companies $customer;
    private Companies $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        $this->actingAs(User::factory()->create());
        app()->setLocale('fr');

        app()->forgetInstance('Factory');
        app()->instance('Factory', Factory::create(['name' => 'Métallerie', 'curency' => 'EUR', 'pdf_header_font_color' => '#dddddd']));

        \App\Models\Methods\MethodsUnits::factory()->create();

        $this->customer = Companies::factory()->create(['code' => 'DEC', 'label' => 'Découpe', 'statu_customer' => 2]);
        $this->supplier = Companies::factory()->create(['label' => 'Aciers', 'statu_supplier' => 2]);
    }

    private function orderLine(Companies $customer): OrderLines
    {
        $order = Orders::factory()->create(['companies_id' => $customer->id, 'type' => 1, 'statu' => 2]);

        return OrderLines::factory()->create([
            'orders_id' => $order->id, 'qty' => 1, 'ordre' => 1, 'line_type' => 'article',
            'delivered_qty' => 0, 'invoiced_qty' => 0, 'delivery_status' => 1, 'invoice_status' => 1,
        ]);
    }

    private function task(array $attributes): Task
    {
        return Task::factory()->create($attributes + [
            'order_lines_id' => null, 'quote_lines_id' => null, 'products_id' => null,
            'sub_assembly_id' => null, 'component_id' => null,
        ]);
    }

    private function purchase(array $taskIds, array $attributes = []): Purchases
    {
        $purchase = Purchases::factory()->create($attributes + ['companies_id' => $this->supplier->id, 'statu' => 1]);

        foreach (array_values($taskIds) as $i => $taskId) {
            PurchaseLines::create([
                'purchases_id' => $purchase->id, 'tasks_id' => $taskId, 'ordre' => $i + 1, 'code' => 'L' . $i,
                'label' => 'Tôle', 'qty' => 1, 'selling_price' => 10, 'discount' => 0,
                'unit_price_after_discount' => 10, 'total_selling_price' => 10,
            ]);
        }

        return $purchase->fresh();
    }

    private function code(Companies $customer, string $code, ?Companies $supplier = null): void
    {
        CustomerSupplierCode::create(['customer_id' => $customer->id, 'supplier_id' => ($supplier ?? $this->supplier)->id, 'code' => $code]);
    }

    private function html(Purchases $purchase): string
    {
        return app(DocumentPdfService::class)->html($purchase->fresh());
    }

    public function test_a_single_customer_order_prints_the_code_in_the_header(): void
    {
        $this->code($this->customer, 'DECO');
        $other = Companies::factory()->create(['statu_supplier' => 2]);
        $this->code($this->customer, 'COUPE', $other);
        $this->supplier->update(['supplier_account_code' => 'CPT-778']);

        $line = $this->orderLine($this->customer);
        $purchase = $this->purchase([
            $this->task(['order_lines_id' => $line->id])->id,
            $this->task(['order_lines_id' => $line->id])->id,
        ]);

        $html = $this->html($purchase);

        $this->assertStringContainsString("\nNotre code client : CPT-778", $html);
        $this->assertStringContainsString("\nCode de votre client : DECO", $html);
        $this->assertStringNotContainsString('COUPE', $html, 'Code chez un autre fournisseur.');
        $this->assertSame(1, substr_count($html, 'Code de votre client'), 'En-tête seulement.');
    }

    public function test_a_multi_customer_order_prints_the_code_under_each_line(): void
    {
        $second = Companies::factory()->create(['code' => 'MEC', 'statu_customer' => 2]);
        $third  = Companies::factory()->create(['statu_customer' => 2]);
        $this->code($this->customer, 'DECO');
        $this->code($second, 'MECA-12');

        $purchase = $this->purchase([
            $this->task(['order_lines_id' => $this->orderLine($this->customer)->id])->id,
            $this->task(['order_lines_id' => $this->orderLine($second)->id])->id,
            $this->task(['order_lines_id' => $this->orderLine($third)->id])->id,
        ]);

        $html = $this->html($purchase);

        $this->assertStringContainsString('<br><small>Code de votre client : DECO</small></td>', $html);
        $this->assertStringContainsString('<br><small>Code de votre client : MECA-12</small></td>', $html);
        $this->assertSame(2, substr_count($html, 'Code de votre client'), 'Ni en-tête, ni ligne du client sans code.');
    }

    public function test_the_customer_is_found_through_sub_assemblies_and_quotes(): void
    {
        $this->code($this->customer, 'DECO');

        $root  = SubAssembly::create(['ordre' => 1, 'order_lines_id' => $this->orderLine($this->customer)->id, 'child_id' => 1, 'qty' => 1, 'unit_price' => 0]);
        $child = SubAssembly::create(['ordre' => 1, 'sub_assembly_id' => $root->id, 'child_id' => 1, 'qty' => 1, 'unit_price' => 0]);
        $purchase = $this->purchase([$this->task(['sub_assembly_id' => $child->id])->id]);

        $this->assertSame(['header' => 'DECO', 'lines' => []], app(PurchaseCustomerCodes::class)->forPurchase($purchase));

        $quote = \App\Models\Workflow\Quotes::factory()->create(['companies_id' => $this->customer->id]);
        $quoteLine = \App\Models\Workflow\QuoteLines::factory()->create(['quotes_id' => $quote->id]);
        $purchase = $this->purchase([$this->task(['quote_lines_id' => $quoteLine->id])->id]);

        $this->assertSame('DECO', app(PurchaseCustomerCodes::class)->forPurchase($purchase)['header']);
    }

    public function test_an_order_without_operation_uses_the_linked_affair(): void
    {
        $this->code($this->customer, 'DECO');
        $order = Orders::factory()->create(['companies_id' => $this->customer->id, 'type' => 1]);

        $purchase = $this->purchase([0], ['orders_id' => $order->id]);

        $this->assertStringContainsString("\nCode de votre client : DECO", $this->html($purchase));
    }

    public function test_nothing_is_printed_without_code(): void
    {
        $purchase = $this->purchase([$this->task(['order_lines_id' => $this->orderLine($this->customer)->id])->id]);

        $this->assertSame('', $purchase->printCustomerCodesCaption());
        $this->assertStringNotContainsString('Code de votre client', $this->html($purchase));
    }

    public function test_codes_are_saved_replaced_and_deleted_from_either_sheet(): void
    {
        $store = fn (string $code, int $returnTo) => $this->post(route('companies.supplier-codes.store'), [
            'customer_id' => $this->customer->id, 'supplier_id' => $this->supplier->id,
            'code' => $code, 'return_to' => $returnTo,
        ]);

        $store(' DECO ', $this->customer->id)
            ->assertRedirect(route('companies.show', ['id' => $this->customer->id]) . '#Company');
        $store('DECO-2', $this->supplier->id)
            ->assertRedirect(route('companies.show', ['id' => $this->supplier->id]) . '#Company');

        $this->assertSame(['DECO-2'], CustomerSupplierCode::pluck('code')->all(), 'Un seul code par couple, remplacé.');

        $this->post(route('companies.supplier-codes.store'), [
            'customer_id' => $this->customer->id, 'supplier_id' => $this->customer->id, 'code' => 'X',
        ])->assertSessionHasErrors('supplier_id');

        $this->delete(route('companies.supplier-codes.destroy', ['code' => CustomerSupplierCode::value('id')]), ['return_to' => $this->supplier->id])
            ->assertRedirect(route('companies.show', ['id' => $this->supplier->id]) . '#Company');
        $this->assertSame(0, CustomerSupplierCode::count());
    }

    public function test_both_sheets_list_the_codes(): void
    {
        // La fiche entière ne s'affiche pas sous SQLite (FLOOR des indicateurs) : la carte seule.
        $this->code($this->customer, 'DECO');
        // Hors requête, $errors n'est pas partagé (le composant Tom Select le lit)
        \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag());
        $render = fn (Companies $company, bool $customer) => view('include.customer-supplier-codes', [
            'company' => $company,
            'codes'   => [
                'atSuppliers' => $customer ? $company->codesAtSuppliers()->with('supplier')->get() : null,
                'ofCustomers' => $customer ? null : $company->customerCodes()->with('customer')->get(),
                'suppliers'   => $customer ? collect([$this->supplier]) : collect(),
                'customers'   => $customer ? collect() : collect([$this->customer]),
            ],
        ])->render();

        $html = $render($this->customer, true);
        $this->assertStringContainsString('Codes chez nos fournisseurs', $html);
        $this->assertStringContainsString('<strong>DECO</strong>', $html);
        $this->assertStringContainsString('name="supplier_id"', $html);

        $html = $render($this->supplier, false);
        $this->assertStringContainsString('Codes de nos clients chez ce fournisseur', $html);
        $this->assertStringContainsString('<strong>DECO</strong>', $html);
        $this->assertStringContainsString('name="customer_id"', $html);
    }

    public function test_our_account_code_is_saved_from_the_company_form(): void
    {
        $this->postJson(route('companies.json.update', $this->supplier->id), [
            'code' => $this->supplier->code, 'label' => $this->supplier->label,
            'supplier_account_code' => 'CPT-778',
        ])->assertOk();

        $this->assertSame('CPT-778', $this->supplier->fresh()->supplier_account_code);
    }
}

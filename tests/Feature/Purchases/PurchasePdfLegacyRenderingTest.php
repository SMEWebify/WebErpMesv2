<?php

namespace Tests\Feature\Purchases;

use App\Models\Accounting\AccountingVat;
use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Companies\CustomerSupplierCode;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Task;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\Purchases;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Documents\DocumentPdfService;
use App\Services\Documents\PdfLayoutRegistry;
use App\Services\Purchases\PurchaseCustomerDelivery;
use App\Services\PdfThemeResolver;
use App\Services\PurchaseCalculatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Non-régression du PDF de commande d'achat.
 *
 * Les références de tests/Fixtures/pdf-purchases ont été rendues AVANT
 * l'introduction des clauses qualité : une commande sans clause doit produire
 * exactement le même HTML. Ne jamais régénérer une référence existante pour
 * faire passer ce test (une référence absente est écrite, test incomplet).
 */
class PurchasePdfLegacyRenderingTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private const FIXTURES = __DIR__ . '/../../Fixtures/pdf-purchases';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());

        app()->forgetInstance('Factory');
        $factory = Factory::create([
            'name'                  => 'Métallerie Dupont',
            'address'               => '12 rue des Forges',
            'zipcode'               => '35000',
            'city'                  => 'Rennes',
            'phone_number'          => '02 99 00 00 00',
            'mail'                  => 'contact@dupont.test',
            'curency'               => 'EUR',
            'pdf_header_font_color' => '#dddddd',
        ]);
        app()->instance('Factory', $factory);
    }

    public static function views(): array
    {
        return [
            'vue standard'      => ['print/pdf-purchases', 'standard'],
            'vue personnalisée' => ['print/custom/pdf-purchases', 'custom'],
        ];
    }

    #[DataProvider('views')]
    public function test_a_purchase_order_without_clause_renders_as_before(string $view, string $suffix): void
    {
        $purchase = $this->makePurchase();

        $this->assertMatchesReference("purchase-{$suffix}.html", $this->render($view, $purchase->fresh()));
    }

    /**
     * Chemin du bouton PDF et des e-mails : sans clause, le service remet à dompdf
     * le HTML de la vue résolue, sans rien y ajouter.
     */
    public function test_the_print_service_adds_nothing_to_an_order_without_clause(): void
    {
        $purchase = $this->makePurchase();
        $view     = app(PdfThemeResolver::class)->resolveForDocument($purchase, 'print/pdf-purchases', app('Factory'));

        $this->assertSame(
            $this->render($view, $purchase->fresh()),
            $this->stabilize(app(DocumentPdfService::class)->html($purchase->fresh()))
        );
    }

    /**
     * Désignation fournisseur : imprimée sous la référence fournisseur quand la
     * ligne en porte une (sinon rendu identique, cf. tests ci-dessus).
     */
    public function test_the_supplier_description_is_printed_under_the_supplier_reference(): void
    {
        $purchase = $this->makePurchase();
        PurchaseLines::where('purchases_id', $purchase->id)->where('ordre', 1)->update(['supplier_label' => 'Tôle DC01 décapée huilée']);

        $html = app(DocumentPdfService::class)->html($purchase->fresh());

        $this->assertStringContainsString('AO-221<br><small>Tôle DC01 décapée huilée</small></td>', $html);
    }

    /**
     * Langue du bon de commande choisie à l'impression (fournisseur étranger),
     * comme pour les devis : ?lang= limité à config('pdf.languages').
     */
    public function test_the_purchase_order_prints_in_the_chosen_language(): void
    {
        $purchase = $this->makePurchase();
        $url      = fn (array $query) => route('pdf.purchase', ['Document' => $purchase->id] + $query);

        $this->get($url([]))->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=PU-0001.pdf');
        $this->get($url(['lang' => 'en']))->assertOk();
        $this->get($url(['lang' => 'fr']))->assertOk();
        $this->get($url(['lang' => 'nl']))->assertNotFound();

        $locale = app()->getLocale();
        $this->assertStringContainsString('Purchase Order', app(DocumentPdfService::class)->html($purchase->fresh(), null, 'en'));
        $this->assertStringContainsString('Commande achat', app(DocumentPdfService::class)->html($purchase->fresh(), null, 'fr'));
        $this->assertSame($locale, app()->getLocale(), "La langue de l'utilisateur est rétablie.");
    }

    // ------------------------------------------------------------------
    // Modèle « Livraison directe chez le client » (achat-revente)
    // ------------------------------------------------------------------

    /** Rattache la première ligne d'achat à une opération d'une commande client livrée à cette adresse. */
    private function serveCustomerOrder(Purchases $purchase, string $code, CompaniesAddresses $address, int $ordre = 1): void
    {
        $order = Orders::factory()->create([
            'code' => $code, 'type' => 1, 'statu' => 1,
            'companies_id' => $address->companies_id, 'companies_addresses_id' => $address->id,
            'companies_contacts_id' => CompaniesContacts::factory()->create(['companies_id' => $address->companies_id, 'name' => 'Martin', 'first_name' => 'Paul', 'civility' => 'M.'])->id,
        ]);
        $line = OrderLines::factory()->create(['orders_id' => $order->id]);
        $task = Task::factory()->create(['order_lines_id' => $line->id, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null]);

        PurchaseLines::where('purchases_id', $purchase->id)->where('ordre', $ordre)->update(['tasks_id' => $task->id]);
    }

    private function customerAddress(string $city): CompaniesAddresses
    {
        $customer = Companies::factory()->create(['label' => 'Agrimeca Industrie']);

        return CompaniesAddresses::factory()->create([
            'companies_id' => $customer->id, 'adress' => '3 rue de la Mécanique',
            'zipcode' => '35500', 'city' => $city, 'country' => 'France',
        ]);
    }

    public function test_the_direct_delivery_layout_prints_the_customer_address(): void
    {
        $purchase = $this->makePurchase();
        $this->serveCustomerOrder($purchase, 'OR-141', $this->customerAddress('Vitré'));

        $this->assertSame(__('pdf_layouts.purchase_delivery_factory'), app(PdfLayoutRegistry::class)->available('print/pdf-purchases')['short']->label());
        $this->assertArrayHasKey('direct-delivery', app(PdfLayoutRegistry::class)->available('print/pdf-purchases'));

        $html = app(DocumentPdfService::class)->html($purchase->fresh(), 'direct-delivery');
        $this->assertStringContainsString(__('pdf_layouts.direct_delivery_title'), $html);
        $this->assertStringContainsString('Agrimeca Industrie', $html);
        $this->assertStringContainsString('3 rue de la Mécanique', $html);
        $this->assertStringContainsString('VITRÉ', $html);
        $this->assertStringContainsString('M. Paul Martin', $html);
        $this->assertStringContainsString('OR-141', $html);

        // Modèle par défaut : livraison chez nous, rien du client final.
        $this->assertStringNotContainsString('Agrimeca Industrie', app(DocumentPdfService::class)->html($purchase->fresh()));

        // Même modèle en anglais (fournisseur étranger).
        $this->assertStringContainsString('Direct delivery to our customer', app(DocumentPdfService::class)->html($purchase->fresh(), 'direct-delivery', 'en'));
    }

    public function test_the_direct_delivery_order_prints_both_customer_codes(): void
    {
        $purchase = $this->makePurchase();
        $address  = $this->customerAddress('Vitré');
        $this->serveCustomerOrder($purchase, 'OR-141', $address);
        $purchase->companie->forceFill(['supplier_account_code' => 'ZIN-0042'])->save();
        CustomerSupplierCode::create(['customer_id' => $address->companies_id, 'supplier_id' => $purchase->companies_id, 'code' => 'WT-778']);

        $this->assertSame(['account' => 'ZIN-0042', 'customer' => 'WT-778'], $purchase->fresh()->customerCodeParts());

        $html = app(DocumentPdfService::class)->html($purchase->fresh(), 'direct-delivery');
        $this->assertStringContainsString('ZIN-0042', $html);
        $this->assertStringContainsString('WT-778', $html);
    }

    public function test_the_standard_view_also_prints_the_customer_address(): void
    {
        config(['pdf.custom_layouts_path' => 'print/__no_custom_layouts', 'pdf.custom_client' => null]);
        app()->forgetInstance(PdfLayoutRegistry::class);
        app()->forgetInstance(DocumentPdfService::class);

        $purchase = $this->makePurchase();
        $this->serveCustomerOrder($purchase, 'OR-141', $this->customerAddress('Vitré'));

        $html = app(DocumentPdfService::class)->html($purchase->fresh(), 'direct-delivery');
        $this->assertStringContainsString('Agrimeca Industrie', $html);
        $this->assertStringContainsString('Aciers de l&#039;Ouest', $html); // fournisseur toujours imprimé
    }

    public function test_several_customer_addresses_are_never_guessed(): void
    {
        $purchase = $this->makePurchase();
        $this->serveCustomerOrder($purchase, 'OR-141', $this->customerAddress('Vitré'), 1);
        $this->serveCustomerOrder($purchase, 'OR-142', $this->customerAddress('Fougères'), 2);

        $delivery = app(PurchaseCustomerDelivery::class)->for($purchase);
        $this->assertTrue($delivery['ambiguous']);
        $this->assertNull($delivery['address']);
        $this->assertSame(['OR-141', 'OR-142'], $delivery['orders']);

        $html = app(DocumentPdfService::class)->html($purchase->fresh(), 'direct-delivery');
        $this->assertStringContainsString(__('pdf_layouts.direct_delivery_ambiguous'), $html);
        $this->assertStringNotContainsString('Vitré', $html);
    }

    public function test_a_purchase_without_customer_order_asks_for_the_address(): void
    {
        $html = app(DocumentPdfService::class)->html($this->makePurchase()->fresh(), 'direct-delivery');

        $this->assertStringContainsString(__('pdf_layouts.direct_delivery_missing'), $html);
    }

    private function render(string $view, Purchases $Document): string
    {
        // Vue personnalisée : celle du dossier client (PDF_CUSTOM_CLIENT) en priorité.
        if (str_contains($view, '/custom/')) {
            $view = app(PdfThemeResolver::class)->customView(str_replace('/custom/', '/', $view)) ?? $view;
        }

        if (!View::exists($view)) {
            $this->markTestSkipped("Vue {$view} absente (les vues personnalisées ne sont pas versionnées).");
        }

        $calculator          = new PurchaseCalculatorService($Document);
        $typeDocumentName    = __('general_content.purchase_order_trans_key');
        $Factory             = app('Factory');
        $formattedTotalPrice = Number::currency($calculator->getTotalPrice(), 'EUR', config('app.locale'));
        $formattedSubPrice   = Number::currency($calculator->getSubTotal(), 'EUR', config('app.locale'));
        $vatPrice            = $calculator->getVatTotal();
        $normalizeCurrency   = fn ($value) => str_replace(["\u{00A0}", "\u{202F}"], ' ', (string) $value);
        $image               = null;
        $customCss           = null;
        $printRows           = null;

        $Document->Lines = $Document->PurchaseLines;
        unset($Document->PurchaseLines);

        return $this->stabilize(view($view, compact(
            'typeDocumentName', 'Document', 'Factory', 'formattedTotalPrice',
            'formattedSubPrice', 'vatPrice', 'image', 'customCss', 'normalizeCurrency', 'printRows'
        ))->render());
    }

    // La vue imprime la date du jour et l'année du copyright : seules parties variables.
    private function stabilize(string $html): string
    {
        return str_replace([date('Y-m-d'), '&copy; ' . date('Y')], ['{{today}}', '&copy; {{year}}'], $html);
    }

    private function assertMatchesReference(string $name, string $html): void
    {
        $path = self::FIXTURES . '/' . $name;

        if (!is_file($path)) {
            if (!is_dir(self::FIXTURES)) {
                mkdir(self::FIXTURES, 0777, true);
            }
            file_put_contents($path, $html);
            $this->markTestIncomplete("Référence {$name} créée : relancer le test.");
        }

        $normalize = fn (string $s) => str_replace("\r\n", "\n", $s);

        $this->assertSame($normalize(file_get_contents($path)), $normalize($html), "Le rendu de {$name} a changé.");
    }

    private function makePurchase(): Purchases
    {
        $company = Companies::factory()->create(['label' => 'Aciers de l\'Ouest']);
        $contact = CompaniesContacts::factory()->create([
            'companies_id' => $company->id, 'civility' => 'Mme', 'first_name' => 'Anne',
            'name' => 'Durand', 'number' => '06 11 11 11 11', 'mail' => 'anne@aciers.test',
        ]);
        $address = CompaniesAddresses::factory()->create([
            'companies_id' => $company->id, 'adress' => '5 quai des Aciéries',
            'zipcode' => '56100', 'city' => 'Lorient', 'province' => 'Morbihan', 'country' => 'France',
        ]);

        $purchase = Purchases::factory()->create([
            'code' => 'PU-0001', 'label' => 'Tôles', 'statu' => 1,
            'companies_id' => $company->id, 'companies_contacts_id' => $contact->id,
            'companies_addresses_id' => $address->id, 'comment' => 'Livraison quai 2',
        ]);

        $vat  = AccountingVat::factory()->create(['label' => 'TVA 20', 'rate' => 20]);
        $unit = MethodsUnits::factory()->create(['code' => 'KG', 'label' => 'Kilogramme']);

        foreach ([
            ['ordre' => 1, 'code' => 'T-DC01', 'label' => 'Tôle DC01 2 mm', 'supplier_ref' => 'AO-221', 'qty' => 1500, 'selling_price' => 1.1, 'discount' => 0, 'ind' => null],
            ['ordre' => 2, 'code' => 'T-304',  'label' => 'Tôle inox 304 3 mm', 'supplier_ref' => null, 'qty' => 200, 'selling_price' => 4.25, 'discount' => 5, 'ind' => 'B'],
        ] as $row) {
            PurchaseLines::create($row + PurchaseLines::netPrices($row['selling_price'], $row['qty'], $row['discount']) + [
                'purchases_id' => $purchase->id, 'tasks_id' => 0,
                'methods_units_id' => $unit->id, 'accounting_vats_id' => $vat->id,
            ]);
        }

        return $purchase;
    }
}

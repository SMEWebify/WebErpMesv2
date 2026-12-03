<?php

namespace Tests\Feature;

use App\Models\Accounting\AccountingVat;
use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\User;
use App\Models\Workflow\CreditNotes;
use App\Models\Workflow\InvoiceLines;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\OrderLines;
use App\Services\Documents\DocumentPdfService;
use App\Services\PdfThemeResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PDF de facture et d'avoir, vue standard (#1243, point 3). */
class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());

        // Vue standard même sur une machine où une vue print/custom est déployée.
        $this->app->instance(PdfThemeResolver::class, new class(config()) extends PdfThemeResolver {
            public function resolve(string $baseViewKey, ?Factory $factory = null): string
            {
                return $baseViewKey;
            }
        });
    }

    public function test_a_reprinted_invoice_keeps_its_own_date(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 2]);
        $invoice->forceFill(['created_at' => '2026-01-15 09:00:00'])->save();

        $html = app(DocumentPdfService::class)->html($invoice->fresh());

        $this->assertStringContainsString(': 2026-01-15', $html);
        $this->assertStringNotContainsString(': ' . now()->format('Y-m-d'), $html);
    }

    public function test_a_reprinted_credit_note_keeps_its_own_date(): void
    {
        $creditNote = CreditNotes::factory()->create();
        $creditNote->forceFill(['created_at' => '2026-02-20 09:00:00'])->save();

        $html = app(DocumentPdfService::class)->html($creditNote->fresh());

        $this->assertStringContainsString(': 2026-02-20', $html);
        $this->assertStringNotContainsString(': ' . now()->format('Y-m-d'), $html);
    }

    public function test_an_invoice_prints_its_mandatory_notices(): void
    {
        $this->identifyParties();
        $invoice = $this->invoiceWithExemptLine(['statu' => 2, 'invoice_type' => 1, 'due_date' => '2026-03-31']);

        $html = app(DocumentPdfService::class)->html($invoice);

        $this->assertStringContainsString(__('invoice_print.due_date') . ' : 2026-03-31', $html);
        $this->assertStringContainsString('000000002', $html);          // SIREN vendeur
        $this->assertStringContainsString('FR18000000002', $html);      // TVA vendeur
        $this->assertStringContainsString('000000001', $html);          // SIREN client
        $this->assertStringContainsString('FR15000000001', $html);      // TVA client
        $this->assertStringContainsString('Exonération de TVA, article 262 ter I du CGI', $html);
        $this->assertStringContainsString('FR7630001007941234567890185', $html);
        $this->assertStringContainsString('BDFEFRPP', $html);
        foreach (array_filter(config('invoicing.legal_notices')) as $notice) {
            $this->assertStringContainsString(e($notice), $html);
        }
    }

    public function test_a_proforma_prints_neither_late_payment_notices_nor_bank_details(): void
    {
        $this->identifyParties();
        $proforma = $this->invoiceWithExemptLine(['statu' => 1, 'invoice_type' => 3]);

        $html = app(DocumentPdfService::class)->html($proforma);

        $this->assertStringNotContainsString(e(config('invoicing.legal_notices.PMT')), $html);
        $this->assertStringNotContainsString('FR7630001007941234567890185', $html);
        $this->assertStringContainsString('Exonération de TVA, article 262 ter I du CGI', $html);
    }

    public function test_a_credit_note_names_the_corrected_invoice_and_its_reason(): void
    {
        $invoice = Invoices::factory()->create(['code' => 'FA-0042', 'statu' => 2]);
        $invoice->forceFill(['created_at' => '2026-01-15 09:00:00'])->save();
        $creditNote = CreditNotes::factory()->create(['invoices_id' => $invoice->id, 'reason' => 'Pièces non conformes']);

        $html = app(DocumentPdfService::class)->html($creditNote->fresh());

        $this->assertStringContainsString(__('invoice_print.corrected_invoice', ['code' => 'FA-0042', 'date' => '2026-01-15']), $html);
        $this->assertStringContainsString('Pièces non conformes', $html);
        $this->assertStringNotContainsString(e(config('invoicing.legal_notices.PMT')), $html);
    }

    public function test_nothing_is_printed_that_is_not_filled_in(): void
    {
        Factory::first()->forceFill(['siren' => null, 'vat_num' => null, 'iban' => null, 'bic' => null])->save();
        $this->app->forgetInstance('Factory');
        $invoice = Invoices::factory()->create(['statu' => 2, 'due_date' => null]);
        $invoice->companie->forceFill(['siren' => null, 'intra_community_vat' => null])->save();

        $html = app(DocumentPdfService::class)->html($invoice->fresh());

        $this->assertStringNotContainsString(__('invoice_print.due_date'), $html);
        $this->assertStringNotContainsString(__('invoice_print.siren'), $html);
        $this->assertStringNotContainsString(__('invoice_print.bank'), $html);
    }

    /* ------------------------------------------------------------- Utilitaires */

    private function identifyParties(): void
    {
        (Factory::first() ?? new Factory())->forceFill([
            'siren' => '000000002', 'vat_num' => 'FR18000000002',
            'iban'  => 'FR7630001007941234567890185', 'bic' => 'BDFEFRPP',
        ])->save();
        $this->app->forgetInstance('Factory');
    }

    private function invoiceWithExemptLine(array $attributes): Invoices
    {
        $client = Companies::factory()->create(['siren' => '000000001', 'intra_community_vat' => 'FR15000000001']);
        $vat    = AccountingVat::factory()->create([
            'rate' => 0, 'en16931_category' => 'K',
            'legal_mention' => 'Exonération de TVA, article 262 ter I du CGI',
        ]);
        $invoice = Invoices::factory()->create($attributes + ['companies_id' => $client->id]);

        InvoiceLines::create([
            'invoices_id' => $invoice->id, 'order_line_id' => OrderLines::factory()->create()->id,
            'ordre' => 10, 'qty' => 1, 'unit_price' => 100, 'discount' => 0, 'vat_rate' => 0,
            'accounting_vats_id' => $vat->id, 'invoice_status' => 1,
        ]);

        return $invoice->fresh();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Admin\Factory;
use App\Models\User;
use App\Models\Workflow\CreditNotes;
use App\Models\Workflow\Invoices;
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
}

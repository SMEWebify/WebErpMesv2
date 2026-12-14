<?php

namespace Tests\Feature;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\User;
use App\Models\Workflow\DeliveryLines;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Client, adresse et contact figés sur une facture émise et sur un BL facturé (#1241).
 */
class DocumentPartyLockTest extends TestCase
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

    /** Une autre société, avec son adresse et son contact. */
    private function otherParty(): array
    {
        $company = Companies::factory()->create(['statu_customer' => 2]);

        return [
            'companies_id'           => $company->id,
            'companies_addresses_id' => CompaniesAddresses::factory()->create(['companies_id' => $company->id])->id,
            'companies_contacts_id'  => CompaniesContacts::factory()->create(['companies_id' => $company->id])->id,
        ];
    }

    private function currentParty($document): array
    {
        return [
            'companies_id'           => $document->companies_id,
            'companies_addresses_id' => $document->companies_addresses_id,
            'companies_contacts_id'  => $document->companies_contacts_id,
        ];
    }

    private function invoicedDelivery(int $invoiceStatus = 4): Deliverys
    {
        $order    = Orders::factory()->create(['statu' => 1]);
        $line     = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 2, 'delivered_qty' => 2]);
        $delivery = Deliverys::factory()->create(['order_id' => $order->id]);
        $deliveryLine = DeliveryLines::create([
            'deliverys_id' => $delivery->id, 'order_line_id' => $line->id, 'ordre' => 10, 'qty' => 2,
        ]);
        $deliveryLine->invoice_status = $invoiceStatus; // hors $fillable
        $deliveryLine->save();

        return $delivery;
    }

    public function test_a_draft_invoice_can_change_its_customer(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 1]);
        $other   = $this->otherParty();

        $this->post(route('invoices.update', ['id' => $invoice->id]), ['id' => $invoice->id, 'label' => 'Brouillon'] + $other)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'label' => 'Brouillon'] + $other);
    }

    public function test_an_issued_invoice_refuses_another_customer(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 2, 'label' => 'Avant']);
        $before  = $this->currentParty($invoice);

        $this->post(route('invoices.update', ['id' => $invoice->id]), ['id' => $invoice->id, 'label' => 'Après'] + $this->otherParty())
            ->assertRedirect()
            ->assertSessionHasErrors('companies_id');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'label' => 'Avant'] + $before);
    }

    public function test_an_issued_invoice_refuses_another_contact_of_the_same_customer(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 3]);
        $contact = CompaniesContacts::factory()->create(['companies_id' => $invoice->companies_id]);

        $this->post(route('invoices.update', ['id' => $invoice->id]), [
            'id' => $invoice->id, 'label' => 'X', 'companies_contacts_id' => $contact->id,
        ] + array_diff_key($this->currentParty($invoice), ['companies_contacts_id' => 0]))
            ->assertSessionHasErrors('companies_id');

        $this->assertNotSame($contact->id, $invoice->fresh()->companies_contacts_id);
    }

    public function test_an_issued_invoice_keeps_its_other_fields_editable(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 2, 'customer_reference' => 'REF-1', 'due_date' => '2027-01-31']);

        // Le formulaire d'une facture émise n'envoie plus référence ni échéance ;
        // les renvoyer inchangées (autre client, API) est admis.
        $this->post(route('invoices.update', ['id' => $invoice->id]), [
            'id' => $invoice->id, 'label' => 'Nouveau libellé', 'comment' => 'Note',
            'customer_reference' => 'REF-1', 'due_date' => '2027-01-31',
        ] + $this->currentParty($invoice))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id, 'label' => 'Nouveau libellé', 'customer_reference' => 'REF-1', 'comment' => 'Note',
        ] + $this->currentParty($invoice));
        $this->assertSame('2027-01-31', \Carbon\Carbon::parse($invoice->fresh()->due_date)->toDateString());
    }

    public function test_an_issued_invoice_keeps_its_reference_and_due_date_when_the_form_omits_them(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 2, 'customer_reference' => 'REF-1', 'due_date' => '2027-01-31']);

        $this->post(route('invoices.update', ['id' => $invoice->id]), ['id' => $invoice->id, 'label' => 'X'] + $this->currentParty($invoice))
            ->assertSessionHasNoErrors();

        $this->assertSame('REF-1', $invoice->fresh()->customer_reference);
        $this->assertSame('2027-01-31', \Carbon\Carbon::parse($invoice->fresh()->due_date)->toDateString());
    }

    public function test_an_issued_invoice_refuses_another_reference_or_due_date(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 2, 'label' => 'Avant', 'customer_reference' => 'REF-1', 'due_date' => '2027-01-31']);

        foreach ([['customer_reference' => 'REF-2'], ['due_date' => '2027-02-15']] as $change) {
            $this->post(route('invoices.update', ['id' => $invoice->id]), ['id' => $invoice->id, 'label' => 'Après'] + $change + $this->currentParty($invoice))
                ->assertRedirect()
                ->assertSessionHasErrors('customer_reference');
        }

        $fresh = $invoice->fresh();
        $this->assertSame('Avant', $fresh->label);
        $this->assertSame('REF-1', $fresh->customer_reference);
        $this->assertSame('2027-01-31', \Carbon\Carbon::parse($fresh->due_date)->toDateString());
    }

    public function test_a_draft_invoice_can_change_its_reference_and_due_date(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 1, 'customer_reference' => 'REF-1']);

        $this->post(route('invoices.update', ['id' => $invoice->id]), [
            'id' => $invoice->id, 'label' => 'Brouillon', 'customer_reference' => 'REF-2', 'due_date' => '2027-03-31',
        ] + $this->currentParty($invoice))
            ->assertSessionHasNoErrors();

        $this->assertSame('REF-2', $invoice->fresh()->customer_reference);
        $this->assertSame('2027-03-31', \Carbon\Carbon::parse($invoice->fresh()->due_date)->toDateString());
    }

    public function test_a_delivery_not_invoiced_can_change_its_customer(): void
    {
        $delivery = $this->invoicedDelivery(1);
        $other    = $this->otherParty();

        $this->post(route('deliverys.update', ['id' => $delivery->id]), ['id' => $delivery->id, 'label' => 'BL'] + $other)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deliverys', ['id' => $delivery->id] + $other);
    }

    public function test_an_invoiced_delivery_refuses_another_customer(): void
    {
        $delivery = $this->invoicedDelivery();
        $before   = $this->currentParty($delivery);

        $this->post(route('deliverys.update', ['id' => $delivery->id]), ['id' => $delivery->id, 'label' => 'BL'] + $this->otherParty())
            ->assertRedirect()
            ->assertSessionHasErrors('companies_id');

        $this->assertDatabaseHas('deliverys', ['id' => $delivery->id] + $before);
    }

    public function test_an_invoiced_delivery_keeps_its_other_fields_editable(): void
    {
        $delivery = $this->invoicedDelivery();

        $this->post(route('deliverys.update', ['id' => $delivery->id]), [
            'id' => $delivery->id, 'label' => 'BL modifié', 'tracking_number' => 'TRK-1',
        ] + $this->currentParty($delivery))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deliverys', [
            'id' => $delivery->id, 'label' => 'BL modifié', 'tracking_number' => 'TRK-1',
        ] + $this->currentParty($delivery));
    }

    public function test_locked_documents_show_the_customer_read_only(): void
    {
        $invoice = Invoices::factory()->create(['statu' => 2]);
        $this->get(route('invoices.show', ['id' => $invoice->id]))
            ->assertOk()
            ->assertDontSee('id="invoice_company_id"', false)
            ->assertDontSee('name="due_date"', false)
            ->assertDontSee('name="customer_reference"', false)
            ->assertSee(__('party_lock.invoice'))
            ->assertSee(__('party_lock.invoice_terms'));

        $draft = Invoices::factory()->create(['statu' => 1]);
        $this->get(route('invoices.show', ['id' => $draft->id]))
            ->assertOk()
            ->assertSee('id="invoice_company_id"', false);

        $delivery = $this->invoicedDelivery();
        $this->get(route('deliverys.show', ['id' => $delivery->id]))
            ->assertOk()
            ->assertDontSee('id="delivery_company_id"', false)
            ->assertSee(__('party_lock.delivery'));
    }
}

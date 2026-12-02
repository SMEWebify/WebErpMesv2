<?php

namespace Tests\Feature\Api;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\User;
use App\Models\Workflow\Quotes;
use App\Services\Quotes\QuoteDuplicator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Écriture sûre des devis par l'API : un renvoi ne crée pas de doublon (référence
 * du logiciel appelant, Idempotency-Key), un devis gagné / perdu / clos ne se
 * modifie plus, une liste de lignes vide ne vide pas le devis sans le demander.
 */
class QuoteApiSafetyTest extends TestCase
{
    use RefreshDatabase;

    private Companies $company;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->company = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $this->company->id]);
        CompaniesAddresses::factory()->create(['companies_id' => $this->company->id]);
    }

    private function payload(array $override = []): array
    {
        $vat = \App\Models\Accounting\AccountingVat::value('id');
        $unit = \App\Models\Methods\MethodsUnits::value('id');
        if (isset($override['lines'])) {
            $override['lines'] = array_map(fn ($l) => $l + ['accounting_vats_id' => $vat, 'methods_units_id' => $unit], $override['lines']);
        }

        return array_replace([
            'label'        => 'Châssis tôle A',
            'companies_id' => $this->company->id,
            'accounting_payment_conditions_id' => \App\Models\Accounting\AccountingPaymentConditions::value('id'),
            'accounting_payment_methods_id'    => \App\Models\Accounting\AccountingPaymentMethod::value('id'),
            'accounting_deliveries_id'         => \App\Models\Accounting\AccountingDelivery::value('id'),
            'lines'        => [
                ['ordre' => 1, 'label' => 'Flanc', 'qty' => 4, 'selling_price' => 85, 'accounting_vats_id' => $vat, 'methods_units_id' => $unit],
                ['ordre' => 2, 'label' => 'Patte', 'qty' => 10, 'selling_price' => 3, 'accounting_vats_id' => $vat, 'methods_units_id' => $unit],
            ],
        ], $override);
    }

    private function quoteCount(): int
    {
        return Quotes::withTemplates()->count();
    }

    // ------------------------------------------------------------------
    // Pas de doublon
    // ------------------------------------------------------------------

    public function test_the_same_external_reference_updates_the_same_quote(): void
    {
        $first = $this->postJson(route('api.quote.store'), $this->payload(['system' => 'alma', 'external_id' => 'D-881']))
            ->assertCreated()
            ->assertJsonPath('data.external_system', 'alma')
            ->assertJsonPath('data.external_id', 'D-881');

        $second = $this->postJson(route('api.quote.store'), $this->payload([
            'system' => 'alma', 'external_id' => 'D-881', 'label' => 'Châssis tôle A — indice 2',
            'lines' => [['ordre' => 1, 'label' => 'Flanc', 'qty' => 6, 'selling_price' => 80]],
        ]))->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, $this->quoteCount());
        $quote = Quotes::findOrFail($first->json('data.id'));
        $this->assertSame('Châssis tôle A — indice 2', $quote->label);
        $this->assertSame(1, $quote->QuoteLines()->count());
    }

    public function test_an_external_id_needs_its_system(): void
    {
        $this->postJson(route('api.quote.store'), $this->payload(['external_id' => 'D-1']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['system']);
    }

    public function test_a_quote_reference_cannot_be_changed_nor_point_to_two_quotes(): void
    {
        $a = $this->postJson(route('api.quote.store'), $this->payload(['system' => 'alma', 'external_id' => 'A']))->json('data.id');
        $b = $this->postJson(route('api.quote.store'), $this->payload(['system' => 'alma', 'external_id' => 'B']))->json('data.id');

        $this->putJson(route('api.quote.update', $a), $this->payload(['system' => 'alma', 'external_id' => 'C']))->assertStatus(409);
        $this->putJson(route('api.quote.update', $b), $this->payload(['system' => 'alma', 'external_id' => 'A']))->assertStatus(409);
    }

    public function test_a_duplicated_quote_does_not_keep_the_external_reference(): void
    {
        $id = $this->postJson(route('api.quote.store'), $this->payload(['system' => 'alma', 'external_id' => 'D-9']))->json('data.id');

        $copy = app(QuoteDuplicator::class)->duplicate(Quotes::findOrFail($id));

        $this->assertNull($copy->external_id);
        $this->assertNull($copy->external_system);
    }

    public function test_a_replayed_idempotency_key_returns_the_first_response_without_a_second_quote(): void
    {
        $headers = ['Idempotency-Key' => 'envoi-42'];

        $first = $this->postJson(route('api.quote.store'), $this->payload(), $headers)->assertCreated();
        $second = $this->postJson(route('api.quote.store'), $this->payload(), $headers)->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $second->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, $this->quoteCount());

        $this->postJson(route('api.quote.store'), $this->payload(['label' => 'Autre']), $headers)->assertStatus(422);
        $this->assertSame(1, $this->quoteCount());
    }

    public function test_without_idempotency_key_two_posts_still_create_two_quotes(): void
    {
        $this->postJson(route('api.quote.store'), $this->payload())->assertCreated();
        $this->postJson(route('api.quote.store'), $this->payload())->assertCreated();

        $this->assertSame(2, $this->quoteCount());
    }

    // ------------------------------------------------------------------
    // Devis figés et lignes
    // ------------------------------------------------------------------

    public function test_an_open_or_sent_quote_is_still_replaced_by_a_new_send(): void
    {
        $id = $this->postJson(route('api.quote.store'), $this->payload())->json('data.id');
        Quotes::whereKey($id)->update(['statu' => 2]);

        $this->putJson(route('api.quote.update', $id), $this->payload(['label' => 'Renvoi']))->assertOk();
        $this->assertSame('Renvoi', Quotes::findOrFail($id)->label);
    }

    public function test_a_won_lost_closed_or_obsolete_quote_is_refused(): void
    {
        $id = $this->postJson(route('api.quote.store'), $this->payload())->json('data.id');

        foreach ([3, 4, 5, 6] as $status) {
            Quotes::whereKey($id)->update(['statu' => $status, 'label' => 'Figé']);

            $this->putJson(route('api.quote.update', $id), $this->payload(['label' => 'Modifié']))
                ->assertStatus(409)
                ->assertJsonPath('statu', $status);
            $this->assertSame('Figé', Quotes::findOrFail($id)->label);
        }
    }

    public function test_a_won_quote_reached_by_its_external_reference_is_refused_too(): void
    {
        $id = $this->postJson(route('api.quote.store'), $this->payload(['system' => 'alma', 'external_id' => 'W']))->json('data.id');
        Quotes::whereKey($id)->update(['statu' => 3]);

        $this->postJson(route('api.quote.store'), $this->payload(['system' => 'alma', 'external_id' => 'W']))->assertStatus(409);
        $this->assertSame(1, $this->quoteCount());
    }

    public function test_the_api_cannot_mark_a_quote_won(): void
    {
        $this->postJson(route('api.quote.store'), $this->payload(['statu' => 3]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['statu']);
    }

    public function test_an_empty_line_list_needs_replace_lines(): void
    {
        $id = $this->postJson(route('api.quote.store'), $this->payload())->json('data.id');

        $this->putJson(route('api.quote.update', $id), $this->payload(['lines' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lines']);
        $this->assertSame(2, Quotes::findOrFail($id)->QuoteLines()->count());

        $this->putJson(route('api.quote.update', $id), $this->payload(['lines' => [], 'replace_lines' => true]))->assertOk();
        $this->assertSame(0, Quotes::findOrFail($id)->QuoteLines()->count());
    }

    public function test_omitting_lines_keeps_them(): void
    {
        $id = $this->postJson(route('api.quote.store'), $this->payload())->json('data.id');

        $payload = $this->payload(['label' => 'En-tête seul']);
        unset($payload['lines']);
        $this->putJson(route('api.quote.update', $id), $payload)->assertOk();

        $this->assertSame(2, Quotes::findOrFail($id)->QuoteLines()->count());
    }
}

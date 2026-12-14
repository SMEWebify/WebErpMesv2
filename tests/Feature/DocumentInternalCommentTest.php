<?php

namespace Tests\Feature;

use App\Models\Accounting\AccountingDelivery;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\User;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Services\Documents\DocumentPdfService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Commentaire interne des documents : saisi sur la fiche ou par l'API, lu par
 * l'API, repris du devis par la commande, jamais imprimé.
 */
class DocumentInternalCommentTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private array $settings = [];

    private function apiPayload(Companies $company, array $override = []): array
    {
        $this->settings = $this->settings ?: [
            'accounting_payment_conditions_id' => AccountingPaymentConditions::factory()->create()->id,
            'accounting_payment_methods_id'    => AccountingPaymentMethod::factory()->create()->id,
            'accounting_deliveries_id'         => AccountingDelivery::factory()->create()->id,
        ];

        return array_replace([
            'label'        => 'Châssis tôle',
            'companies_id' => $company->id,
        ] + $this->settings, $override);
    }

    public function test_the_api_writes_and_reads_the_internal_comment_and_keeps_it_when_absent(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $company = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $company->id]);
        CompaniesAddresses::factory()->create(['companies_id' => $company->id]);

        $id = $this->postJson(route('api.quote.store'), $this->apiPayload($company, [
            'comment' => 'Délai 3 semaines', 'internal_comment' => 'Client payeur lent',
        ]))->assertCreated()
            ->assertJsonPath('data.comment', 'Délai 3 semaines')
            ->assertJsonPath('data.internal_comment', 'Client payeur lent')
            ->json('data.id');

        // Nest4Quote renvoie le devis entier sans la clé : la note reste.
        $this->putJson(route('api.quote.update', ['quote' => $id]), $this->apiPayload($company, ['label' => 'Châssis tôle B']))
            ->assertOk()
            ->assertJsonPath('data.internal_comment', 'Client payeur lent');

        // Vidé seulement s'il est envoyé vide.
        $this->putJson(route('api.quote.update', ['quote' => $id]), $this->apiPayload($company, ['internal_comment' => null]))
            ->assertOk()
            ->assertJsonPath('data.internal_comment', null);
    }

    public function test_the_quote_form_saves_the_internal_comment(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());
        $quote = Quotes::factory()->create();

        $this->post(route('quotes.update', ['id' => $quote->id]), [
            'label'                            => $quote->label,
            'companies_id'                     => $quote->companies_id,
            'companies_contacts_id'            => $quote->companies_contacts_id,
            'companies_addresses_id'           => $quote->companies_addresses_id,
            'accounting_payment_conditions_id' => AccountingPaymentConditions::factory()->create()->id,
            'accounting_payment_methods_id'    => AccountingPaymentMethod::factory()->create()->id,
            'accounting_deliveries_id'         => AccountingDelivery::factory()->create()->id,
            'comment'                          => 'Imprimé',
            'internal_comment'                 => 'Marge serrée',
        ])->assertRedirect();

        $this->assertSame('Marge serrée', $quote->fresh()->internal_comment);
    }

    public function test_the_order_created_from_a_quote_takes_its_internal_comment(): void
    {
        $this->actingAs(User::factory()->create());
        $quote = Quotes::factory()->create(['internal_comment' => 'Voir le plan indice C']);

        $order = app(OrderService::class)->createOrder(
            'OR-TEST', $quote->label, null, $quote->companies_id, $quote->companies_contacts_id,
            $quote->companies_addresses_id, null, 1, auth()->id(), $quote->accounting_payment_conditions_id,
            $quote->accounting_payment_methods_id, $quote->accounting_deliveries_id, $quote->comment,
            1, $quote->id, null,
            internalComment: $quote->internal_comment,
        );

        $this->assertSame('Voir le plan indice C', $order->fresh()->internal_comment);
    }

    public function test_the_internal_comment_is_never_printed(): void
    {
        $this->actingAs(User::factory()->create());
        app()->forgetInstance('Factory');
        app()->instance('Factory', Factory::create(['name' => 'Métallerie Dupont', 'curency' => 'EUR']));

        $quote = Quotes::factory()->create([
            'code' => 'QT-0001', 'statu' => 1,
            'comment' => 'Texte pour le client', 'internal_comment' => 'NOTE-INTERNE-SECRETE',
        ]);
        $order = Orders::factory()->create([
            'code' => 'OR-0001', 'statu' => 1, 'type' => 1,
            'comment' => 'Texte pour le client', 'internal_comment' => 'NOTE-INTERNE-SECRETE',
        ]);

        foreach ([$quote, $order] as $document) {
            foreach ([null, 'long', 'technical'] as $layout) {
                $html = app(DocumentPdfService::class)->html($document->fresh(), $layout);
                $this->assertStringContainsString('Texte pour le client', $html);
                $this->assertStringNotContainsString('NOTE-INTERNE-SECRETE', $html);
            }
        }
    }
}

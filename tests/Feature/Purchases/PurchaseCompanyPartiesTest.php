<?php

namespace Tests\Feature\Purchases;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Adresse et contact créés depuis la fenêtre « Nouvelle commande d'achat » : la société
 * doit exister (pas de clé étrangère en base : sinon adresse orpheline), le contact a un
 * nom et un ordre vide vaut 0 (colonnes non nulles : sinon erreur 500).
 */
class PurchaseCompanyPartiesTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    private Companies $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());
        $this->supplier = Companies::factory()->create(['statu_supplier' => 2]);
    }

    public function test_an_address_is_created_for_an_existing_company_even_without_order(): void
    {
        $this->postJson(route('purchases.json.address.store'), [
            'companies_id' => $this->supplier->id, 'label' => 'Dépôt', 'ordre' => null,
        ])->assertCreated();

        $this->assertSame(0, (int) CompaniesAddresses::where('label', 'Dépôt')->value('ordre'));
    }

    public function test_an_unknown_company_is_refused(): void
    {
        $this->postJson(route('purchases.json.address.store'), [
            'companies_id' => 999999, 'label' => 'Dépôt',
        ])->assertUnprocessable()->assertJsonValidationErrors('companies_id');

        $this->postJson(route('purchases.json.contact.store'), [
            'companies_id' => 999999, 'name' => 'Martin',
        ])->assertUnprocessable()->assertJsonValidationErrors('companies_id');

        $this->assertSame(0, CompaniesAddresses::where('companies_id', 999999)->count());
        $this->assertSame(0, CompaniesContacts::where('companies_id', 999999)->count());
    }

    public function test_a_contact_needs_a_name(): void
    {
        $this->postJson(route('purchases.json.contact.store'), [
            'companies_id' => $this->supplier->id, 'first_name' => 'Paul',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->postJson(route('purchases.json.contact.store'), [
            'companies_id' => $this->supplier->id, 'name' => 'Martin',
        ])->assertCreated()->assertJsonPath('name', 'Martin');
    }
}

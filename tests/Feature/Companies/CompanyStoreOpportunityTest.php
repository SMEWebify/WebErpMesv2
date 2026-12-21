<?php

namespace Tests\Feature\Companies;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\User;
use App\Models\Workflow\Opportunities;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Bouton « Nouvelle opportunité » de la fiche société : opportunité créée avec
 * le contact et l'adresse par défaut du client, réservée à `opportunities-menu`.
 */
class CompanyStoreOpportunityTest extends TestCase
{
    private User $user;
    private Companies $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);

        Permission::firstOrCreate(['name' => 'opportunities-menu', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'companies-menu', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
        $this->user->givePermissionTo('companies-menu');
        $this->actingAs($this->user);
        $this->company = Companies::factory()->create(['statu_customer' => 2, 'label' => 'Acme Tôlerie']);
    }

    public function test_creates_an_opportunity_with_the_default_contact_and_address(): void
    {
        $this->user->givePermissionTo('opportunities-menu');
        CompaniesContacts::factory()->create(['companies_id' => $this->company->id, 'default' => 0]);
        $contact = CompaniesContacts::factory()->create(['companies_id' => $this->company->id, 'default' => 1]);
        $address = CompaniesAddresses::factory()->create(['companies_id' => $this->company->id, 'default' => 1]);

        $response = $this->post(route('companies.store.opportunity', ['id' => $this->company->id]));

        $opportunity = Opportunities::where('companies_id', $this->company->id)->sole();
        $response->assertRedirect(route('opportunities.show', ['id' => $opportunity->id]));
        $this->assertSame($contact->id, (int) $opportunity->companies_contacts_id);
        $this->assertSame($address->id, (int) $opportunity->companies_addresses_id);
        $this->assertSame($this->user->id, (int) $opportunity->user_id);
        $this->assertStringContainsString('Acme Tôlerie', $opportunity->label);
    }

    public function test_falls_back_to_the_first_contact_and_address_without_defaults(): void
    {
        $this->user->givePermissionTo('opportunities-menu');
        $contact = CompaniesContacts::factory()->create(['companies_id' => $this->company->id, 'default' => 0]);
        $address = CompaniesAddresses::factory()->create(['companies_id' => $this->company->id, 'default' => 0]);

        $this->post(route('companies.store.opportunity', ['id' => $this->company->id]))->assertRedirect();

        $opportunity = Opportunities::where('companies_id', $this->company->id)->sole();
        $this->assertSame($contact->id, (int) $opportunity->companies_contacts_id);
        $this->assertSame($address->id, (int) $opportunity->companies_addresses_id);
    }

    public function test_refused_without_any_contact(): void
    {
        $this->user->givePermissionTo('opportunities-menu');
        CompaniesAddresses::factory()->create(['companies_id' => $this->company->id, 'default' => 1]);

        $this->post(route('companies.store.opportunity', ['id' => $this->company->id]))
            ->assertRedirect(route('companies.show', ['id' => $this->company->id]))
            ->assertSessionHas('error');

        $this->assertSame(0, Opportunities::count());
    }

    public function test_requires_the_opportunities_permission(): void
    {
        CompaniesContacts::factory()->create(['companies_id' => $this->company->id, 'default' => 1]);
        CompaniesAddresses::factory()->create(['companies_id' => $this->company->id, 'default' => 1]);

        $this->post(route('companies.store.opportunity', ['id' => $this->company->id]))->assertForbidden();

        $this->assertSame(0, Opportunities::count());
    }
}

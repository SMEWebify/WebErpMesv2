<?php

namespace Tests\Feature\Mail;

use App\Mail\DocumentMail;
use App\Models\Admin\EmailTemplate;
use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\User;
use App\Models\Workflow\Leads;
use App\Models\Workflow\Opportunities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * E-mail depuis une piste ou une opportunité : même écran que les documents,
 * sans PDF à joindre, réservé aux porteurs du menu du module.
 */
class CrmEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Companies $company;
    private CompaniesContacts $contact;
    private CompaniesAddresses $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        foreach (['leads-menu', 'opportunities-menu'] as $permission) {
            Permission::findOrCreate($permission);
        }
        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        app()->forgetInstance('Factory');
        app()->instance('Factory', Factory::create(['name' => 'Métallerie', 'curency' => 'EUR', 'pdf_header_font_color' => '#ddd']));

        $this->company = Companies::factory()->create(['label' => 'Tricatel']);
        $this->contact = CompaniesContacts::factory()->create(['companies_id' => $this->company->id, 'mail' => 'achat@tricatel.test']);
        $this->address = CompaniesAddresses::factory()->create(['companies_id' => $this->company->id]);
    }

    private function lead(array $attributes = []): Leads
    {
        return Leads::create($attributes + [
            'companies_id' => $this->company->id, 'companies_contacts_id' => $this->contact->id,
            'companies_addresses_id' => $this->address->id, 'source' => 'E-mail', 'subject' => 'Matrices LVD',
        ]);
    }

    private function opportunity(): Opportunities
    {
        return Opportunities::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'label' => 'Bâti soudé',
            'companies_id' => $this->company->id, 'companies_contacts_id' => $this->contact->id,
            'companies_addresses_id' => $this->address->id, 'user_id' => $this->user->id, 'budget' => 0, 'probality' => 0,
        ]);
    }

    public function test_lead_mail_screen_is_prefilled_without_pdf(): void
    {
        $this->user->givePermissionTo('leads-menu');
        $lead = $this->lead();

        $this->get(route('email.create', ['type' => 'lead', 'id' => $lead->id]))
            ->assertOk()
            ->assertSee('achat@tricatel.test')
            ->assertSee('Matrices LVD')
            ->assertDontSee('name="attach_pdf"', false);
    }

    public function test_template_variables_apply_to_an_opportunity(): void
    {
        $this->user->givePermissionTo('opportunities-menu');
        EmailTemplate::create(['document_type' => 'opportunity', 'subject' => 'Votre projet {libelle}', 'content' => '<p>Bonjour {client}</p>']);

        $this->get(route('email.create', ['type' => 'opportunity', 'id' => $this->opportunity()->id]))
            ->assertOk()
            ->assertSee('Votre projet Bâti soudé')
            ->assertSee('Bonjour Tricatel', false);
    }

    public function test_lead_mail_is_sent_without_pdf_and_logged(): void
    {
        $this->user->givePermissionTo('leads-menu');
        Mail::fake();
        $lead = $this->lead();

        $this->post(route('email.send', ['type' => 'lead', 'id' => $lead->id]), [
            'to' => 'achat@tricatel.test', 'subject' => 'RE : Matrices LVD', 'message' => '<p>Bonjour</p>', 'attach_pdf' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        Mail::assertSent(DocumentMail::class, fn (DocumentMail $mail) => $mail->pdfBytes === null);
        $this->assertSame('sent', $lead->emailLogs()->first()->status);
    }

    public function test_module_permission_is_required(): void
    {
        $lead = $this->lead();

        $this->get(route('email.create', ['type' => 'lead', 'id' => $lead->id]))->assertForbidden();
        $this->get(route('email.preview-pdf', ['type' => 'lead', 'id' => $lead->id]))->assertNotFound();
    }

    public function test_lead_without_contact_mail_falls_back_to_the_sender(): void
    {
        $this->user->givePermissionTo('leads-menu');
        $this->contact->update(['mail' => null]);
        $lead = $this->lead(['sender_email' => 'jean@tricatel.test']);

        $this->get(route('email.create', ['type' => 'lead', 'id' => $lead->id]))->assertOk()->assertSee('jean@tricatel.test');
    }
}

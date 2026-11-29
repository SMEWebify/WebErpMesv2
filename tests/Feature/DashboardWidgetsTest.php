<?php

namespace Tests\Feature;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesContacts;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Times\TimesAbsence;
use App\Models\User;
use App\Models\Workflow\InvoiceLines;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Leads;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Widgets du tableau de bord : relances, coût de non-qualité, sous-traitance et
 * widgets personnels (mes tâches, mes devis, mes pistes, absences à valider).
 */
class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        foreach (['invoices-menu', 'quality-menu', 'purchases-menu', 'quotes-menu', 'leads-menu', 'human-resources-menu'] as $name) {
            Permission::findOrCreate($name);
        }
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function overdueInvoice(Companies $company, int $daysLate): Invoices
    {
        $contact = CompaniesContacts::factory()->create(['companies_id' => $company->id]);
        $invoice = Invoices::factory()->create([
            'companies_id'          => $company->id,
            'companies_contacts_id' => $contact->id,
            'statu'                 => 2,
            'due_date'              => now()->subDays($daysLate)->toDateString(),
        ]);
        InvoiceLines::create([
            'invoices_id' => $invoice->id, 'label' => 'Prestation', 'ordre' => 10,
            'qty' => 1, 'unit_price' => 100, 'discount' => 0, 'vat_rate' => 20,
        ]);

        return $invoice;
    }

    public function test_module_widgets_require_their_menu_permission(): void
    {
        foreach (['kpi.invoice.reminders', 'kpi.non.quality.cost', 'kpi.subcontracting', 'kpi.my.quotes', 'kpi.my.leads'] as $route) {
            $this->getJson(route($route))->assertForbidden();
        }
        $this->getJson(route('kpi.my.tasks'))->assertOk();
        $this->getJson(route('kpi.absences.to.validate'))->assertOk()->assertJsonPath('total', 0);
    }

    public function test_invoice_reminders_are_grouped_by_customer(): void
    {
        $this->user->givePermissionTo('invoices-menu');
        $late = Companies::factory()->create(['statu_customer' => 2, 'label' => 'Client A']);
        $other = Companies::factory()->create(['statu_customer' => 2, 'label' => 'Client B']);
        $this->overdueInvoice($late, 40);
        $this->overdueInvoice($late, 20);
        $this->overdueInvoice($other, 5);
        // Pas encore échue : jamais proposée
        Invoices::factory()->create(['companies_id' => $other->id, 'statu' => 2, 'due_date' => now()->addDays(5)->toDateString()]);

        $response = $this->getJson(route('kpi.invoice.reminders'))->assertOk();

        $response->assertJsonPath('invoices', 3)
            ->assertJsonPath('companies_count', 2)
            ->assertJsonPath('companies.0.company_label', 'Client A')
            ->assertJsonPath('companies.0.invoices', 2)
            ->assertJsonPath('companies.0.days_late', 40);
        $this->assertEquals(240, $response->json('companies.0.balance'));
        $this->assertEquals(360, $response->json('to_remind_total'));
    }

    public function test_non_quality_cost_and_subcontracting_answer_when_empty(): void
    {
        $this->user->givePermissionTo(['quality-menu', 'purchases-menu']);

        $this->getJson(route('kpi.non.quality.cost'))->assertOk()
            ->assertJsonCount(12, 'months')
            ->assertJsonPath('total', 0);
        $this->getJson(route('kpi.subcontracting'))->assertOk()
            ->assertJsonPath('pieces', 0)
            ->assertJsonPath('rows', []);
    }

    public function test_my_tasks_lists_only_my_unfinished_gtd_tasks(): void
    {
        $open = Status::create(['title' => 'Open', 'order' => 1]);
        $done = Status::create(['title' => 'Finished', 'order' => 2]);
        $someone = User::factory()->create();

        $mine = Task::create(['label' => 'Relancer le transporteur', 'user_id' => $this->user->id, 'status_id' => $open->id, 'priority' => 1, 'due_date' => now()->subDay()->toDateString()]);
        Task::create(['label' => 'Seconde main', 'user_id' => $someone->id, 'secondary_user_id' => $this->user->id, 'status_id' => $open->id, 'priority' => 2]);
        Task::create(['label' => 'Terminée', 'user_id' => $this->user->id, 'status_id' => $done->id]);
        Task::create(['label' => 'Pas à moi', 'user_id' => $someone->id, 'status_id' => $open->id]);

        $response = $this->getJson(route('kpi.my.tasks'))->assertOk();

        $response->assertJsonPath('total', 2)
            ->assertJsonPath('tasks.0.id', $mine->id)
            ->assertJsonPath('tasks.0.late', true);
        $this->assertEqualsCanonicalizing(['Relancer le transporteur', 'Seconde main'], array_column($response->json('tasks'), 'label'));
    }

    public function test_my_quotes_and_leads_are_those_i_own(): void
    {
        $this->user->givePermissionTo(['quotes-menu', 'leads-menu']);
        $someone = User::factory()->create();

        $sent = Quotes::factory()->create(['user_id' => $this->user->id, 'statu' => 2, 'validity_date' => now()->subDay()->toDateString()]);
        Quotes::factory()->create(['user_id' => $this->user->id, 'statu' => 1]);
        Quotes::factory()->create(['user_id' => $someone->id, 'statu' => 2]);

        $this->getJson(route('kpi.my.quotes'))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('quotes.0.id', $sent->id)
            ->assertJsonPath('quotes.0.days_left', -1);

        $lead = Leads::factory()->create(['user_id' => $this->user->id, 'statu' => 1, 'subject' => 'Demande de prix']);
        Leads::factory()->create(['user_id' => $this->user->id, 'statu' => 2]);
        Leads::factory()->create(['user_id' => $someone->id, 'statu' => 1]);

        $this->getJson(route('kpi.my.leads'))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('leads.0.id', $lead->id)
            ->assertJsonPath('leads.0.subject', 'Demande de prix');
    }

    public function test_absences_to_validate_are_my_team_for_a_supervisor_and_all_for_hr(): void
    {
        $employee = User::factory()->create(['supervisor_id' => $this->user->id]);
        $stranger = User::factory()->create();
        $absence = fn (User $u, int $statu = 1) => TimesAbsence::create([
            'user_id' => $u->id, 'absence_type' => 1, 'absence_type_day' => 3, 'statu' => $statu,
            'start_date' => '2026-12-07', 'end_date' => '2026-12-11',
        ]);
        $pending = $absence($employee);
        $absence($employee, 2);
        $absence($stranger);
        $absence($this->user);

        $this->getJson(route('kpi.absences.to.validate'))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('absences.0.id', $pending->id);

        $this->user->givePermissionTo('human-resources-menu');

        // Les RH voient toutes les demandes en attente, sauf la leur
        $this->getJson(route('kpi.absences.to.validate'))->assertOk()->assertJsonPath('total', 2);
    }
}

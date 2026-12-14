<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Support\Str;
use App\Models\Workflow\Quotes;
use App\Models\Workflow\LossReason;
use App\Models\Companies\Companies;
use App\Models\Workflow\Opportunities;
use App\Models\Workflow\OpportunitiesEventsLogs;
use App\Models\Workflow\OpportunitiesActivitiesLogs;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Activités et événements commerciaux posés sur une société (opportunité facultative),
 * et relance du client planifiée à la perte d'une opportunité ou d'un devis.
 */
class CommercialFollowUpTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function opportunity(array $attributes = []): Opportunities
    {
        $client = Quotes::factory()->make();

        return Opportunities::create($attributes + [
            'uuid'                   => (string) Str::uuid(),
            'companies_id'           => $client->companies_id,
            'companies_contacts_id'  => $client->companies_contacts_id,
            'companies_addresses_id' => $client->companies_addresses_id,
            'user_id'                => $this->user->id,
            'label'                  => 'Affaire test',
            'budget'                 => 1000,
            'statu'                  => 3,
            'probality'              => 50,
        ]);
    }

    private function activityPayload(array $attributes = []): array
    {
        return $attributes + [
            'label'    => 'Relancer pour le contrat cadre',
            'type'     => 5,
            'priority' => 2,
            'due_date' => now()->addWeek()->toDateString(),
        ];
    }

    public function test_an_activity_can_be_set_on_a_company_without_opportunity(): void
    {
        $company = Companies::factory()->create();

        $this->post(route('opportunities.store.activity', ['id' => $company->id]), $this->activityPayload([
            'companies_id' => $company->id,
            'return_to'    => 'company',
        ]))->assertRedirect(route('companies.show', ['id' => $company->id]) . '#Activities');

        $activity = OpportunitiesActivitiesLogs::sole();
        $this->assertSame($company->id, (int) $activity->companies_id);
        $this->assertNull($activity->opportunities_id);
    }

    public function test_the_opportunities_index_lists_an_activity_without_opportunity(): void
    {
        $company = Companies::factory()->create();
        OpportunitiesActivitiesLogs::create($this->activityPayload(['companies_id' => $company->id]));

        $this->get(route('opportunities'))
            ->assertOk()
            ->assertSee(str_replace('/', '\/', route('companies.show', ['id' => $company->id]) . '#Activities'), false);
    }

    public function test_an_activity_needs_a_company_or_an_opportunity(): void
    {
        $this->post(route('opportunities.store.activity', ['id' => 0]), $this->activityPayload())
            ->assertSessionHasErrors(['companies_id', 'opportunities_id']);

        $this->assertSame(0, OpportunitiesActivitiesLogs::count());
    }

    public function test_the_opportunity_must_belong_to_the_company(): void
    {
        $opportunity = $this->opportunity();
        $other = Companies::factory()->create();

        $this->post(route('opportunities.store.event', ['id' => $other->id]), [
            'companies_id'     => $other->id,
            'opportunities_id' => $opportunity->id,
            'label'            => 'Rendez-vous',
            'type'             => 4,
        ])->assertSessionHasErrors('opportunities_id');

        $this->assertSame(0, OpportunitiesEventsLogs::count());
    }

    public function test_an_activity_entered_on_an_opportunity_is_attached_to_its_company(): void
    {
        $opportunity = $this->opportunity();

        $this->post(route('opportunities.store.activity', ['id' => $opportunity->id]), $this->activityPayload([
            'opportunities_id' => $opportunity->id,
        ]))->assertRedirect(route('opportunities.show', ['id' => $opportunity->id]));

        $this->assertSame((int) $opportunity->companies_id, (int) OpportunitiesActivitiesLogs::sole()->companies_id);
    }

    public function test_the_company_page_lists_its_activities(): void
    {
        $opportunity = $this->opportunity();
        OpportunitiesActivitiesLogs::create($this->activityPayload([
            'companies_id' => $opportunity->companies_id,
            'label'        => 'Relance sans affaire',
        ]));
        OpportunitiesActivitiesLogs::create($this->activityPayload([
            'opportunities_id' => $opportunity->id,
            'label'            => 'Appel sur affaire',
        ]));

        // companies.show ne se rend pas sous SQLite (FLOOR d'un indicateur existant) :
        // l'onglet est rendu avec les données que prépare le contrôleur.
        $html = view('include.commercial-activities', [
            'activities'         => OpportunitiesActivitiesLogs::with(['user:id,name', 'opportunity:id,label'])
                ->where('companies_id', $opportunity->companies_id)->get(),
            'routeId'            => $opportunity->companies_id,
            'owner'              => ['companies_id' => $opportunity->companies_id],
            'opportunityChoices' => Opportunities::where('companies_id', $opportunity->companies_id)->get(['id', 'label']),
            'returnTo'           => 'company',
            'UsersSelect'        => User::select('id', 'name')->get(),
        ])->render();

        $this->assertStringContainsString('Relance sans affaire', $html);
        $this->assertStringContainsString('Appel sur affaire', $html);
        $this->assertStringContainsString(__('commercial_activities.no_opportunity'), $html);
        $this->assertStringContainsString('name="return_to" value="company"', $html);
        $this->assertStringContainsString('name="companies_id" value="' . $opportunity->companies_id . '"', $html);
    }

    public function test_the_calendar_shows_a_company_follow_up_for_the_company_sales_rep(): void
    {
        $company = Companies::factory()->create(['user_id' => $this->user->id]);
        OpportunitiesActivitiesLogs::create($this->activityPayload([
            'companies_id' => $company->id,
            'due_date'     => '2026-10-15',
        ]));

        $items = $this->getJson(route('opportunities.calendar.events', [
            'start' => '2026-10-01', 'end' => '2026-11-01', 'user_id' => $this->user->id,
        ]))->assertOk()->json();

        $this->assertCount(1, $items);
        $this->assertSame(route('companies.show', $company->id) . '#Activities', $items[0]['url']);
        $this->assertSame($company->label, $items[0]['extendedProps']['company']);
        $this->assertSame($this->user->name, $items[0]['extendedProps']['user']);
    }

    public function test_losing_an_opportunity_can_schedule_a_follow_up(): void
    {
        $opportunity = $this->opportunity();
        $date = now()->addMonths(6)->toDateString();

        $this->postJson(route('opportunities.json.statu', $opportunity->id), [
            'statu'          => 5,
            'loss_reason_id' => LossReason::where('code', 'PRICE')->value('id'),
            'loss_comment'   => 'Trop cher cette année',
            'follow_up_date' => $date,
        ])->assertOk();

        $activity = OpportunitiesActivitiesLogs::sole();
        $this->assertSame($opportunity->id, (int) $activity->opportunities_id);
        $this->assertSame((int) $opportunity->companies_id, (int) $activity->companies_id);
        $this->assertSame($this->user->id, (int) $activity->user_id);
        $this->assertSame(5, (int) $activity->type);
        $this->assertSame(1, (int) $activity->statu);
        $this->assertSame($date, substr((string) $activity->due_date, 0, 10));
        $this->assertSame('Trop cher cette année', $activity->comment);
    }

    public function test_a_past_follow_up_date_is_refused_before_anything_is_saved(): void
    {
        $opportunity = $this->opportunity();

        $this->postJson(route('opportunities.json.statu', $opportunity->id), [
            'statu'          => 5,
            'loss_reason_id' => LossReason::where('code', 'PRICE')->value('id'),
            'follow_up_date' => now()->subDay()->toDateString(),
        ])->assertStatus(422)->assertJsonPath('loss_reason.follow_up', true);

        $this->assertSame(3, (int) $opportunity->fresh()->statu);
        $this->assertSame(0, OpportunitiesActivitiesLogs::count());
    }

    public function test_without_follow_up_date_nothing_is_scheduled(): void
    {
        $opportunity = $this->opportunity();

        $this->putJson(route('opportunities.json.kanban-move', $opportunity->id), [
            'statu'          => 5,
            'loss_reason_id' => LossReason::where('code', 'PRICE')->value('id'),
        ])->assertOk();

        $this->assertSame(5, (int) $opportunity->fresh()->statu);
        $this->assertSame(0, OpportunitiesActivitiesLogs::count());
    }

    public function test_losing_a_quote_can_schedule_a_follow_up_on_its_company(): void
    {
        $quote = Quotes::factory()->create(['statu' => 2, 'opportunities_id' => null]);
        $date = now()->addMonth()->toDateString();

        $this->postJson(route('quotes.json.statu', $quote->id), [
            'statu'          => 4,
            'loss_reason_id' => LossReason::where('code', 'DELAY')->value('id'),
            'follow_up_date' => $date,
        ])->assertOk();

        $activity = OpportunitiesActivitiesLogs::sole();
        $this->assertNull($activity->opportunities_id);
        $this->assertSame((int) $quote->companies_id, (int) $activity->companies_id);
        $this->assertStringContainsString($quote->code, $activity->label);
    }

    public function test_a_follow_up_can_be_added_to_an_opportunity_already_lost(): void
    {
        $opportunity = $this->opportunity(['statu' => 5]);

        $this->postJson(route('opportunities.json.loss-reason', $opportunity->id), [
            'loss_reason_id' => LossReason::where('code', 'PRICE')->value('id'),
            'follow_up_date' => now()->addWeeks(2)->toDateString(),
        ])->assertOk();

        $this->assertSame(1, OpportunitiesActivitiesLogs::where('opportunities_id', $opportunity->id)->count());
    }
}

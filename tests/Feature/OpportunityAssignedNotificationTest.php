<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Companies\Companies;
use App\Models\Workflow\Opportunities;
use App\Models\Companies\CompaniesContacts;
use App\Models\Companies\CompaniesAddresses;
use Illuminate\Support\Facades\Notification;
use App\Notifications\OpportunityAssignedNotification;

class OpportunityAssignedNotificationTest extends TestCase
{
    private User $actor;
    private User $assignee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);

        $this->actor = User::factory()->create();
        $this->assignee = User::factory()->create();
        $this->actingAs($this->actor);
    }

    private function opportunity(?int $userId): Opportunities
    {
        $company = Companies::factory()->create();

        return Opportunities::factory()->create([
            'companies_id'           => $company->id,
            'companies_contacts_id'  => CompaniesContacts::factory()->create(['companies_id' => $company->id])->id,
            'companies_addresses_id' => CompaniesAddresses::factory()->create(['companies_id' => $company->id])->id,
            'user_id'                => $userId,
            'leads_id'               => null,
            'label'                  => 'Bardage atelier',
        ]);
    }

    public function test_assignee_is_notified_at_creation(): void
    {
        Notification::fake();

        $opportunity = $this->opportunity($this->assignee->id);

        Notification::assertSentTo($this->assignee, OpportunityAssignedNotification::class,
            fn ($n, $channels) => $channels === ['database']
                && $n->toArray($this->assignee) === ['id' => $opportunity->id, 'code' => 'Bardage atelier', 'user_id' => $this->actor->id]);
    }

    public function test_assigning_oneself_sends_nothing(): void
    {
        Notification::fake();

        $this->opportunity($this->actor->id);

        Notification::assertNothingSent();
    }

    public function test_changing_the_owner_notifies_the_new_one_only(): void
    {
        $opportunity = $this->opportunity($this->actor->id);
        Notification::fake();

        $opportunity->update(['budget' => 500]);
        Notification::assertNothingSent();

        $opportunity->update(['user_id' => $this->assignee->id]);
        Notification::assertSentToTimes($this->assignee, OpportunityAssignedNotification::class, 1);
    }

    public function test_preferences_choose_the_channels(): void
    {
        $this->assignee->forceFill(['opportunity_notification' => 0, 'opportunity_email_notification' => 1])->save();
        Notification::fake();

        $this->opportunity($this->assignee->id);

        Notification::assertSentTo($this->assignee, OpportunityAssignedNotification::class,
            fn ($n, $channels) => $channels === ['mail']);
    }

    public function test_bell_links_to_the_opportunity(): void
    {
        $opportunity = $this->opportunity($this->assignee->id);

        $this->actingAs($this->assignee);
        $html = $this->getJson(route('notifications.get'))->assertOk()->json('dropdown');

        $this->assertStringContainsString(route('opportunities.show', ['id' => $opportunity->id]), $html);
        $this->assertStringContainsString('Bardage atelier', $html);
    }

    public function test_preferences_are_saved_from_the_profile(): void
    {
        $this->post(route('notifications.setting'), ['opportunity_email_notification' => 1])->assertStatus(302);

        $this->actor->refresh();
        $this->assertSame(0, (int) $this->actor->opportunity_notification);
        $this->assertSame(1, (int) $this->actor->opportunity_email_notification);
    }
}

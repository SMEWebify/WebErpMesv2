<?php

namespace Tests\Feature\HumanResources;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Badgeuse d'entrée /pointage (GHSA-gjf3-jqcj-wpwf) : jamais anonyme. Le compte
 * de poste (workshop-kiosk) et les RH pointent pour tous, un autre compte pour lui-même.
 */
class AttendanceKioskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('workshop-kiosk');
        Permission::findOrCreate('human-resources-menu');
    }

    public function test_an_anonymous_visitor_neither_sees_the_staff_nor_punches(): void
    {
        $employee = User::factory()->create(['name' => 'Salarié secret']);

        // Authenticate laisse passer le HTML en test : l'appel JSON montre la vraie réponse.
        $this->getJson(route('attendance.index'))
            ->assertUnauthorized()
            ->assertDontSee('Salarié secret');

        $this->postJson(route('attendance.store'), ['user_id' => $employee->id, 'direction' => 'in'])
            ->assertUnauthorized();

        $this->assertContains('auth', app('router')->getRoutes()->getByName('attendance.store')->gatherMiddleware());

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_the_entrance_kiosk_lists_everyone_and_punches_for_anyone(): void
    {
        $kiosk = User::factory()->create(['name' => 'Poste entrée']);
        $kiosk->givePermissionTo('workshop-kiosk');
        $employee = User::factory()->create(['name' => 'Marie Soudeuse']);

        $this->actingAs($kiosk)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertSee('Marie Soudeuse');

        $this->post(route('attendance.store'), ['user_id' => $employee->id, 'direction' => 'in'])
            ->assertRedirect(route('attendance.index'));

        $this->assertDatabaseHas('attendances', ['user_id' => $employee->id, 'direction' => 'in']);
    }

    public function test_a_regular_account_only_punches_for_itself(): void
    {
        $user = User::factory()->create(['name' => 'Moi Même']);
        $colleague = User::factory()->create(['name' => 'Un Collègue']);

        $this->actingAs($user)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertSee('Moi Même')
            ->assertDontSee('Un Collègue');

        $this->post(route('attendance.store'), ['user_id' => $colleague->id, 'direction' => 'in'])
            ->assertForbidden();
        $this->post(route('attendance.store'), ['user_id' => $user->id, 'direction' => 'out'])
            ->assertRedirect(route('attendance.index'));

        $this->assertDatabaseMissing('attendances', ['user_id' => $colleague->id]);
        $this->assertDatabaseHas('attendances', ['user_id' => $user->id, 'direction' => 'out']);
    }

    public function test_human_resources_punch_for_anyone(): void
    {
        $hr = User::factory()->create();
        $hr->givePermissionTo('human-resources-menu');
        $employee = User::factory()->create();

        $this->actingAs($hr)
            ->post(route('attendance.store'), ['user_id' => $employee->id, 'direction' => 'in'])
            ->assertRedirect(route('attendance.index'));

        $this->assertDatabaseHas('attendances', ['user_id' => $employee->id]);
    }
}

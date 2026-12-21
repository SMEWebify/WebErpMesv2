<?php

namespace Tests\Feature;

use App\Models\Companies\Companies;
use App\Models\User;
use App\Models\UserExpenseReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * GHSA-2cj6-8m44-xw88 (sociétés, contacts, pistes, opportunités, comptabilité) et
 * GHSA-4fxm-cprv-pjr2 (ressources humaines) : la permission *-menu ne masquait que
 * l'entrée de menu, donc tout rôle lisait et modifiait ces écrans par l'URL.
 */
class CrmAccountingHrAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Préfixe d'URL → permission(s) exigée(s) par chaque route. */
    private const MODULES = [
        'companies'       => 'companies-menu',
        'leads'           => 'leads-menu',
        'opportunities'   => 'opportunities-menu',
        'accounting'      => 'accounting-menu|accounting-manage',
        'human-resources' => 'human-resources-menu',
    ];

    /** Routes de ces préfixes volontairement ouvertes à un autre droit, ou à tous. */
    private const SHARED = [
        // Fiche société et fiche commande d'achat.
        'companies.ratings.store'      => 'companies-menu|purchases-menu',
        // Fiche opportunité et onglet « Activités commerciales » de la fiche société.
        'opportunities.store.activity'  => 'opportunities-menu|companies-menu',
        'opportunities.store.event'     => 'opportunities-menu|companies-menu',
        'opportunities.update.activity' => 'opportunities-menu|companies-menu',
        'opportunities.update.event'    => 'opportunities-menu|companies-menu',
        // Notes de frais : le salarié gère les siennes depuis son profil
        // (HumanResourcesController::authorizeExpenseReport, RH pour la validation).
        'human.resources.create.expense.report'      => null,
        'human.resources.store.user.expense.report'  => null,
        'human.resources.update.expense.report'      => null,
        'human.resources.update.user.expense.report' => null,
        'human.resources.show.expense'               => null,
        'human.resources.create.expense.line'        => null,
        'human.resources.update.expense.line'        => null,
        'human.resources.valide.expense.report'      => null,
        'human.resources.expense.receipts.json'      => null,
        'human.resources.expense.receipts.read'      => null,
        'human.resources.expense.file'               => null,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        foreach (['companies-menu', 'leads-menu', 'opportunities-menu', 'accounting-menu',
                  'accounting-manage', 'human-resources-menu', 'purchases-menu'] as $permission) {
            Permission::findOrCreate($permission);
        }
        Permission::findOrCreate('asset_manager');
        Role::findOrCreate('asset_manager')->givePermissionTo('asset_manager');
    }

    private function assetManager(): User
    {
        $user = User::factory()->create();
        $user->assignRole('asset_manager');

        return $user;
    }

    /**
     * Garde-fou : une route ajoutée plus tard dans un de ces groupes sans sa
     * permission fait échouer ce test.
     */
    public function test_every_route_of_these_modules_requires_its_permission(): void
    {
        $prefixes = implode('|', array_map('preg_quote', array_keys(self::MODULES)));
        $checked = 0;
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            if (!preg_match('#^(?:[a-z]{2}/)?(' . $prefixes . ')(/|$)#', $route->uri(), $m)) {
                continue;
            }
            $checked++;
            $name = $route->getName();
            $expected = array_key_exists($name, self::SHARED) ? self::SHARED[$name] : self::MODULES[$m[1]];
            if ($expected === null) {
                continue;
            }
            if (!in_array('permission:' . $expected, $route->gatherMiddleware(), true)) {
                $missing[] = $route->uri() . ' (' . $name . ') → permission:' . $expected;
            }
        }

        $this->assertGreaterThan(80, $checked);
        $this->assertSame([], $missing, "Routes sans leur permission :\n" . implode("\n", $missing));
    }

    public function test_a_role_without_the_module_permission_cannot_reach_the_screens(): void
    {
        $user = $this->assetManager();
        $company = Companies::factory()->create();

        foreach (['companies.json.list', 'leads.json.list', 'opportunities.json.list'] as $name) {
            $this->actingAs($user)->getJson(route($name))->assertForbidden();
        }
        $this->actingAs($user)->get(route('companies.show', ['id' => $company->id]))->assertForbidden();
        $this->actingAs($user)->get(route('accounting'))->assertForbidden();
        $this->actingAs($user)->get(route('human.resources.index.users'))->assertForbidden();
        $this->actingAs($user)->get(route('human.resources.show.user', ['id' => User::factory()->create()->id]))->assertForbidden();
        $this->actingAs($user)->get(route('human.resources.attendance'))->assertForbidden();
    }

    public function test_a_role_without_the_module_permission_cannot_edit_a_company(): void
    {
        $company = Companies::factory()->create(['label' => 'Original']);

        $this->actingAs($this->assetManager())
            ->postJson(route('companies.json.update', ['company' => $company->id]), ['label' => 'Tampered'])
            ->assertForbidden();

        $this->assertSame('Original', $company->fresh()->label);
    }

    public function test_the_module_permission_grants_access(): void
    {
        $user = $this->assetManager();
        $user->givePermissionTo(['companies-menu', 'leads-menu', 'opportunities-menu', 'human-resources-menu']);

        $this->actingAs($user)->getJson(route('companies.json.list'))->assertOk();
        $this->actingAs($user)->getJson(route('leads.json.list'))->assertOk();
        $this->actingAs($user)->getJson(route('opportunities.json.list'))->assertOk();
        $this->actingAs($user)->get(route('human.resources.index.users'))->assertOk();
    }

    public function test_an_employee_still_manages_their_own_expense_report(): void
    {
        $user = $this->assetManager();
        $report = UserExpenseReport::factory()->create(['user_id' => $user->id, 'status' => 1, 'label' => 'Avant']);

        $this->actingAs($user)
            ->post(route('human.resources.update.expense.report', ['id' => $report->id]), [
                'id' => $report->id, 'label' => 'Après', 'status' => 3, 'date' => '2026-12-01',
            ])
            ->assertRedirect();

        $this->assertSame('Après', $report->fresh()->label);
        $this->assertSame(3, (int) $report->fresh()->status);
    }

    public function test_an_employee_cannot_approve_their_own_expense_report(): void
    {
        $user = $this->assetManager();
        $report = UserExpenseReport::factory()->create(['user_id' => $user->id, 'status' => 3]);

        // Soumise : plus modifiable par le salarié.
        $this->actingAs($user)
            ->post(route('human.resources.update.expense.report', ['id' => $report->id]), [
                'id' => $report->id, 'label' => 'x', 'status' => 5,
            ])
            ->assertForbidden();

        $report->update(['status' => 2]);
        $this->actingAs($user)
            ->post(route('human.resources.update.expense.report', ['id' => $report->id]), [
                'id' => $report->id, 'label' => 'x', 'status' => 5,
            ])
            ->assertForbidden();

        $this->assertSame(2, (int) $report->fresh()->status);
    }
}

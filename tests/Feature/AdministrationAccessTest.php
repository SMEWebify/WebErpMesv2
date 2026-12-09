<?php

namespace Tests\Feature;

use App\Models\Admin\CustomField;
use App\Models\Admin\Factory;
use App\Models\User;
use App\Models\Workflow\Quotes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regression tests for the two reports fixed in 2.0.2: code execution through
 * the PDF custom CSS, and administration routes (roles included) reachable by
 * any logged-in account.
 */
class AdministrationAccessTest extends TestCase
{
    use RefreshDatabase;

    // The CSS is included in <head>, where DomPDF ignores scripts: the payload
    // also has to close </head>. With the 2.0.0 settings this one executes.
    private const PHP_PAYLOAD = "x{} </style></head><body><script type=\"text/php\">file_put_contents(%s,'executed');</script><style>";

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);

        Permission::findOrCreate('your-company-menu');
        Permission::findOrCreate('human-resources-menu');
        Permission::findOrCreate('accounting-menu');
        Role::findOrCreate('Admin');
        Role::findOrCreate('Operator');
    }

    private function operator(): User
    {
        return User::factory()->create()->assignRole('Operator');
    }

    private function administrator(): User
    {
        $user = User::factory()->create()->assignRole('Admin');
        $user->givePermissionTo(['your-company-menu', 'human-resources-menu']);

        return $user;
    }

    /** The employee form posts every field; the controller writes them all. */
    private function employeeForm(User $user, array $overrides = []): array
    {
        return array_merge([
            'employment_status' => $user->employment_status ?? 1,
            'statu' => $user->statu ?? 1,
        ], $overrides);
    }

    // --- PDF custom CSS -------------------------------------------------

    public function test_php_in_the_pdf_custom_css_is_never_executed(): void
    {
        $witness = storage_path('framework/testing/witness_rce_'.uniqid().'.txt');
        @mkdir(dirname($witness), 0777, true);

        $css = sprintf(self::PHP_PAYLOAD, var_export($witness, true));
        $styles = view('print.partials.custom-styles', ['customCss' => $css])->render();

        Pdf::loadHTML('<html><head>'.$styles.'</head><body>Devis</body></html>')->output();

        $this->assertFileDoesNotExist($witness);
        $this->assertStringNotContainsString('<script', $styles);
        $this->assertStringNotContainsString('</style><', $styles);
    }

    public function test_dompdf_php_javascript_and_remote_access_are_disabled(): void
    {
        // The options DomPDF actually runs with (built from `dompdf.defines`).
        $options = app('dompdf')->getOptions();

        $this->assertFalse($options->getIsPhpEnabled());
        $this->assertFalse($options->getIsJavascriptEnabled());
        $this->assertFalse($options->getIsRemoteEnabled());
    }

    public function test_sanitizing_the_custom_css_keeps_a_real_stylesheet_intact(): void
    {
        $css = "table > tr td { color: #333; }\n.header::after { content: \"A > B\"; }";

        $this->assertSame($css, Factory::sanitizePdfCss($css));
        $this->assertNull(Factory::sanitizePdfCss(null));
    }

    // --- Administration routes -------------------------------------------

    public function test_a_regular_account_cannot_change_the_company_settings(): void
    {
        $this->actingAs($this->operator())
            ->post(route('admin.factory.update'), ['pdf_custom_css' => 'body{}'])
            ->assertForbidden();
    }

    public function test_a_regular_account_cannot_reach_roles_or_api_tokens(): void
    {
        $this->actingAs($this->operator());

        $this->get(route('admin.roles.permissions'))->assertForbidden();
        $this->post(route('admin.factory.role.store'), ['name' => 'Pwned'])->assertForbidden();
        $this->get(route('admin.api-tokens.index'))->assertForbidden();
        $this->post(route('admin.api-tokens.store'), ['name' => 'x'])->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'Pwned']);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $token = User::factory()->create()->createToken('existant', ['*'])->accessToken;
        $this->patch(route('admin.api-tokens.update', $token->id), ['abilities' => ['clients:read']])->assertForbidden();
        $this->assertSame(['*'], $token->fresh()->abilities);
    }

    public function test_routes_used_by_regular_screens_stay_reachable(): void
    {
        $quote = Quotes::factory()->create();
        $subject = ['subjectType' => Quotes::class, 'subjectId' => $quote->id];

        $this->actingAs($this->operator())
            ->getJson(route('admin.logs-viewer.json.meta', $subject))
            ->assertOk();

        $this->getJson(route('admin.logs-viewer.json.list', $subject + [
            'startDate' => now()->subDay()->toDateString(),
            'endDate'   => now()->addDay()->toDateString(),
        ]))->assertOk();
    }

    // --- GHSA-h835-gmf4-5rhj : historique et champs personnalisés ----------

    public function test_a_regular_account_cannot_read_the_whole_history_or_the_staff_list(): void
    {
        $this->actingAs($this->operator());
        $dates = ['startDate' => '2020-01-01', 'endDate' => '2030-01-01'];

        $this->getJson(route('admin.logs-viewer.json.meta'))->assertForbidden();
        $this->getJson(route('admin.logs-viewer.json.list', $dates))->assertForbidden();
        $this->getJson(route('admin.logs-viewer.json.list', $dates + ['model' => User::class]))->assertForbidden();
        // Un sujet hors des fiches qui affichent l'historique (salarié, société).
        $this->getJson(route('admin.logs-viewer.json.list', $dates + ['subjectType' => User::class, 'subjectId' => 1]))->assertForbidden();
        $this->getJson(route('admin.logs-viewer.json.meta', ['subjectType' => User::class, 'subjectId' => 1]))->assertForbidden();
    }

    public function test_the_history_of_a_document_lists_only_its_authors(): void
    {
        $quote = Quotes::factory()->create();
        $author = $this->operator();
        $stranger = $this->operator();

        activity()->performedOn($quote)->causedBy($author)->log('updated');
        activity()->performedOn($stranger)->causedBy($stranger)->log('updated');

        $meta = $this->actingAs($this->operator())
            ->getJson(route('admin.logs-viewer.json.meta', ['subjectType' => Quotes::class, 'subjectId' => $quote->id]))
            ->assertOk();

        $this->assertSame([$author->id], collect($meta->json('available_users'))->pluck('id')->all());
        $this->assertSame([], $meta->json('available_models'));

        // `model` est ignoré : seul le document de la fiche est lu.
        $list = $this->getJson(route('admin.logs-viewer.json.list', [
            'subjectType' => Quotes::class, 'subjectId' => $quote->id, 'model' => User::class,
            'startDate' => now()->subDay()->toDateString(), 'endDate' => now()->addDay()->toDateString(),
        ]))->assertOk();
        $this->assertSame([Quotes::class], collect($list->json('logs'))->pluck('subject_type')->unique()->values()->all());
    }

    public function test_the_administration_still_reads_the_whole_history(): void
    {
        $this->actingAs($this->administrator());

        $this->getJson(route('admin.logs-viewer.json.meta'))->assertOk()->assertJsonStructure(['available_models', 'available_users']);
        $this->getJson(route('admin.logs-viewer.json.list', ['startDate' => '2020-01-01', 'endDate' => '2030-01-01', 'model' => User::class]))->assertOk();
    }

    public function test_custom_field_values_are_written_only_on_an_existing_document_of_the_field_type(): void
    {
        $quote = Quotes::factory()->create();
        $quoteField = CustomField::create(['name' => 'Repère', 'type' => 'text', 'related_type' => 'quote']);
        $orderField = CustomField::create(['name' => 'Autre', 'type' => 'text', 'related_type' => 'order']);

        $this->actingAs($this->operator());

        $this->post(route('admin.factory.custom.field.value.store.update', ['id' => $quote->id, 'type' => 'quote']), [
            'custom_fields' => [$quoteField->id => 'A12', $orderField->id => 'pirate'],
        ])->assertRedirect(route('quotes.show', ['id' => $quote->id]));

        $this->assertDatabaseHas('custom_field_values', ['custom_field_id' => $quoteField->id, 'entity_id' => $quote->id, 'entity_type' => 'quote', 'value' => 'A12']);
        $this->assertDatabaseMissing('custom_field_values', ['custom_field_id' => $orderField->id]);

        // Type inconnu, document absent.
        $this->post(route('admin.factory.custom.field.value.store.update', ['id' => $quote->id, 'type' => 'user']), [
            'custom_fields' => [$quoteField->id => 'x'],
        ])->assertNotFound();
        $this->post(route('admin.factory.custom.field.value.store.update', ['id' => $quote->id + 1000, 'type' => 'quote']), [
            'custom_fields' => [$quoteField->id => 'x'],
        ])->assertNotFound();

        $this->assertDatabaseCount('custom_field_values', 1);
    }

    public function test_the_fec_export_is_open_to_accounting_without_administration(): void
    {
        $accountant = $this->operator();
        $accountant->givePermissionTo('accounting-menu');

        $this->actingAs($this->operator())
            ->getJson(route('admin.fec.export.json.list'))
            ->assertForbidden();

        $this->actingAs($accountant)
            ->getJson(route('admin.fec.export.json.list'))
            ->assertOk();
    }

    // --- Role assignment --------------------------------------------------

    public function test_a_regular_account_cannot_grant_itself_the_admin_role(): void
    {
        $operator = $this->operator();

        $this->actingAs($operator)
            ->post(route('human.resources.update.user', ['id' => $operator->id]), $this->employeeForm($operator, ['role' => 'Admin']))
            ->assertForbidden();

        $this->assertFalse($operator->fresh()->hasRole('Admin'));
    }

    public function test_human_resources_cannot_hand_out_roles(): void
    {
        $hr = $this->operator();
        $hr->givePermissionTo('human-resources-menu');
        $employee = $this->operator();

        $this->actingAs($hr)
            ->post(route('human.resources.update.user', ['id' => $hr->id]), $this->employeeForm($hr, ['role' => 'Admin']))
            ->assertRedirect();
        $this->actingAs($hr)
            ->post(route('human.resources.update.user', ['id' => $employee->id]), $this->employeeForm($employee, ['role' => 'Admin']))
            ->assertRedirect();

        $this->assertFalse($hr->fresh()->hasRole('Admin'));
        $this->assertFalse($employee->fresh()->hasRole('Admin'));
        $this->assertTrue($employee->fresh()->hasRole('Operator'));
    }

    public function test_an_administrator_changes_a_role_but_never_their_own(): void
    {
        $admin = $this->administrator();
        $employee = $this->operator();

        $this->actingAs($admin)
            ->post(route('human.resources.update.user', ['id' => $employee->id]), $this->employeeForm($employee, ['role' => 'Admin']))
            ->assertRedirect();
        $this->assertSame(['Admin'], $employee->fresh()->getRoleNames()->all());

        $this->actingAs($admin)
            ->post(route('human.resources.update.user', ['id' => $admin->id]), $this->employeeForm($admin, ['role' => 'Operator']))
            ->assertRedirect();
        $this->assertTrue($admin->fresh()->hasRole('Admin'));
    }

    public function test_saving_an_employee_form_without_a_role_keeps_the_current_one(): void
    {
        $admin = $this->administrator();
        $employee = $this->operator();

        $this->actingAs($admin)
            ->post(route('human.resources.update.user', ['id' => $employee->id]), $this->employeeForm($employee, ['job_title' => 'Soudeur']))
            ->assertRedirect();

        $this->assertTrue($employee->fresh()->hasRole('Operator'));
    }

    public function test_a_regular_account_cannot_lock_a_colleague(): void
    {
        $colleague = $this->operator();

        $this->actingAs($this->operator())
            ->post(route('human.resources.lock.user', ['id' => $colleague->id]), ['banned_until' => now()->addYear()])
            ->assertForbidden();

        $this->assertNull($colleague->fresh()->banned_until);
    }
}

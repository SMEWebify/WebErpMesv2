<?php

namespace Tests\Feature;

use App\Models\Companies\Companies;
use App\Models\User;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Suite de GHSA-xc5j-gjjv-phcm / GHSA-2cj6-8m44-xw88 (signalement du 2026-12-22) :
 * qualité, méthodes, SST, temps, planification, gamme, imbrication, rapports,
 * e-mails des documents, anciens dépôts de fichiers, recherche, annuaire et trace
 * de production étaient ouverts à tout rôle (ou sans session pour la trace) ; la
 * permission *-menu ne masquait que l'entrée de menu.
 */
class ModuleRoutesAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Préfixe d'URL → permission exigée par chaque route. */
    private const MODULES = [
        'quality' => 'quality-menu',
        'methods' => 'methods-menu',
        'osh'     => 'osh-menu',
        'times'   => 'settings-time-menu',
        'nesting' => 'scheduling-menu',
        'energy-consumptions' => 'your-company-menu',
    ];

    /** Routes de ces préfixes ouvertes à un autre droit, ou à tous (null). */
    private const SHARED = [
        // Entrée du menu Planification.
        'methods.overview'     => 'methods-menu|scheduling-menu',
        // Demandes d'absence depuis le profil (AbsenceController contrôle saisie et décision).
        'times.absence.create' => null,
        'times.absence.update' => null,
        'times.absence.decide' => null,
    ];

    /** Routes nommées hors de ces préfixes. */
    private const NAMED = [
        'production.task'                              => 'scheduling-menu',
        'production.kanban'                            => 'scheduling-menu',
        'production.calendar.orders'                   => 'scheduling-menu',
        'production.calendar.tasks'                    => 'scheduling-menu',
        'production.calendar.orders.events'            => 'scheduling-menu',
        'production.calendar.tasks.events'             => 'scheduling-menu',
        'production.gantt'                             => 'scheduling-menu',
        'production.gantt.order'                       => 'scheduling-menu',
        'production.digital-twin'                      => 'scheduling-menu',
        'production.load.planning'                     => 'scheduling-menu',
        'production.load.planning.data'                => 'scheduling-menu',
        'production.load.planning.calculation.status'  => 'scheduling-menu',
        'production.load.planning.calculate.dates'     => 'scheduling-menu',
        'production.load.planning.calculate.resources' => 'scheduling-menu',
        'task.sync'                                    => 'scheduling-menu',
        'products.json.search'      => 'products-menu|quotes-menu|orders-menu|purchases-menu|quality-menu|stock-lot-serial-management',
        'products.json.select-data' => 'products-menu|quotes-menu|orders-menu|purchases-menu|quality-menu|stock-lot-serial-management',
        'pdf.nc'                    => 'quality-menu',
        'reports'                   => 'reports-menu',
        'reports.accounting'        => 'reports-menu|accounting-menu',
        'documents.index'           => 'documents-menu',
        'configurators.open'        => 'quotes-menu|orders-menu',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        foreach (['quotes-menu', 'orders-menu', 'invoices-menu', 'companies-menu', 'products-menu', 'quality-menu'] as $permission) {
            Permission::findOrCreate($permission);
        }
        Permission::findOrCreate('asset_manager');
        Role::findOrCreate('asset_manager')->givePermissionTo('asset_manager');
    }

    /** UserFactory donne un rôle : on le retire. */
    private function userWithoutRole(): User
    {
        $user = User::factory()->create();
        $user->syncRoles([]);

        return $user;
    }

    private function assetManager(): User
    {
        $user = User::factory()->create();
        $user->assignRole('asset_manager');

        return $user;
    }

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
            if ($expected !== null && !in_array('permission:' . $expected, $route->gatherMiddleware(), true)) {
                $missing[] = $route->uri() . ' (' . $name . ') → permission:' . $expected;
            }
        }

        foreach (self::NAMED as $name => $permission) {
            $checked++;
            if (!in_array('permission:' . $permission, Route::getRoutes()->getByName($name)->gatherMiddleware(), true)) {
                $missing[] = $name . ' → permission:' . $permission;
            }
        }

        $this->assertGreaterThan(150, $checked);
        $this->assertSame([], $missing, "Routes sans leur permission :\n" . implode("\n", $missing));
    }

    /** La gamme suit le droit du document qui la porte (RoutingAccess). */
    public function test_every_routing_route_checks_the_document_permission(): void
    {
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            if (!preg_match('#^(?:[a-z]{2}/)?task/\{id_type\}#', $route->uri())) {
                continue;
            }
            if (!in_array('routing.access', $route->gatherMiddleware(), true)) {
                $missing[] = $route->uri();
            }
        }

        $this->assertSame([], $missing);
        $this->assertNotNull(Route::getRoutes()->getByName('task.manage.json.task.update'));
    }

    public function test_a_role_without_the_module_permission_is_refused(): void
    {
        $user = $this->assetManager();

        $this->actingAs($user)->get(route('quality'))->assertForbidden();
        $this->actingAs($user)->get(route('methods'))->assertForbidden();
        $this->actingAs($user)->post(route('methods.unit.create'), ['code' => 'LABU', 'label' => 'x'])->assertForbidden();
        $this->actingAs($user)->get(route('osh.risks'))->assertForbidden();
        $this->actingAs($user)->get(route('times'))->assertForbidden();
        $this->actingAs($user)->get(route('production.load.planning'))->assertForbidden();
        $this->actingAs($user)->getJson(route('products.json.search', ['q' => 'A']))->assertForbidden();
        $this->assertDatabaseMissing('methods_units', ['code' => 'LABU']);
    }

    public function test_the_routing_of_an_order_line_needs_the_orders_permission(): void
    {
        $order = Orders::factory()->create();
        $user = $this->assetManager();
        $user->givePermissionTo('quotes-menu');

        // Le type annoncé dans l'URL ne suffit pas : c'est la ligne qui compte.
        $this->actingAs($user)
            ->getJson(route('task.manage.json.initial', ['id_type' => 'order_lines_id', 'id_page' => $order->id, 'id_line' => 1]))
            ->assertForbidden();
    }

    public function test_a_document_email_needs_the_module_permission(): void
    {
        $quote = Quotes::factory()->create();
        $user = $this->assetManager();

        $this->actingAs($user)->get(route('email.preview-pdf', ['type' => 'quote', 'id' => $quote->id]))->assertForbidden();
        $this->actingAs($user)->get(route('email.create', ['type' => 'quote', 'id' => $quote->id]))->assertForbidden();
        $this->actingAs($user)
            ->post(route('email.send', ['type' => 'quote', 'id' => $quote->id]), ['to' => 'attacker@example.test', 'object' => 'x', 'message' => 'x'])
            ->assertForbidden();
        $this->assertDatabaseCount('email_logs', 0);
    }

    public function test_the_legacy_upload_needs_the_module_write_permission(): void
    {
        Storage::fake('local');
        $order = Orders::factory()->create();
        $user = $this->assetManager();

        $this->actingAs($user)
            ->post(route('file.store'), ['orders_id' => $order->id, 'file' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')])
            ->assertForbidden();
        $this->assertDatabaseCount('files', 0);

        // Un compte sans rôle n'atteint plus le contrôleur (renvoyé vers l'attente de rôle).
        $this->actingAs($this->userWithoutRole())
            ->post(route('photo.store'), ['products_id' => 1, 'file' => UploadedFile::fake()->image('a.png')])
            ->assertRedirect();
        $this->assertDatabaseCount('files', 0);
    }

    public function test_the_document_store_needs_the_module_write_permission(): void
    {
        Storage::fake('local');
        $quote = Quotes::factory()->create();

        $this->actingAs($this->assetManager())
            ->postJson(route('files.json.store'), [
                'fileable_type' => 'quote',
                'fileable_id'   => $quote->id,
                'files'         => [UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')],
            ])
            ->assertForbidden();
        $this->assertDatabaseCount('files', 0);
    }

    public function test_the_navbar_search_only_lists_the_modules_the_user_may_open(): void
    {
        Companies::factory()->create(['code' => 'LABFIND-C', 'label' => 'LABFIND company']);
        Quotes::factory()->create(['code' => 'LABFIND-Q', 'label' => 'LABFIND quote']);
        $user = $this->assetManager();
        $user->givePermissionTo('quotes-menu');

        $this->actingAs($user)
            ->get('/navbar/search?searchVal=LABFIND')
            ->assertOk()
            ->assertViewHas('results', function ($results) {
                $classes = collect($results)->map(fn ($model) => $model::class)->unique()->values()->all();

                return $classes === [Quotes::class];
            });

        // Aucun module : aucun résultat.
        $this->actingAs($this->assetManager())
            ->get('/navbar/search?searchVal=LABFIND')
            ->assertOk()
            ->assertViewHas('results', fn ($results) => count($results) === 0);
    }

    public function test_the_users_directory_hides_personal_phone_numbers(): void
    {
        User::factory()->create(['personnal_phone_number' => '+33 6 98 76 54 32']);

        $this->actingAs($this->assetManager())
            ->get(route('users'))
            ->assertOk()
            ->assertDontSee('+33 6 98 76 54 32');

        // Sans rôle : renvoyé vers la page d'attente de rôle.
        $this->actingAs($this->userWithoutRole())->get(route('users'))->assertRedirect();
    }

    public function test_the_production_trace_needs_a_session(): void
    {
        // Authenticate laisse passer les pages HTML en test : la requête JSON montre le refus.
        $this->getJson(route('production.trace.show', ['serialNumber' => 'any-serial']))->assertUnauthorized();
    }
}

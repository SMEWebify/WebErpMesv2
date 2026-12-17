<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictWorkshopOnly;
use App\Models\Admin\Factory;
use App\Models\User;
use App\Services\Production\ScanStation;
use Database\Seeders\CreateAdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Issue #1251 : l'administrateur d'une installation neuve recevait workshop-kiosk
 * et ne sortait plus de /workshop/Scan (redirections en boucle).
 */
class RestrictivePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = ['Accept' => 'text/html,application/xhtml+xml'];

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate(ScanStation::KIOSK_PERMISSION, 'web');
        Permission::findOrCreate(RestrictWorkshopOnly::PERMISSION, 'web');
        Permission::findOrCreate('quotes-menu', 'web');
    }

    public function test_the_admin_seeder_never_grants_the_restrictive_permissions(): void
    {
        $this->seed(CreateAdminUserSeeder::class);

        $admin = Role::findByName('Admin', 'web');
        $this->assertTrue($admin->hasPermissionTo('quotes-menu'));
        $this->assertFalse($admin->hasPermissionTo(ScanStation::KIOSK_PERMISSION));
        $this->assertFalse($admin->hasPermissionTo(RestrictWorkshopOnly::PERMISSION));

        $user = User::where('email', 'contact@wem-project.org')->firstOrFail();
        $this->assertFalse(ScanStation::isKiosk($user));
        $this->assertFalse(RestrictWorkshopOnly::applies($user));
    }

    public function test_the_corrective_migration_revokes_them_from_admin(): void
    {
        $admin = Role::findOrCreate('Admin', 'web');
        $admin->givePermissionTo(['quotes-menu', ScanStation::KIOSK_PERMISSION, RestrictWorkshopOnly::PERMISSION]);

        (require database_path('migrations/2026_12_16_000010_revoke_restrictive_permissions_from_admin.php'))->up();

        $admin = Role::findByName('Admin', 'web');
        $this->assertTrue($admin->hasPermissionTo('quotes-menu'));
        $this->assertFalse($admin->hasPermissionTo(ScanStation::KIOSK_PERMISSION));
        $this->assertFalse($admin->hasPermissionTo(RestrictWorkshopOnly::PERMISSION));
    }

    /** Installation neuve : TestCase crée une usine, on la retire. */
    private function unfinishedInstall(): void
    {
        Factory::query()->delete();
    }

    public function test_a_kiosk_account_on_an_unfinished_install_reaches_the_setup_without_looping(): void
    {
        $this->unfinishedInstall();
        $role = Role::findOrCreate('Poste atelier', 'web');
        $kiosk = User::factory()->create();
        $kiosk->assignRole($role);
        $kiosk->givePermissionTo(ScanStation::KIOSK_PERMISSION);

        // Aucune usine en base : l'écran de scan renvoie vers l'assistant…
        $this->actingAs($kiosk)->get(route('workshop.scan'), self::PAGE)
            ->assertRedirect(route('setup.index'));

        // … qui ne doit pas renvoyer vers le scan.
        $location = $this->get(route('setup.index'), self::PAGE)->headers->get('Location');
        $this->assertNotSame(route('workshop.scan'), $location);
    }

    public function test_a_workshop_only_operator_on_an_unfinished_install_reaches_the_setup_without_looping(): void
    {
        $this->unfinishedInstall();
        $role = Role::findOrCreate('Opérateur', 'web');
        $operator = User::factory()->create();
        $operator->assignRole($role);
        $operator->givePermissionTo(RestrictWorkshopOnly::PERMISSION);

        $this->actingAs($operator)->get(route('workshop'), self::PAGE)
            ->assertRedirect(route('setup.index'));

        $location = $this->get(route('setup.index'), self::PAGE)->headers->get('Location');
        $this->assertNotSame(route('workshop'), $location);
    }
}

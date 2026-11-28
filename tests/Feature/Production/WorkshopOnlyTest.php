<?php

namespace Tests\Feature\Production;

use App\Http\Middleware\RestrictWorkshopOnly;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Opérateur « atelier seulement » (permission workshop-only) : interface atelier
 * imposée à la connexion, pages du bureau renvoyées vers /workshop.
 */
class WorkshopOnlyTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = ['Accept' => 'text/html,application/xhtml+xml'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        Permission::findOrCreate(RestrictWorkshopOnly::PERMISSION, 'web');
    }

    private function operator(): User
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass')]);
        $user->givePermissionTo(RestrictWorkshopOnly::PERMISSION);

        return $user;
    }

    public function test_an_operator_lands_on_the_workshop_whatever_mode_is_chosen(): void
    {
        $user = $this->operator();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass', 'modeView' => 'desktop'])
            ->assertRedirect(RouteServiceProvider::WORKSHOP);
    }

    public function test_an_account_without_the_permission_keeps_the_choice(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass')]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass', 'modeView' => 'desktop'])
            ->assertRedirect(RouteServiceProvider::HOME);
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass', 'modeView' => 'workshop'])
            ->assertRedirect(RouteServiceProvider::WORKSHOP);

        $response = $this->actingAs($user)->get(route('dashboard'), self::PAGE);
        $this->assertNotSame(route('workshop'), $response->headers->get('Location'));
    }

    public function test_desktop_pages_send_the_operator_back_to_the_workshop(): void
    {
        $this->actingAs($this->operator());

        $this->get(route('dashboard'), self::PAGE)->assertRedirect(route('workshop'));
        $this->get(route('workshop'), self::PAGE)->assertOk();
        // Lien vers l'écran tâche du bureau (andon) : son équivalent atelier.
        $this->get(route('production.task.statu.id', ['id' => 12]), self::PAGE)
            ->assertRedirect(route('workshop.task.statu.id', ['id' => 12]));
    }

    public function test_ajax_calls_are_never_redirected(): void
    {
        $this->actingAs($this->operator());

        // Les écrans atelier lisent des routes du bureau : seules les pages sont détournées.
        $this->getJson(route('notifications.get'))->assertOk();
        $this->get(route('notifications.get'), ['Accept' => '*/*'])->assertOk();
    }
}

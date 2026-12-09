<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Jetons d'API : chaque route exige une capacité du jeton et la permission métier
 * de son propriétaire. Un jeton « * » d'avant les capacités garde son comportement
 * sur les routes historiques. Appels avec de vrais jetons (en-tête Bearer), pas
 * Sanctum::actingAs : le test porte aussi sur la lecture des capacités en base.
 */
class ApiTokenAbilitiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        foreach (['companies-menu', 'quotes-menu', 'your-company-menu'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    private function bearer(User $user, array $abilities): array
    {
        // Le garde garde l'utilisateur (et son jeton) de la requête précédente du même test.
        $this->app['auth']->forgetGuards();

        return [
            'Authorization' => 'Bearer ' . $user->createToken('test', $abilities)->plainTextToken,
            'Accept'        => 'application/json',
        ];
    }

    // ------------------------------------------------------------------
    // Capacités et permissions
    // ------------------------------------------------------------------

    public function test_a_wildcard_token_keeps_working_on_historical_routes_without_the_permission(): void
    {
        $user = User::factory()->create();

        $this->getJson(route('api.clients.index'), $this->bearer($user, ['*']))->assertOk();
    }

    public function test_a_wildcard_token_needs_the_permission_on_newer_routes(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('api.prospects.store'), ['contact' => ['email' => 'a@b.test']], $this->bearer($user, ['*']))
            ->assertForbidden();
    }

    public function test_a_restricted_token_needs_its_ability_and_the_owner_permission(): void
    {
        $user = User::factory()->create();

        $this->getJson(route('api.clients.index'), $this->bearer($user, ['quotes:write']))
            ->assertForbidden()
            ->assertJsonPath('message', __('api_tokens.errors.ability', ['ability' => 'clients:read']));

        $this->getJson(route('api.clients.index'), $this->bearer($user, ['clients:read']))
            ->assertForbidden()
            ->assertJsonPath('message', __('api_tokens.errors.permission', ['permission' => 'companies-menu']));

        $user->givePermissionTo('companies-menu');
        $this->getJson(route('api.clients.index'), $this->bearer($user->fresh(), ['clients:read']))->assertOk();
    }

    public function test_a_restricted_quote_token_without_the_quotes_permission_is_refused(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('api.quote.store'), [], $this->bearer($user, ['quotes:write']))->assertForbidden();

        $user->givePermissionTo('quotes-menu');
        // Droit présent : la requête passe l'autorisation et tombe sur la validation.
        $this->postJson(route('api.quote.store'), [], $this->bearer($user->fresh(), ['quotes:write']))->assertStatus(422);
    }

    public function test_a_read_only_files_token_cannot_upload(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('api.files.store'), [], $this->bearer($user, ['files:read']))->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Limite d'appels et CORS
    // ------------------------------------------------------------------

    public function test_the_rate_limit_is_counted_per_token(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('a', ['clients:read'])->accessToken;
        $second = $user->createToken('b', ['clients:read'])->accessToken;

        $keyFor = function (PersonalAccessToken $token) use ($user) {
            $request = Request::create('/api/clients');
            $request->setUserResolver(fn () => $user->withAccessToken($token));

            return RateLimiter::limiter('api')($request)->key;
        };

        $this->assertSame('token:' . $first->id, $keyFor($first));
        $this->assertNotSame($keyFor($first), $keyFor($second));
    }

    public function test_no_other_site_may_call_the_api_from_a_browser_by_default(): void
    {
        $this->options('/api/clients', [], [
            'Origin'                        => 'https://autre-site.example',
            'Access-Control-Request-Method' => 'GET',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_a_listed_origin_may_call_the_api_from_a_browser(): void
    {
        config(['cors.allowed_origins' => ['https://app.exemple.fr']]);

        $this->options('/api/clients', [], [
            'Origin'                        => 'https://app.exemple.fr',
            'Access-Control-Request-Method' => 'GET',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://app.exemple.fr');
    }

    // ------------------------------------------------------------------
    // Écran des jetons
    // ------------------------------------------------------------------

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo('your-company-menu');

        return $admin;
    }

    public function test_a_token_is_created_for_the_chosen_user_with_the_checked_abilities(): void
    {
        $integration = User::factory()->create(['name' => 'Intégration chiffrage']);

        $response = $this->actingAs($this->admin())
            ->postJson(route('admin.api-tokens.store'), [
                'name'      => 'Logiciel de chiffrage',
                'user_id'   => $integration->id,
                'abilities' => ['clients:read', 'quotes:write'],
                'duration'  => 'year',
            ])
            ->assertOk()
            ->assertJsonPath('token.user', 'Intégration chiffrage')
            ->assertJsonPath('token.legacy', false);

        $token = PersonalAccessToken::findOrFail($response->json('token.id'));
        $this->assertSame($integration->id, (int) $token->tokenable_id);
        $this->assertSame(['clients:read', 'quotes:write'], $token->abilities);
        $this->assertTrue($token->expires_at->between(now()->addMonths(11), now()->addMonths(13)));
        // Le propriétaire n'a ni companies-menu ni quotes-menu : deux avertissements.
        $this->assertCount(2, $response->json('warnings'));
    }

    public function test_a_token_without_ability_or_with_an_unknown_one_is_refused(): void
    {
        $owner = User::factory()->create();
        $admin = $this->admin();

        foreach ([[], ['*'], ['orders:delete']] as $abilities) {
            $this->actingAs($admin)
                ->postJson(route('admin.api-tokens.store'), ['name' => 'x', 'user_id' => $owner->id, 'abilities' => $abilities, 'duration' => 'year'])
                ->assertStatus(422);
        }

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_a_wildcard_token_can_be_restricted_without_changing_its_secret(): void
    {
        $owner = User::factory()->create();
        $owner->givePermissionTo('companies-menu');
        $other = User::factory()->create(['name' => 'Compte technique']);
        $plain = $owner->createToken('ancien', ['*'])->plainTextToken;
        $token = PersonalAccessToken::findToken($plain);

        $this->actingAs($this->admin())
            ->patchJson(route('admin.api-tokens.update', $token->id), [
                'name'      => 'Nest4Quote',
                'user_id'   => $other->id,
                'abilities' => ['clients:read'],
                'duration'  => 'year',
            ])
            ->assertOk()
            ->assertJsonPath('token.legacy', false)
            ->assertJsonPath('token.user', 'Compte technique')
            ->assertJsonCount(1, 'warnings');

        $token->refresh();
        $this->assertSame('Nest4Quote', $token->name);
        $this->assertSame($other->id, (int) $token->tokenable_id);
        $this->assertSame(['clients:read'], $token->abilities);
        $this->assertTrue($token->expires_at->between(now()->addMonths(11), now()->addMonths(13)));
        // Même secret : le jeton s'authentifie toujours, avec les droits du nouveau propriétaire.
        $this->assertTrue(PersonalAccessToken::findToken($plain)->is($token));
        $this->app['auth']->forgetGuards();
        $this->getJson(route('api.clients.index'), ['Authorization' => 'Bearer ' . $plain, 'Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_absent_fields_are_left_unchanged_and_wildcard_cannot_be_granted(): void
    {
        $owner = User::factory()->create();
        $token = $owner->createToken('ancien', ['*'], now()->addMonth())->accessToken;
        $expires = $token->expires_at->toIso8601String();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patchJson(route('admin.api-tokens.update', $token->id), ['name' => 'Renommé'])
            ->assertOk()
            ->assertJsonPath('token.legacy', true);

        $token->refresh();
        $this->assertSame(['*'], $token->abilities);
        $this->assertSame($expires, $token->expires_at->toIso8601String());

        foreach ([[], ['*']] as $abilities) {
            $this->actingAs($admin)
                ->patchJson(route('admin.api-tokens.update', $token->id), ['abilities' => $abilities])
                ->assertStatus(422);
        }
        $this->assertSame(['*'], $token->fresh()->abilities);
    }

    public function test_the_screen_lists_every_token_with_its_owner_and_flags_wildcard_ones(): void
    {
        $owner = User::factory()->create(['name' => 'Compte technique']);
        $owner->createToken('ancien', ['*']);

        $this->actingAs($this->admin())
            ->get(route('admin.api-tokens.index'))
            ->assertOk()
            ->assertSee('Compte technique')
            ->assertSee('&quot;legacy&quot;:true', false);
    }
}

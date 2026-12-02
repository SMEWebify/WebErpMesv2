<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Contrat transversal de l'API au jeton : chaque route Sanctum porte une capacité
 * déclarée (config/api_tokens.php) et décrite en FR / EN ; un jeton sans cette capacité,
 * ou dont l'utilisateur n'a pas le droit métier, est refusé (403) — vérifié sur chaque
 * route sans paramètre, pour qu'une route ajoutée sans contrôle fasse échouer le test.
 */
class ApiRouteAbilitiesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<int, array{route: Route, ability: string, strict: bool}> */
    private function tokenRoutes(): array
    {
        $out = [];
        foreach (RouteFacade::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (! in_array('auth:sanctum', $middleware, true)) {
                continue;
            }
            $ability = collect($middleware)->first(fn ($m) => is_string($m) && str_starts_with($m, 'api.ability:'));
            $params = $ability ? explode(',', substr($ability, strlen('api.ability:'))) : [null];
            $out[] = ['route' => $route, 'ability' => $params[0], 'strict' => ($params[1] ?? null) === 'strict'];
        }

        return $out;
    }

    public function test_every_token_route_declares_a_known_and_described_ability(): void
    {
        $routes = $this->tokenRoutes();
        $this->assertNotEmpty($routes);

        foreach ($routes as ['route' => $route, 'ability' => $ability]) {
            $where = implode('|', $route->methods()) . ' ' . $route->uri();
            $this->assertNotNull($ability, "$where n'a pas de capacité (api.ability)");
            $this->assertArrayHasKey($ability, config('api_tokens.abilities'), "$where : capacité « $ability » absente de config/api_tokens.php");
            foreach (['fr', 'en'] as $locale) {
                $this->assertNotSame(
                    "api_tokens.abilities.$ability.label",
                    trans("api_tokens.abilities.$ability.label", [], $locale),
                    "$where : capacité « $ability » sans libellé $locale",
                );
            }
        }
    }

    /** docs/openapi.json (php artisan scramble:export) doit suivre les routes : à régénérer sinon. */
    public function test_the_published_openapi_lists_every_token_route(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('docs/openapi.json')), true);
        $this->assertIsArray($spec, 'docs/openapi.json absent ou illisible : php artisan scramble:export');

        foreach ($this->tokenRoutes() as ['route' => $route]) {
            // Intégrations internes, et connecteur MCP (/mcp/erp, docs/mcp.md) hors de l'API REST.
            if (str_starts_with($route->uri(), 'api/integrations') || ! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $path = '/' . substr($route->uri(), strlen('api/'));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->assertArrayHasKey(
                    strtolower($method),
                    $spec['paths'][$path] ?? [],
                    "$method $path absent de docs/openapi.json : relancer php artisan scramble:export",
                );
            }
        }
    }

    public function test_every_route_without_parameter_refuses_a_missing_ability_or_permission(): void
    {
        $checked = 0;

        foreach ($this->tokenRoutes() as ['route' => $route, 'ability' => $ability]) {
            if (str_contains($route->uri(), '{')) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $uri = '/' . $route->uri();

            // Jeton d'une autre capacité.
            $this->app['auth']->forgetGuards();
            Sanctum::actingAs(User::factory()->create(), ['unrelated:ability']);
            $this->json($method, $uri)->assertForbidden();

            // Bonne capacité, utilisateur sans le droit métier.
            $permission = config("api_tokens.abilities.$ability.permission");
            if ($permission !== null) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
                $this->app['auth']->forgetGuards();
                Sanctum::actingAs(User::factory()->create(), [$ability]);
                $this->json($method, $uri)->assertForbidden();
            }

            $checked++;
        }

        $this->assertGreaterThan(10, $checked);
    }
}

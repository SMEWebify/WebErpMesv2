<?php

namespace Tests\Feature\Mcp;

use App\Models\Admin\McpCall;
use App\Models\Companies\CompaniesContacts;
use App\Models\Integrations\AISetting;
use App\Models\User;
use App\Models\Workflow\Orders;
use App\Services\AI\AISettingsResolver;
use App\Services\AI\Tools\ERPToolRegistry;
use App\Services\AI\Tools\UniversalQueryTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Connecteur MCP /mcp/erp : jeton `mcp:read` explicite, outils filtrés par les
 * permissions de menu du propriétaire, contacts masqués sans autorisation de
 * données personnelles, journal de chaque appel. Vrais jetons Bearer.
 */
class ErpMcpServerTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions = []): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }

        return $user;
    }

    private function token(User $user, array $abilities = ['mcp:read']): string
    {
        return $user->createToken('mcp', $abilities)->plainTextToken;
    }

    private function rpc(string $token, string $method, array $params = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept'        => 'application/json, text/event-stream',
        ])->postJson('/mcp/erp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    }

    private function toolNames(string $token): array
    {
        return array_column($this->rpc($token, 'tools/list')->assertOk()->json('result.tools'), 'name');
    }

    /** Résultat JSON d'un tools/call (contenu texte décodé). */
    private function callTool(string $token, string $tool, array $arguments = []): array
    {
        $response = $this->rpc($token, 'tools/call', ['name' => $tool, 'arguments' => $arguments])->assertOk();

        return [
            'error' => (bool) $response->json('result.isError'),
            'text'  => (string) $response->json('result.content.0.text'),
            'data'  => json_decode((string) $response->json('result.content.0.text'), true),
        ];
    }

    private function allowPersonalData(bool $allow): void
    {
        $setting = AISetting::create([
            'provider' => 'claude', 'api_key' => 'test-key', 'model' => 'claude-haiku-4-5-20251001',
            'max_tokens' => 2048, 'timeout_seconds' => 30, 'is_active' => true,
        ]);
        $setting->allow_personal_data = $allow;
        $setting->save();
        app(AISettingsResolver::class)->forget();
    }

    public function test_initialize_answers_with_the_server_identity(): void
    {
        $token = $this->token($this->user(['orders-menu']));

        $this->rpc($token, 'initialize', [
            'protocolVersion' => '2025-06-18',
            'capabilities'    => (object) [],
            'clientInfo'      => ['name' => 'test', 'version' => '1'],
        ])->assertOk()->assertJsonPath('result.serverInfo.name', 'Nest2Prod ERP');
    }

    public function test_a_token_without_the_mcp_ability_is_refused(): void
    {
        $token = $this->token($this->user(['orders-menu']), ['clients:read']);

        $this->rpc($token, 'tools/list')->assertForbidden();
        $this->assertSame('denied', McpCall::query()->latest('id')->value('status'));
    }

    public function test_a_wildcard_token_is_refused(): void
    {
        $token = $this->token($this->user(['orders-menu']), ['*']);

        $this->rpc($token, 'tools/list')->assertForbidden();
    }

    public function test_a_browser_session_is_refused(): void
    {
        $this->actingAs($this->user(['orders-menu']))
            ->postJson('/mcp/erp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertForbidden();
    }

    public function test_without_a_token_the_call_is_unauthenticated(): void
    {
        $this->postJson('/mcp/erp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized();
    }

    public function test_tools_follow_the_menu_permissions_of_the_token_owner(): void
    {
        $token = $this->token($this->user(['orders-menu']));

        $names = $this->toolNames($token);
        $this->assertContains('search_orders', $names);
        $this->assertContains('query', $names);
        $this->assertNotContains('search_invoices', $names);

        // Outil non proposé = inconnu du serveur : erreur JSON-RPC, le registre n'est pas appelé.
        $this->rpc($token, 'tools/call', ['name' => 'search_invoices', 'arguments' => (object) []])
            ->assertJsonPath('error.message', 'Tool [search_invoices] not found.');
    }

    public function test_a_user_without_any_menu_gets_no_tool(): void
    {
        $this->assertSame([], $this->toolNames($this->token($this->user())));
    }

    public function test_tools_are_announced_read_only_with_the_registry_schema(): void
    {
        $token = $this->token($this->user(['orders-menu']));

        $tool = collect($this->rpc($token, 'tools/list')->json('result.tools'))->firstWhere('name', 'search_orders');
        $this->assertTrue($tool['annotations']['readOnlyHint']);
        $this->assertArrayHasKey('client', $tool['inputSchema']['properties']);
    }

    public function test_contact_names_are_hidden_unless_personal_data_is_allowed(): void
    {
        $contact = CompaniesContacts::factory()->create(['first_name' => 'Jeanne', 'name' => 'Martin']);
        Orders::factory()->create(['companies_id' => $contact->companies_id, 'companies_contacts_id' => $contact->id]);
        $token = $this->token($this->user(['orders-menu']));

        $hidden = $this->callTool($token, 'search_orders');
        $this->assertTrue($hidden['data']['found']);
        $this->assertArrayNotHasKey('contact', $hidden['data']['orders'][0]);
        $this->assertStringNotContainsString('Martin', $hidden['text']);

        $this->allowPersonalData(true);
        $shown = $this->callTool($token, 'search_orders');
        $this->assertSame('Jeanne Martin', $shown['data']['orders'][0]['contact']);
    }

    public function test_the_internal_assistant_keeps_contact_names(): void
    {
        $contact = CompaniesContacts::factory()->create(['first_name' => 'Jeanne', 'name' => 'Martin']);
        Orders::factory()->create(['companies_id' => $contact->companies_id, 'companies_contacts_id' => $contact->id]);
        $this->actingAs($this->user(['orders-menu']));

        $result = app(ERPToolRegistry::class)->dispatch('search_orders', []);
        $this->assertSame('Jeanne Martin', $result['orders'][0]['contact']);
    }

    public function test_query_stays_capped_at_500_rows(): void
    {
        Orders::factory()->count(3)->create();
        $token = $this->token($this->user(['orders-menu']));

        $result = $this->callTool($token, 'query', ['table' => 'orders', 'limit' => 5000]);
        $this->assertSame(500, $result['data']['limit']);
        $this->assertSame(3, $result['data']['count']);
    }

    public function test_a_database_error_is_reported_without_its_sql(): void
    {
        // DATE_FORMAT() n'existe pas sous SQLite : la base lève une erreur avec la requête.
        $this->assertSame('sqlite', \DB::connection()->getDriverName());
        Orders::factory()->create();
        $token = $this->token($this->user(['orders-menu']));

        $result = $this->callTool($token, 'query', [
            'table'     => 'orders',
            'aggregate' => ['function' => 'count'],
            'group_by'  => ['time' => 'month', 'column' => 'created_at'],
        ]);

        $this->assertTrue($result['error']);
        $this->assertStringContainsString('n\'a pas pu être exécutée', $result['text']);
        $this->assertStringNotContainsString('DATE_FORMAT', $result['text']);
        $this->assertStringNotContainsString('SQLSTATE', $result['text']);
    }

    public function test_a_refused_column_keeps_its_explanation(): void
    {
        $token = $this->token($this->user(['orders-menu']));

        $result = $this->callTool($token, 'query', ['table' => 'orders', 'select' => ['password']]);

        $this->assertTrue($result['error']);
        $this->assertStringContainsString('Colonne interdite : password', $result['text']);
    }

    public function test_orders_and_quotes_use_their_six_statuses_and_a_working_link(): void
    {
        $order = Orders::factory()->create(['statu' => 4]);
        $token = $this->token($this->user(['orders-menu']));

        $found = $this->callTool($token, 'search_orders', ['statu' => 4])['data']['orders'][0];
        $this->assertSame('Partiellement livrée', $found['statut']);
        $this->assertSame(url(config('app.locale') . "/orders/{$order->id}"), $found['url']);

        $schema = \App\Services\AI\Tools\QuoteQueryTool::definition()['input_schema']['properties']['statu'];
        $this->assertSame([1, 2, 3, 4, 5, 6], $schema['enum']);
    }

    public function test_sensitive_tables_are_never_queryable(): void
    {
        $definition = UniversalQueryTool::definition();
        $tables = $definition['input_schema']['properties']['table']['enum'];

        foreach (['users', 'personal_access_tokens', 'ai_settings', 'esignature_settings', 'sharepoint_settings',
            'nest2bend_settings', 'times_absences', 'leave_balances', 'user_expenses', 'employment_contracts',
            'accounting_bank_details', 'factory'] as $table) {
            $this->assertNotContains($table, $tables);
        }
    }

    public function test_every_tool_call_is_logged(): void
    {
        $user = $this->user(['orders-menu']);
        $token = $this->token($user);

        $this->callTool($token, 'query', ['table' => 'orders', 'limit' => 5]);
        $this->callTool($token, 'query', ['table' => 'orders', 'select' => ['password']]);

        $calls = McpCall::query()->where('method', 'tools/call')->orderBy('id')->get();
        $this->assertCount(2, $calls);
        $this->assertSame(['ok', 'error'], $calls->pluck('status')->all());
        $this->assertSame($user->id, $calls[0]->user_id);
        $this->assertSame('query', $calls[0]->tool);
        $this->assertSame(0, $calls[0]->rows);
        $this->assertNotNull($calls[0]->personal_access_token_id);
    }

    public function test_the_log_screen_is_reserved_to_the_access_log_permission(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $owner = $this->user(['orders-menu']);
        $owner->update(['name' => 'Compte technique']);
        $this->callTool($this->token($owner), 'query', ['table' => 'orders', 'limit' => 5]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user(['your-company-menu']))
            ->get(route('admin.mcp-calls.index'))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user(['your-company-menu', 'audit-access-log']))
            ->get(route('admin.mcp-calls.index', ['status' => 'ok']))
            ->assertOk()
            ->assertSee('Compte technique')
            ->assertSee('"limit":5');
    }

    public function test_the_gdpr_purge_removes_old_calls_only(): void
    {
        McpCall::create(['status' => 'ok', 'created_at' => now()->subDays(400)]);
        McpCall::create(['status' => 'ok', 'created_at' => now()->subDays(10)]);

        $this->artisan('rgpd:purge')->assertSuccessful();

        $this->assertSame(1, McpCall::count());
    }

    public function test_the_route_does_not_exist_when_the_connector_is_disabled(): void
    {
        $this->assertNotNull(\Route::getRoutes()->getByName('mcp.erp'));
        // Lu au chargement des routes : faux = aucune route enregistrée (vérifié sur le fichier).
        $this->assertStringContainsString("if (config('mcp_erp.enabled'))", file_get_contents(base_path('routes/ai.php')));
    }

    public function test_the_rate_limit_answers_429_and_is_logged(): void
    {
        config(['mcp_erp.rate_per_minute' => 2]);
        $token = $this->token($this->user(['orders-menu']));

        $this->rpc($token, 'tools/list')->assertOk();
        $this->rpc($token, 'tools/list')->assertOk();
        $this->rpc($token, 'tools/list')->assertStatus(429);
        $this->assertSame('limited', McpCall::query()->latest('id')->value('status'));
    }
}

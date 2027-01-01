<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * AKAR-2027-140 : un compte suspendu (`banned_until` dans le futur) ne se sert plus de
 * ses jetons d'API ni du connecteur MCP. `CheckBanned` ne couvrait que le groupe web.
 * Les jetons ne sont pas supprimés : ils resservent à la fin de la suspension.
 */
class SuspendedUserTokenTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('quotes-menu', 'web'));

        return $user;
    }

    private function apiGet(string $token, string $uri)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson($uri);
    }

    private function mcp(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept'        => 'application/json, text/event-stream',
        ])->postJson('/mcp/erp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []]);
    }

    public function test_a_suspended_user_token_is_refused_on_the_api(): void
    {
        $user  = $this->user();
        $token = $user->createToken('n4q', ['quotes:read'])->plainTextToken;

        $this->apiGet($token, '/api/quote')->assertOk();

        $user->forceFill(['banned_until' => now()->addDays(3)])->save();
        $this->apiGet($token, '/api/quote')->assertUnauthorized();

        // Fin de la suspension : le même jeton resservira.
        $user->forceFill(['banned_until' => now()->subMinute()])->save();
        $this->apiGet($token, '/api/quote')->assertOk();
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_a_suspended_user_token_is_refused_by_the_mcp_server(): void
    {
        if (! config('mcp_erp.enabled')) {
            $this->markTestSkipped('Connecteur MCP désactivé.');
        }
        $user  = $this->user();
        $token = $user->createToken('mcp', ['mcp:read'])->plainTextToken;

        $this->mcp($token)->assertOk();

        $user->forceFill(['banned_until' => now()->addYear()])->save();
        $this->mcp($token)->assertUnauthorized();
    }

    public function test_suspension_dates(): void
    {
        $user = new User();
        $this->assertFalse($user->isSuspended());
        $user->banned_until = now()->addHour();
        $this->assertTrue($user->isSuspended());
        $user->banned_until = now()->subHour()->toDateTimeString();
        $this->assertFalse($user->isSuspended());
    }
}

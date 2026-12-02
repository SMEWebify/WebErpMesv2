<?php

namespace Tests\Feature\Api;

use App\Models\Integrations\IntegrationDelivery;
use App\Models\Integrations\IntegrationEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Entretien de l'API : purge du journal des échanges et en-têtes CORS utiles à une
 * page web (Idempotency-Key accepté, limite d'appels lisible).
 */
class ApiMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private function delivery(IntegrationEndpoint $endpoint, int $daysAgo): IntegrationDelivery
    {
        $delivery = IntegrationDelivery::create([
            'integration_endpoint_id' => $endpoint->id,
            'direction'   => IntegrationDelivery::DIRECTION_OUT,
            'event_id'    => (string) Str::uuid(),
            'event_type'  => 'quote.created',
            'payload'     => [],
            'occurred_at' => now()->subDays($daysAgo),
        ]);
        $delivery->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $delivery;
    }

    public function test_old_deliveries_are_purged_and_recent_ones_kept(): void
    {
        $endpoint = IntegrationEndpoint::create([
            'name' => 'Webhook', 'system_code' => 'fao-exemple', 'direction' => IntegrationEndpoint::DIRECTION_OUTBOUND,
            'url' => 'https://hooks.exemple.test', 'auth_method' => IntegrationEndpoint::AUTH_NONE,
            'verify_ssl' => true, 'is_active' => true,
        ]);
        $old = $this->delivery($endpoint, 45);
        $recent = $this->delivery($endpoint, 5);

        $this->artisan('wem:integrations:prune-deliveries', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(2, IntegrationDelivery::count());

        $this->artisan('wem:integrations:prune-deliveries')->assertSuccessful();
        $this->assertNull(IntegrationDelivery::find($old->id));
        $this->assertNotNull(IntegrationDelivery::find($recent->id));
    }

    public function test_a_browser_may_send_an_idempotency_key_and_read_the_rate_limit(): void
    {
        config(['cors.allowed_origins' => ['https://app.exemple.fr']]);

        $this->options('/api/quote', [], [
            'Origin'                         => 'https://app.exemple.fr',
            'Access-Control-Request-Method'  => 'POST',
            'Access-Control-Request-Headers' => 'idempotency-key, content-type, authorization',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://app.exemple.fr');

        $this->getJson('/api/clients', ['Origin' => 'https://app.exemple.fr'])
            ->assertHeader('Access-Control-Expose-Headers');
    }
}

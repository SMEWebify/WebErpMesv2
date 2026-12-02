<?php

namespace Tests\Feature\Api;

use App\Models\Integrations\IntegrationDelivery;
use App\Models\Integrations\IntegrationEndpoint;
use App\Models\User;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Webhooks sortants : un événement métier part signé vers les endpoints abonnés,
 * avec réessais, journal et relance ; le MES (système réservé) n'en reçoit aucun.
 */
class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'webhook-secret';
    private const URL = 'https://hooks.exemple.test/erp';

    private function endpoint(array $events, array $override = []): IntegrationEndpoint
    {
        return IntegrationEndpoint::create(array_replace([
            'name'          => 'Logiciel de chiffrage',
            'system_code'   => 'fao-exemple',
            'direction'     => IntegrationEndpoint::DIRECTION_OUTBOUND,
            'url'           => self::URL,
            'auth_method'   => IntegrationEndpoint::AUTH_HMAC,
            'hmac_secret'   => self::SECRET,
            'verify_ssl'    => true,
            'events'        => $events,
            'is_active'     => true,
            'retry_max'     => 2,
            'retry_backoff' => [1, 1],
        ], $override));
    }

    private function sent(string $eventType): \Illuminate\Support\Collection
    {
        return collect(Http::recorded())->filter(fn ($pair) => $pair[0]->header('X-Event-Type') === [$eventType]);
    }

    public function test_a_subscribed_event_is_sent_signed(): void
    {
        Http::fake([self::URL => Http::response('', 204)]);
        $this->endpoint(['quote.accepted']);
        $quote = Quotes::factory()->create(['statu' => 1]);

        $quote->update(['statu' => 3]);

        Http::assertSent(function (ClientRequest $request) use ($quote) {
            $timestamp = $request->header('X-Timestamp')[0] ?? '';
            $expected = hash_hmac('sha256', $timestamp . '.' . $request->body(), self::SECRET);
            $body = json_decode($request->body(), true);

            return $request->url() === self::URL
                && $request->header('X-Signature-256') === [$expected]
                && $body['event_type'] === 'quote.accepted'
                && $body['event_id'] === ($request->header('X-Event-Id')[0] ?? null)
                && $body['data']['id'] === $quote->id
                && $body['data']['statu'] === 3
                && str_ends_with($body['data']['api_url'], '/api/quote/' . $quote->id);
        });

        $delivery = IntegrationDelivery::sole();
        $this->assertNotNull($delivery->processed_at);
        $this->assertSame(204, (int) $delivery->http_status);
    }

    public function test_unsubscribed_events_are_not_sent(): void
    {
        Http::fake([self::URL => Http::response('', 204)]);
        $this->endpoint(['invoice.paid']);

        Quotes::factory()->create()->update(['label' => 'Modifié']);

        Http::assertNothingSent();
        $this->assertSame(0, IntegrationDelivery::count());
    }

    public function test_the_mes_endpoint_never_receives_generic_webhooks(): void
    {
        Http::fake();
        // L'endpoint sortant du MES est créé par migration : on l'abonne à tout.
        IntegrationEndpoint::updateOrCreate(
            ['system_code' => 'n2p', 'direction' => IntegrationEndpoint::DIRECTION_OUTBOUND],
            ['name' => 'Nest2Prod MES', 'url' => self::URL, 'auth_method' => IntegrationEndpoint::AUTH_HMAC,
             'hmac_secret' => self::SECRET, 'verify_ssl' => true, 'events' => ['*'], 'is_active' => true],
        );

        Quotes::factory()->create()->update(['statu' => 3]);

        Http::assertNothingSent();
    }

    public function test_a_failing_receiver_is_retried_then_left_undelivered(): void
    {
        Http::fake([self::URL => Http::response('down', 500)]);
        $this->endpoint(['quote.created']);

        Quotes::factory()->create();

        // 1 envoi + retry_max (2) réessais, toujours le même event_id.
        $this->assertCount(3, $this->sent('quote.created'));
        $this->assertCount(1, $this->sent('quote.created')->map(fn ($p) => $p[0]->header('X-Event-Id')[0])->unique());

        $delivery = IntegrationDelivery::sole();
        $this->assertNull($delivery->processed_at);
        $this->assertSame(3, (int) $delivery->attempts);
        $this->assertStringStartsWith('http_500', $delivery->error);
    }

    public function test_an_undelivered_webhook_can_be_replayed_from_the_admin(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckUserRole::class, \App\Http\Middleware\CheckFactory::class]);
        Http::fake([self::URL => Http::sequence()->push('down', 500)->push('down', 500)->push('down', 500)->push('', 204)]);
        $endpoint = $this->endpoint(['quote.created']);
        Quotes::factory()->create();
        $delivery = IntegrationDelivery::sole();
        $this->assertNull($delivery->processed_at);

        Permission::firstOrCreate(['name' => 'your-company-menu', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->givePermissionTo('your-company-menu');

        $this->actingAs($admin)
            ->post(route('admin.integrations.endpoints.deliveries.replay', [$endpoint, $delivery]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($delivery->fresh()->processed_at);
    }

    public function test_an_invoice_marked_paid_is_sent(): void
    {
        Http::fake([self::URL => Http::response('', 200)]);
        $this->endpoint(['invoice.paid']);
        $invoice = Invoices::factory()->create(['statu' => 1]);

        $invoice->update(['statu' => 5]);

        $this->assertCount(1, $this->sent('invoice.paid'));
    }

    public function test_nothing_is_recorded_without_any_endpoint(): void
    {
        Http::fake();

        Quotes::factory()->create()->update(['statu' => 3]);

        $this->assertSame(0, IntegrationDelivery::count());
        Http::assertNothingSent();
    }
}

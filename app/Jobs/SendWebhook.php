<?php

namespace App\Jobs;

use App\Models\Integrations\IntegrationDelivery;
use App\Models\Integrations\IntegrationEndpoint;
use App\Services\Integrations\Webhooks\WebhookDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Envoi d'un webhook sortant (une livraison de `integration_deliveries`).
 *
 * Corps = enveloppe JSON exacte, signée HMAC-SHA256 hex de « {timestamp}.{corps} » avec
 * le secret de l'endpoint (en-têtes `timestamp_header` / `hmac_header`, défauts
 * X-Timestamp / X-Signature-256), plus X-Event-Id et X-Event-Type. Réponse 2xx = livré ;
 * sinon réessai selon `retry_max` / `retry_backoff` de l'endpoint, puis échec journalisé.
 * Le même event_id est renvoyé à chaque essai : le destinataire dédoublonne.
 */
class SendWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const TIMEOUT = 15;

    public int $tries = 1;

    public function __construct(public int $deliveryId)
    {
    }

    public function handle(): void
    {
        $delivery = IntegrationDelivery::find($this->deliveryId);
        $endpoint = $delivery?->endpoint;
        if (! $delivery || ! $endpoint || $delivery->processed_at !== null) {
            return;
        }

        $body = WebhookDispatcher::envelope($delivery);
        $timestamp = time();
        $started = microtime(true);

        try {
            $response = Http::timeout(self::TIMEOUT)
                ->withHeaders($this->headers($endpoint, $delivery, $timestamp, $body))
                ->withOptions(['verify' => (bool) $endpoint->verify_ssl])
                ->withBody($body, 'application/json')
                ->post($endpoint->url);
        } catch (Throwable $e) {
            $this->fail($delivery, $endpoint, Str::limit($e->getMessage(), 500), null);

            return;
        }

        if ($response->successful()) {
            $delivery->markProcessed($response->status(), Str::limit($response->body(), 2000), (int) ((microtime(true) - $started) * 1000));
            $endpoint->update(['last_success_at' => now(), 'last_error_at' => null, 'last_error_message' => null]);

            return;
        }

        $this->fail($delivery, $endpoint, 'http_' . $response->status() . ': ' . Str::limit($response->body(), 500), $response->status());
    }

    /** @return array<string, string> */
    public function headers(IntegrationEndpoint $endpoint, IntegrationDelivery $delivery, int $timestamp, string $body): array
    {
        $headers = [
            'Accept'       => 'application/json',
            'X-Event-Id'   => $delivery->event_id,
            'X-Event-Type' => $delivery->event_type,
        ];

        if (! empty($endpoint->hmac_secret)) {
            $headers[$endpoint->timestamp_header ?: 'X-Timestamp'] = (string) $timestamp;
            $headers[$endpoint->hmac_header ?: 'X-Signature-256'] = hash_hmac('sha256', $timestamp . '.' . $body, $endpoint->hmac_secret);
        }
        if ($endpoint->requiresBearer() && ! empty($endpoint->bearer_token)) {
            $headers['Authorization'] = 'Bearer ' . $endpoint->bearer_token;
        }

        return $headers;
    }

    /** Échec d'un essai : journalisé, puis nouvel essai plus tard tant qu'il en reste. */
    private function fail(IntegrationDelivery $delivery, IntegrationEndpoint $endpoint, string $error, ?int $status): void
    {
        $attempt = (int) ($delivery->attempts ?? 0) + 1;
        $delivery->forceFill(['error' => $error, 'http_status' => $status, 'attempts' => $attempt])->save();
        $endpoint->update(['last_error_at' => now(), 'last_error_message' => Str::limit($error, 500)]);

        $backoff = (array) ($endpoint->retry_backoff ?: IntegrationEndpoint::DEFAULT_RETRY_BACKOFF);
        if ($attempt <= (int) $endpoint->retry_max) {
            $delay = (int) ($backoff[min($attempt - 1, count($backoff) - 1)] ?? 60);
            self::dispatch($delivery->id)->delay(now()->addSeconds($delay));
        }
    }
}

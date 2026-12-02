<?php

namespace App\Services\Integrations\Webhooks;

use App\Jobs\SendWebhook;
use App\Models\Integrations\IntegrationDelivery;
use App\Models\Integrations\IntegrationEndpoint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Webhooks sortants : un événement métier (`quote.accepted`, `invoice.paid`…) est
 * envoyé à chaque endpoint sortant actif qui y est abonné. Une livraison par
 * endpoint, journalisée dans `integration_deliveries`, envoyée en file par
 * SendWebhook (signature HMAC, réessais, rejeu depuis l'administration).
 *
 * Les endpoints réservés (Nest2Prod MES, `integrations.webhooks.reserved_systems`)
 * ne reçoivent jamais ces événements : leurs envois restent ceux de N2PClient.
 * Aucune requête quand aucun endpoint n'est abonné (liste gardée en cache).
 */
class WebhookDispatcher
{
    public const CACHE_KEY = 'webhooks.subscriptions';

    /** Enregistre et met en file l'événement, après la validation de la transaction en cours. */
    public function dispatch(string $eventType, array $data): void
    {
        if (! array_key_exists($eventType, $this->events())) {
            return;
        }

        $endpoints = $this->subscribers($eventType);
        if ($endpoints->isEmpty()) {
            return;
        }

        $occurredAt = now();
        DB::afterCommit(function () use ($endpoints, $eventType, $data, $occurredAt) {
            foreach ($endpoints as $endpoint) {
                $delivery = IntegrationDelivery::create([
                    'integration_endpoint_id' => $endpoint->id,
                    'direction'   => IntegrationDelivery::DIRECTION_OUT,
                    'event_id'    => (string) Str::uuid(),
                    'event_type'  => $eventType,
                    'payload'     => $data,
                    'occurred_at' => $occurredAt,
                    'error'       => 'queued',
                ]);

                SendWebhook::dispatch($delivery->id);
            }
        });
    }

    /** @return array<string, string> événement => libellé */
    public function events(): array
    {
        return collect(config('integrations.webhooks.events', []))->collapse()->all();
    }

    /** Endpoints abonnés à l'événement (liste en cache, vidée à chaque enregistrement d'endpoint). */
    public function subscribers(string $eventType): Collection
    {
        $map = Cache::remember(self::CACHE_KEY, 300, fn () => IntegrationEndpoint::active()
            ->outbound()
            ->whereNotIn('system_code', (array) config('integrations.webhooks.reserved_systems', []))
            ->whereNotNull('url')
            ->get(['id', 'events'])
            ->map(fn ($e) => ['id' => $e->id, 'events' => (array) $e->events])
            ->all());

        $ids = collect($map)
            ->filter(fn ($e) => in_array($eventType, $e['events'], true) || in_array('*', $e['events'], true))
            ->pluck('id');

        return $ids->isEmpty() ? collect() : IntegrationEndpoint::whereIn('id', $ids)->get();
    }

    public static function forgetSubscriptions(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Enveloppe envoyée (corps exact signé) : event_id, event_type, occurred_at, data.
     */
    public static function envelope(IntegrationDelivery $delivery): string
    {
        return json_encode([
            'event_id'    => $delivery->event_id,
            'event_type'  => $delivery->event_type,
            'occurred_at' => $delivery->occurred_at?->toIso8601String(),
            'data'        => $delivery->payload,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

<?php

namespace App\Observers;

use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Services\Integrations\Webhooks\WebhookDispatcher;
use Illuminate\Database\Eloquent\Model;

/**
 * Événements métier des webhooks sortants, déclenchés par les modèles :
 * quote.created / updated / accepted (statut 3), order.created / updated,
 * delivery.created, invoice.created / paid (statut 5). Trames de devis ignorées.
 *
 * `data` reste court (identifiants, code, statut, client) : le destinataire relit le
 * document par l'API (`api_url`). Une écriture de masse (`Model::where()->update()`)
 * ne déclenche rien, comme pour les autres observateurs.
 */
class WebhookObserver
{
    public function __construct(private readonly WebhookDispatcher $webhooks)
    {
    }

    public function created(Model $model): void
    {
        if ($type = $this->type($model)) {
            $this->webhooks->dispatch("$type.created", $this->data($model, $type));
        }
    }

    public function updated(Model $model): void
    {
        $type = $this->type($model);
        if ($type === null) {
            return;
        }

        if (in_array($type, ['quote', 'order'], true)) {
            $this->webhooks->dispatch("$type.updated", $this->data($model, $type));
        }
        if ($type === 'quote' && $model->wasChanged('statu') && (int) $model->statu === 3) {
            $this->webhooks->dispatch('quote.accepted', $this->data($model, $type));
        }
        if ($type === 'invoice' && $model->wasChanged('statu') && (int) $model->statu === 5) {
            $this->webhooks->dispatch('invoice.paid', $this->data($model, $type));
        }
    }

    private function type(Model $model): ?string
    {
        return match (true) {
            $model instanceof Quotes    => $model->is_template ? null : 'quote',
            $model instanceof Orders    => 'order',
            $model instanceof Deliverys => 'delivery',
            $model instanceof Invoices  => 'invoice',
            default                     => null,
        };
    }

    /** @return array<string, mixed> */
    private function data(Model $model, string $type): array
    {
        $data = [
            'id'                 => $model->getKey(),
            'code'               => $model->code,
            'label'              => $model->label,
            'statu'              => $model->statu !== null ? (int) $model->statu : null,
            'companies_id'       => $model->companies_id,
            'customer_reference' => $model->customer_reference,
            'updated_at'         => $model->updated_at?->toIso8601String(),
        ];

        $data += match ($type) {
            'quote'    => ['external_system' => $model->external_system, 'external_id' => $model->external_id,
                           'api_url' => route('api.quote.show', $model->getKey())],
            'order'    => ['quotes_id' => $model->quotes_id, 'api_url' => route('api.order.show', $model->getKey())],
            'delivery' => ['order_id' => $model->order_id, 'api_url' => route('api.deliveries.show', $model->getKey())],
            'invoice'  => ['order_id' => $model->order_id, 'invoice_type' => $model->invoice_type,
                           'api_url' => route('api.invoices.show', $model->getKey())],
        };

        return $data;
    }
}

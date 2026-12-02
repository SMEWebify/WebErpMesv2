<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bon de livraison pour l'API (capacité deliveries:read) : en-tête et lignes, sans
 * commentaire interne. Une ligne renvoie à sa ligne de commande (order_line_id).
 *
 * @mixin \App\Models\Workflow\Deliverys
 */
class DeliveryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                     => $this->id,
            'uuid'                   => $this->uuid,
            'code'                   => $this->code,
            'label'                  => $this->label,
            'customer_reference'     => $this->customer_reference,
            'tracking_number'        => $this->tracking_number,
            'statu'                  => $this->statu,
            'companies_id'           => $this->companies_id,
            'companies_contacts_id'  => $this->companies_contacts_id,
            'companies_addresses_id' => $this->companies_addresses_id,
            'order_id'               => $this->order_id,
            'created_at'             => $this->created_at?->toIso8601String(),
            'updated_at'             => $this->updated_at?->toIso8601String(),
            'lines'                  => $this->whenLoaded('DeliveryLines', fn () => $this->DeliveryLines->map(fn ($line) => [
                'id'            => $line->id,
                'ordre'         => $line->ordre,
                'order_line_id' => $line->order_line_id,
                'code'          => $line->OrderLine?->code,
                'label'         => $line->OrderLine?->label,
                'qty'           => $line->qty,
                'statu'         => $line->statu,
            ])->values()),
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Facture pour l'API (capacité invoices:read) : en-tête, lignes et totaux recalculés
 * depuis les lignes (HT après remise, TVA au taux de chaque ligne), sans commentaire
 * interne ni écriture comptable. `invoice_type` : 1 facture, 4 acompte (proforma et
 * avoirs ont d'autres types).
 *
 * @mixin \App\Models\Workflow\Invoices
 */
class InvoiceResource extends JsonResource
{
    public function toArray($request): array
    {
        $lines = $this->relationLoaded('invoiceLines') ? $this->invoiceLines : collect();
        $net = fn ($l) => (float) $l->qty * (float) $l->unit_price * (1 - (float) $l->discount / 100);
        $totalHt = round($lines->sum($net), 2);
        $totalVat = round($lines->sum(fn ($l) => $net($l) * (float) $l->vat_rate / 100), 2);

        return [
            'id'                     => $this->id,
            'uuid'                   => $this->uuid,
            'code'                   => $this->code,
            'label'                  => $this->label,
            'customer_reference'     => $this->customer_reference,
            'invoice_type'           => $this->invoice_type,
            'statu'                  => $this->statu,
            'companies_id'           => $this->companies_id,
            'companies_contacts_id'  => $this->companies_contacts_id,
            'companies_addresses_id' => $this->companies_addresses_id,
            'order_id'               => $this->order_id,
            'due_date'               => $this->due_date,
            'payment_date'           => $this->payment_date,
            'created_at'             => $this->created_at?->toIso8601String(),
            'updated_at'             => $this->updated_at?->toIso8601String(),
            'total_ht'               => $this->relationLoaded('invoiceLines') ? $totalHt : null,
            'total_vat'              => $this->relationLoaded('invoiceLines') ? $totalVat : null,
            'total_ttc'              => $this->relationLoaded('invoiceLines') ? round($totalHt + $totalVat, 2) : null,
            'lines'                  => $this->whenLoaded('invoiceLines', fn () => $this->invoiceLines->map(fn ($line) => [
                'id'               => $line->id,
                'ordre'            => $line->ordre,
                'order_line_id'    => $line->order_line_id,
                'delivery_line_id' => $line->delivery_line_id,
                'code'             => $line->code,
                'label'            => $line->label,
                'qty'              => $line->qty,
                'unit_price'       => $line->unit_price,
                'discount'         => $line->discount,
                'vat_rate'         => $line->vat_rate,
            ])->values()),
        ];
    }
}

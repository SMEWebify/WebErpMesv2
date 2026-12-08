<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use App\Http\Resources\TaskResource;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Workflow\QuoteLines */
class QuoteLinesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'quotes_id'             => $this->quotes_id,
            'ordre'                 => $this->ordre,
            'code'                  => $this->code,
            'ind'                   => $this->ind,
            'product_id'            => $this->product_id,
            'label'                 => $this->label,
            'equipment_tag'         => $this->equipment_tag,
            'qty'                   => $this->qty,
            'methods_units_id'      => $this->methods_units_id,
            'selling_price'         => $this->selling_price,
            'discount'              => $this->discount,
            'accounting_vats_id'    => $this->accounting_vats_id,
            'delivery_date'         => $this->delivery_date,
            'statu'                 => $this->statu,
            'use_calculated_price'  => $this->use_calculated_price,
            'line_type'             => $this->line_type ?? 'article',
            'hide_on_pdf'           => (bool) $this->hide_on_pdf,
            'pdf_package'           => (int) $this->pdf_package,
            'detail'                => $this->whenLoaded('QuoteLineDetails'),
            'tasks'                 => TaskResource::collection($this->whenLoaded('Task')),
            // Sous-ensembles rattachés à la ligne (arborescence complète). Format
            // minimal (id, ordre, code, label, sub_assemblies) : l'appelant a déjà
            // tout le reste côté payload, il lui manque surtout les ids pour pouvoir
            // déposer ses fichiers sur chaque SA (fileable_type=sub-assembly).
            'sub_assemblies'        => SubAssemblyApiResource::collection($this->whenLoaded('SubAssembly')),
            'created_at'            => $this->created_at,
            'updated_at'            => $this->updated_at,
        ];
    }
}

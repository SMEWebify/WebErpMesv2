<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sortie API d'un sous-ensemble : l'appelant (logiciel de chiffrage) a besoin
 * de l'id et du chemin d'ordre pour retrouver un SA qu'il a envoyé, afin d'y
 * déposer ensuite ses fichiers (DXF, SVG, picture) via /api/files/json/store
 * avec fileable_type=sub-assembly, fileable_id=<id>.
 *
 * Volontairement minimal : code / label pour la lecture humaine, tout le reste
 * (qty, prix, détail, tâches) est connu de l'appelant puisqu'il l'a envoyé.
 *
 * Récursif : `sub_assemblies` liste les enfants directs avec la même forme.
 * La profondeur est bornée par `SubAssemblyTree::MAX_DEPTH` à l'écriture.
 *
 * @mixin \App\Models\Planning\SubAssembly
 */
class SubAssemblyApiResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'ordre'          => $this->ordre,
            'code'           => $this->code,
            'label'          => $this->label,
            'sub_assemblies' => self::collection($this->whenLoaded('SubAssembly')),
        ];
    }
}

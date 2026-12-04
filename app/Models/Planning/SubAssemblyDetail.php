<?php

namespace App\Models\Planning;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Détails techniques d'un sous-ensemble : symétrique à QuoteLineDetails /
 * OrderLineDetails. Cotes, matière, plans CAO/CAM (chemins hors GED),
 * commentaires, exigences client. Un détail par sous-ensemble, créé à la
 * demande (relation hasOne).
 */
class SubAssemblyDetail extends Model
{
    use HasFactory;

    protected $fillable = [
        'sub_assemblies_id',
        'x_size',
        'y_size',
        'z_size',
        'x_oversize',
        'y_oversize',
        'z_oversize',
        'diameter',
        'diameter_oversize',
        'material',
        'thickness',
        'finishing',
        'weight',
        'bend_count',
        'material_loss_rate',
        'cad_file',
        'cam_file',
        'cad_file_path',
        'cam_file_path',
        'picture',
        'internal_comment',
        'external_comment',
        'custom_requirements',
    ];

    protected $casts = [
        'custom_requirements' => 'array',
    ];

    public function SubAssembly()
    {
        return $this->belongsTo(SubAssembly::class, 'sub_assemblies_id');
    }
}

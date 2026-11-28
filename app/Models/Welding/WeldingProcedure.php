<?php

namespace App\Models\Welding;

use App\Models\File;
use App\Models\Planning\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Mode opératoire de soudage (DMOS / WPS), appuyé sur un QMOS (WPQR) cité par
 * sa référence. Jamais supprimé : un mode opératoire cité par des opérations
 * ou des pointages se désactive.
 */
class WeldingProcedure extends Model
{
    use LogsActivity;

    /** Champs du domaine de validité, partagés avec la qualification. */
    public const RANGE_FIELDS = [
        'process', 'joint_type', 'material_group', 'filler_material',
        'thickness_min', 'thickness_max', 'diameter_min', 'positions',
    ];

    protected $fillable = [
        'code', 'revision', 'label', 'standard', 'wpqr_reference',
        'process', 'joint_type', 'material_group', 'filler_material',
        'thickness_min', 'thickness_max', 'diameter_min', 'positions',
        'comment', 'active',
    ];

    protected $casts = [
        'thickness_min' => 'float',
        'thickness_max' => 'float',
        'diameter_min'  => 'float',
        'active'        => 'boolean',
    ];

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'welding_procedure_id');
    }

    public function files(): MorphToMany
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** « DMOS-135-01 ind. B » */
    public function reference(): string
    {
        return trim($this->code . (filled($this->revision) ? ' ' . __('welding.revision_short', ['revision' => $this->revision]) : ''));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

<?php

namespace App\Models\Welding;

use App\Models\File;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Qualification d'un soudeur (EN ISO 9606) et son domaine de validité.
 * Jamais supprimée : une qualification retirée passe `active` à faux.
 * L'état (valide, à confirmer, échue…) est calculé par
 * App\Services\Welding\WelderQualifications, jamais stocké.
 */
class WelderQualification extends Model
{
    use LogsActivity;

    protected $fillable = [
        'user_id', 'standard', 'designation',
        'process', 'product_form', 'joint_type', 'material_group', 'filler_material',
        'thickness_min', 'thickness_max', 'diameter_min', 'positions',
        'certificate_number', 'examiner', 'qualified_at', 'expires_at',
        'comment', 'active',
    ];

    protected $casts = [
        'thickness_min' => 'float',
        'thickness_max' => 'float',
        'diameter_min'  => 'float',
        'qualified_at'  => 'date',
        'expires_at'    => 'date',
        'active'        => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(WelderQualificationConfirmation::class)->orderByDesc('confirmed_on')->orderByDesc('id');
    }

    public function latestConfirmation(): HasOne
    {
        return $this->hasOne(WelderQualificationConfirmation::class)->ofMany([
            'confirmed_on' => 'max',
            'id'           => 'max',
        ]);
    }

    public function files(): MorphToMany
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    /** « 135 P BW FM1 S t3-20 PA PB » quand aucune désignation n'est saisie. */
    public function summary(): string
    {
        if (filled($this->designation)) {
            return $this->designation;
        }

        $thickness = $this->thickness_min !== null || $this->thickness_max !== null
            ? 't' . ($this->thickness_min !== null ? rtrim(rtrim(number_format($this->thickness_min, 2, '.', ''), '0'), '.') : '') . '-'
                . ($this->thickness_max !== null ? rtrim(rtrim(number_format($this->thickness_max, 2, '.', ''), '0'), '.') : '')
            : null;

        return trim(implode(' ', array_filter([
            $this->process, $this->product_form, $this->joint_type, $this->material_group,
            $this->filler_material, $thickness, $this->positions,
        ], fn ($part) => filled($part))));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

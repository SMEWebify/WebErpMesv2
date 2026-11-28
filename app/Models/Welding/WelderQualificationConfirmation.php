<?php

namespace App\Models\Welding;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Confirmation semestrielle d'une qualification de soudeur (EN ISO 9606-1
 * § 9.2) : l'employeur atteste que le soudeur a soudé dans le domaine de sa
 * qualification. Écrite seulement par WelderQualifications::confirm().
 */
class WelderQualificationConfirmation extends Model
{
    protected $fillable = ['welder_qualification_id', 'confirmed_on', 'confirmed_by', 'comment'];

    protected $casts = [
        'confirmed_on' => 'date',
    ];

    public function qualification(): BelongsTo
    {
        return $this->belongsTo(WelderQualification::class, 'welder_qualification_id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}

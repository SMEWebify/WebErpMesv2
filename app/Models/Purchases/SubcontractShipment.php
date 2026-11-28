<?php

namespace App\Models\Purchases;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\File;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Bon d'envoi au sous-traitant : pièces confiées pour une opération sous-traitée
 * (type 7). Écrit par App\Services\Purchases\SubcontractShipments ; envoyé, il est
 * figé. Le retour passe par la réception de la commande d'achat.
 */
class SubcontractShipment extends Model
{
    use LogsActivity;

    public const STATU_DRAFT = 1;
    public const STATU_SHIPPED = 2;
    public const STATU_CANCELLED = 3;

    /** Champs saisis à l'écran ; code, statut, envoi et annulation sont écrits par le service. */
    public const EDITABLE = [
        'companies_addresses_id', 'companies_contacts_id', 'planned_return_date',
        'carrier', 'tracking_number', 'packages_count', 'comment',
    ];

    protected $fillable = [
        'companies_id', 'companies_addresses_id', 'companies_contacts_id', 'planned_return_date',
        'carrier', 'tracking_number', 'packages_count', 'comment', 'user_id',
    ];

    protected $casts = [
        'statu'               => 'integer',
        'packages_count'      => 'integer',
        'planned_return_date' => 'date',
        'shipped_at'          => 'datetime',
        'cancelled_at'        => 'datetime',
    ];

    public function companie(): BelongsTo
    {
        return $this->belongsTo(Companies::class, 'companies_id');
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CompaniesAddresses::class, 'companies_addresses_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CompaniesContacts::class, 'companies_contacts_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SubcontractShipmentLine::class)->orderBy('ordre')->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function shippedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipped_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function files(): MorphToMany
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    public function isDraft(): bool
    {
        return (int) $this->statu === self::STATU_DRAFT;
    }

    public function isShipped(): bool
    {
        return (int) $this->statu === self::STATU_SHIPPED;
    }

    public function isCancelled(): bool
    {
        return (int) $this->statu === self::STATU_CANCELLED;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(array_merge(self::EDITABLE, ['statu', 'shipped_at', 'shipped_by', 'cancelled_at', 'cancelled_by', 'cancel_reason']))
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

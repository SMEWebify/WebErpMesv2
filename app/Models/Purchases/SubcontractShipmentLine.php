<?php

namespace App\Models\Purchases;

use App\Models\Planning\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'un bon d'envoi : une tâche sous-traitée, le nombre de pièces envoyées
 * et leur poids. `previous_status_id` (hors $fillable) garde le statut de la tâche
 * avant l'envoi, rétabli si l'envoi est annulé.
 */
class SubcontractShipmentLine extends Model
{
    protected $fillable = [
        'subcontract_shipment_id', 'tasks_id', 'purchase_line_id', 'ordre', 'qty', 'weight_kg', 'comment',
    ];

    protected $casts = [
        'qty'       => 'integer',
        'weight_kg' => 'float',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(SubcontractShipment::class, 'subcontract_shipment_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'tasks_id');
    }

    public function purchaseLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseLines::class, 'purchase_line_id');
    }
}

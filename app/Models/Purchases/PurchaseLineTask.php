<?php

namespace App\Models\Purchases;

use App\Models\Planning\Task;
use Illuminate\Database\Eloquent\Model;

/**
 * Opération couverte par une ligne d'achat ou de demande de prix regroupée
 * (App\Services\Purchases\PurchaseTaskGrouping).
 */
class PurchaseLineTask extends Model
{
    protected $table = 'purchase_line_tasks';

    protected $fillable = ['purchase_line_id', 'purchase_quotation_line_id', 'task_id', 'qty'];

    protected $casts = ['qty' => 'float'];

    public function task()
    {
        return $this->belongsTo(Task::class, 'task_id');
    }
}

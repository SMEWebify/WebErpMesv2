<?php

namespace App\Models\Planning;

use App\Models\Planning\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Status extends Model
{
    // Fillable attributes for mass assignment
    protected $fillable= ['title', 'order'];

    public $timestamps = false;

    public function tasks()
    {
        // Phase 10 : inclure aussi les tâches rangées sous un sous-ensemble.
        // Sans ça, Status::withCount('tasks') (écran admin des statuts, Kanban)
        // sous-comptait des que la commande utilisait du multi-niveau.
        return $this->hasMany(Task::class)
                    ->orderBy('ordre')
                    ->where(function ($q) {
                        $q->whereNotNull('order_lines_id')
                          ->orWhereNotNull('sub_assembly_id');
                    });
    }
}

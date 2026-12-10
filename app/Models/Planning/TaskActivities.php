<?php

namespace App\Models\Planning;

use App\Models\User;
use App\Models\Planning\Task;
use App\Models\Methods\MethodsRessources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TaskActivities extends Model
{
    use HasFactory;

    public const TYPE_START = 1;
    public const TYPE_END = 2;
    public const TYPE_FINISH = 3;
    public const TYPE_DECLARE_GOOD = 4;
    public const TYPE_DECLARE_BAD = 5;
    public const TYPE_COMMENT = 6;

    /** Temps ajouté après coup depuis l'écran tâche (« + du temps »), null = pointage en direct. */
    public const SOURCE_MANUAL_ADD = 'manual_add';

    // Fillable attributes for mass assignment
    protected $fillable= ['task_id',
                            'source',
                            'methods_ressources_id',
                            'user_id',
                            'type',
                            'timestamp',
                            'good_qt',
                            'bad_qt',
                            'comment',
                            // mode opératoire de soudage de la tâche, figé au pointage
                            'welding_procedure_id',];


    public function Tasks()
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    /**
     * Ressource sur laquelle la déclaration a été faite, figée au moment de la
     * déclaration : réaffecter la tâche ensuite ne déplace pas le réalisé.
     */
    public function resource()
    {
        return $this->belongsTo(MethodsRessources::class, 'methods_ressources_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the formatted creation date of the line.
     *
     * This accessor method returns the creation date of line
     * formatted as 'day month year' (e.g., '01 January 2023').
     *
     * @return string The formatted creation date.
     */
    public function GetPrettyCreatedAttribute()
    {
        return \Illuminate\Support\Carbon::parse($this->created_at)->locale(app()->getLocale())->translatedFormat('d F Y - H:i:s');
    }
}

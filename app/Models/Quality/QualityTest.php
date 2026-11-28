<?php

namespace App\Models\Quality;

use App\Models\File;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Essai ou contrôle non destructif d'une ligne de commande (épreuve de
 * pression, étanchéité, VT, PT, MT, RT, UT). Écrit par
 * App\Services\Quality\QualityTests ; visé (approved_at), il est figé.
 * Jamais supprimé.
 */
class QualityTest extends Model
{
    use LogsActivity;

    public const RESULT_PENDING = 'pending';
    public const RESULT_ACCEPTED = 'accepted';
    public const RESULT_REJECTED = 'rejected';

    public const RESULTS = [self::RESULT_PENDING, self::RESULT_ACCEPTED, self::RESULT_REJECTED];

    /** Champs saisis à l'écran ; le reste (code, visa, PV, NC, auteur) est écrit par le service. */
    public const EDITABLE = [
        'type', 'task_id', 'part_reference', 'weld_reference', 'welder_user_id',
        'standard', 'acceptance_criteria', 'extent',
        'design_pressure', 'test_pressure', 'pressure_unit', 'hold_minutes', 'test_medium', 'temperature',
        'technique',
        'operator_user_id', 'operator_name', 'operator_certification', 'quality_control_device_id', 'witness',
        'performed_at', 'result', 'findings', 'comment',
    ];

    protected $fillable = [
        'order_lines_id', 'type', 'task_id', 'part_reference', 'weld_reference', 'welder_user_id',
        'standard', 'acceptance_criteria', 'extent',
        'design_pressure', 'test_pressure', 'pressure_unit', 'hold_minutes', 'test_medium', 'temperature',
        'technique',
        'operator_user_id', 'operator_name', 'operator_certification', 'quality_control_device_id', 'witness',
        'performed_at', 'result', 'findings', 'comment',
    ];

    protected $casts = [
        'design_pressure'           => 'float',
        'test_pressure'             => 'float',
        'hold_minutes'              => 'integer',
        'temperature'               => 'float',
        'performed_at'              => 'datetime',
        'device_calibration_due_at' => 'date',
        'approved_at'               => 'datetime',
    ];

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLines::class, 'order_lines_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function welder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'welder_user_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(QualityControlDevice::class, 'quality_control_device_id');
    }

    public function nonConformity(): BelongsTo
    {
        return $this->belongsTo(QualityNonConformity::class, 'quality_non_conformity_id');
    }

    public function reportFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'report_file_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function files(): MorphToMany
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /** Épreuve de pression ou d'étanchéité (champs de pression), sinon CND. */
    public function isPressureTest(): bool
    {
        return (bool) (config('quality_tests.types.' . $this->type . '.pressure') ?? false);
    }

    /** Nom de l'opérateur : salarié, sinon intervenant extérieur saisi. */
    public function operatorLabel(): ?string
    {
        return $this->operator?->name ?? $this->operator_name;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(array_merge($this->fillable, ['approved_by', 'approved_at', 'quality_non_conformity_id', 'report_file_id']))
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

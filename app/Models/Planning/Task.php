<?php

namespace App\Models\Planning;

use Carbon\Carbon;
use App\Models\User;
use Illuminate\Support\Number;
use App\Models\Planning\Status;
use App\Models\Products\Products;
use App\Models\Products\StockMove;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\ReturnLines;
use App\Models\Workflow\QuoteLines;
use App\Models\Methods\MethodsTools;
use App\Models\Methods\MethodsUnits;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\TaskActivities;
use App\Models\Purchases\PurchaseLines;
use Illuminate\Database\Eloquent\Model;
use App\Models\Methods\MethodsRessources;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Models\Quality\QualityNonConformity;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Task extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const PRIORITY_HIGH = 1;
    public const PRIORITY_MEDIUM = 2;
    public const PRIORITY_LOW = 3;

    // Fillable attributes for mass assignment
    protected $fillable= ['code',
                            'label', 
                            'ordre',
                            'quote_lines_id',
                            'order_lines_id',
                            'products_id',
                            'sub_assembly_id',
                            'methods_services_id',  
                            'component_id',
                            'component_code',
                            'seting_time', 
                            'unit_time', 
                            'remaining_time', 
                            'status_id',
                            'user_id',
                            'priority',
                            'type',
                            'delay',
                            'due_date',
                            'qty',
                            'planned_qty',
                            'qty_init',
                            'qty_aviable',
                            'unit_cost',
                            'unit_price',
                            'methods_units_id',
                            'x_size', 
                            'y_size', 
                            'z_size', 
                            'x_oversize',
                            'y_oversize',
                            'z_oversize',
                            'diameter',
                            'diameter_oversize',
                            'to_schedule',
                            'start_date',
                            'end_date',
                            'not_recalculate',
                            'material', 
                            'thickness', 
                            'weight',
                            'methods_tools_id',
                            'secondary_user_id',
                            'welding_procedure_id',
                            'origin'];

    protected $appends = ["open"];

    // released_at / released_by / release_comment (visa de libération de la
    // phase) restent hors $fillable : seul App\Services\Production\TaskRelease les écrit.
    // quality_non_conformity_id (retouche d'une NC) aussi : seul
    // App\Services\Quality\NonConformityImpact l'écrit.
    protected $casts = [
        // decimal(14,6) en base (fraction de tôle d'une nomenclature) : en float,
        // une quantité entière s'affiche « 4 » et non « 4.000000 ».
        'qty' => 'float',
        'due_date' => 'date',
        'priority' => 'integer',
        'released_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Une opération recopiée (duplication, gamme, retour) n'a jamais été visée,
        // et n'est pas une retouche de NC (seul l'ordre de retouche en crée).
        static::replicating(function (Task $task) {
            $task->released_at = null;
            $task->released_by = null;
            $task->release_comment = null;
            $task->quality_non_conformity_id = null;
        });
    }

    /**
     * Memoization per-instance (request-scoped) pour éviter les rappels DB
     * répétés dans les boucles de calcul (BusinessBalance, calculators, Gantt).
     */
    private ?float $cachedOrderQtyLine = null;
    /** Sous-ensemble déjà cherché par preloadLineQuantities() sans quantité de ligne (gamme d'article). */
    private bool $subAssemblyLookedUp = false;
    private ?int $cachedLogStartTime = null;
    private ?int $cachedLogEndTime = null;
    private ?int $cachedLogWorkedSeconds = null;

    public static function priorityLabels(): array
    {
        return [
            self::PRIORITY_HIGH => __('High'),
            self::PRIORITY_MEDIUM => __('Medium'),
            self::PRIORITY_LOW => __('Low'),
        ];
    }

    public function getPriorityLabelAttribute(): string
    {
        $labels = self::priorityLabels();

        return $labels[$this->priority] ?? $labels[self::PRIORITY_MEDIUM];
    }

    public function service()
    {
        return $this->belongsTo(MethodsServices::class, 'methods_services_id');
    }

    /** Auteur du visa de libération de la phase. */
    public function releasedBy()
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    /**
     * Define a many-to-many relationship with the MethodsRessources model.
     * This relationship uses the 'task_resources' pivot table and includes
     * the pivot attributes 'role' (machine / labor) and 'source' (auto,
     * manual, forced), which replace the former autoselected_ressource /
     * userforced_ressource integer flags.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function resources() {
        return $this->belongsToMany(MethodsRessources::class, 'task_resources')
                    ->withPivot(['role', 'source', 'load_factor'])
                    ->withTimestamps();
    }

    /**
     * Ressource machine affectée à la tâche — au plus une seule,
     * garantie par l'index unique (task_id, methods_ressources_id, role).
     */
    public function machineResource()
    {
        return $this->resources()->withPivotValue('role', TaskResources::ROLE_MACHINE);
    }

    /**
     * Ressource main-d'œuvre affectée à la tâche. Distincte de user_id /
     * secondary_user_id, qui désignent le responsable et non la capacité
     * consommée : une opération manuelle se planifie sur cette ressource.
     */
    public function laborResource()
    {
        return $this->resources()->withPivotValue('role', TaskResources::ROLE_LABOR);
    }

    /**
     * Limite aux tâches productives : les lignes matière, fournitures et
     * sous-traitance ne consomment aucune capacité interne, elles n'ont donc
     * ni ressource à affecter ni à être comptées comme « sans ressource ».
     */
    public function scopeProductive(Builder $query): Builder
    {
        return $query->whereHas('service', function (Builder $serviceQuery) {
            $serviceQuery->where('type', MethodsServices::TYPE_PRODUCTIVE);
        });
    }

    
    /**
     * Define a belongs-to relationship with the QuoteLines model.
     * This indicates that each task belongs to a single quote line.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function QuoteLines()
    {
        return $this->belongsTo(QuoteLines::class, 'quote_lines_id');
    }

        /**
     * Define a belongs-to relationship with the OrderLines model.
     * This indicates that each task belongs to a single order line.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function OrderLines()
    {
        return $this->belongsTo(OrderLines::class, 'order_lines_id');
    }

    /**
     * Define a one-to-many relationship with the PurchaseLines model.
     * This indicates that a task can have multiple purchase lines.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function purchaseLines()
    {
        return $this->hasMany(PurchaseLines::class, 'tasks_id');
    }

    /**
     * Define a one-to-many relationship with the StockMove model.
     * This indicates that a task can have multiple stock moves.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function StockMove()
    {
        return $this->hasMany(StockMove::class);
    }

    public function returnLines()
    {
        return $this->hasMany(ReturnLines::class, 'original_task_id');
    }

    public function reworkReturnLines()
    {
        return $this->hasMany(ReturnLines::class, 'rework_task_id');
    }

    /**
     * Define a belongs-to relationship with the Products model.
     * This indicates that each task belongs to a single product.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function Products()
    {
        return $this->belongsTo(Products::class, 'products_id');
    }

    /**
     * Define a belongs-to relationship with the SubAssembly model.
     * This indicates that each task belongs to a single sub-assembly.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function SubAssembly() //https://github.com/SMEWebify/WebErpMesv2/issues/334
    {
        return $this->belongsTo(SubAssembly::class, 'sub_assembly_id');
    }

    /**
     * Define a belongs-to relationship with the Products model.
     * This indicates that each task belongs to a single component.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function Component()
    {
        return $this->belongsTo(Products::class, 'component_id');
    }
    
    /**
     * Define a belongs-to relationship with the MethodsUnits model.
     * This indicates that each task belongs to a single unit.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function Unit()
    {
        return $this->belongsTo(MethodsUnits::class, 'methods_units_id');
    }

    /**
     * Define a one-to-many relationship with the QualityNonConformity model.
     * This indicates that a task can have multiple quality non-conformities.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function QualityNonConformity()
    {
        return $this->hasMany(QualityNonConformity::class);
    }

    /** NC dont cette tâche est la retouche (ordre de retouche). */
    public function reworkOfNonConformity()
    {
        return $this->belongsTo(QualityNonConformity::class, 'quality_non_conformity_id');
    }

    /**
     * Define a belongs-to relationship with the MethodsTools model.
     * This indicates that each task belongs to a single method tool.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function MethodsTools()
    {
        return $this->belongsTo(MethodsTools::class, 'methods_tools_id');
    }

    /** Mode opératoire de soudage (DMOS) de l'opération, recopié avec la gamme. */
    public function weldingProcedure()
    {
        return $this->belongsTo(\App\Models\Welding\WeldingProcedure::class, 'welding_procedure_id');
    }

    public function overlapsWithExistingToolBooking(): bool
    {
        if (!$this->methods_tools_id || !$this->start_date || !$this->end_date) {
            return false;
        }

        return self::where('methods_tools_id', $this->methods_tools_id)
                    ->where('id', '!=', $this->id ?? 0)
                    ->where(function (Builder $query) {
                        $query->where(function (Builder $query) {
                                    $query->where('start_date', '<=', $this->start_date)
                                            ->where('end_date', '>=', $this->start_date);
                                })
                                ->orWhere(function (Builder $query) {
                                    $query->where('start_date', '<=', $this->end_date)
                                            ->where('end_date', '>=', $this->end_date);
                                })
                                ->orWhere(function (Builder $query) {
                                    $query->where('start_date', '>=', $this->start_date)
                                            ->where('end_date', '<=', $this->end_date);
                                });
                    })
                    ->exists();
    }

    /**
     * Define a belongs-to relationship with the User model.
     * This indicates that each task belongs to a single user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function secondaryAssignee()
    {
        return $this->belongsTo(User::class, 'secondary_user_id');
    }

    /**
     * Define a belongs-to relationship with the Status model.
     * This indicates that each task belongs to a single status.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function status()
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    /**
     * Get the quantity used for time and cost calculations.
     *
     * This method retrieves the order line quantity when available. If the task
     * is tied to a quote line (before an order exists), it falls back to the
     * quote line quantity or the task's own quantity.
     *
     * Tâche rangée sous un sous-ensemble : quantité de la ligne racine × produit
     * des quantités des sous-ensembles traversés (`SubAssemblyQuantities`).
     * Avant, elle retombait sur sa propre `qty` (1 par défaut à la saisie) : le
     * planning, les durées planifiées et les quantités à acheter ignoraient la
     * quantité commandée. Sous-ensemble d'un article (gamme type) : repli inchangé.
     * Dans une boucle, appeler `Task::preloadLineQuantities()` d'abord.
     *
     * @return int The quantity of the related line or task.
     */
    public function GetOrderQtyLine()
    {
        if ($this->cachedOrderQtyLine !== null) {
            return $this->cachedOrderQtyLine;
        }

        if (!empty($this->sub_assembly_id) && !$this->subAssemblyLookedUp) {
            $quantities = app(\App\Services\Planning\SubAssemblyQuantities::class)
                ->lineQuantities([(int) $this->sub_assembly_id]);
            if (isset($quantities[(int) $this->sub_assembly_id])) {
                return $this->cachedOrderQtyLine = $quantities[(int) $this->sub_assembly_id];
            }
        }

        if (!empty($this->order_lines_id)) {
            // Privilégie la relation déjà chargée (eager-load) — évite un SELECT par tâche
            // dans les boucles d'agrégation (load-planning, business balance, gantt).
            if ($this->relationLoaded('OrderLines') && $this->OrderLines) {
                return $this->cachedOrderQtyLine = (float) ($this->OrderLines->qty ?? 0);
            }
            $OrderLine = OrderLines::find($this->order_lines_id);
            return $this->cachedOrderQtyLine = (float) ($OrderLine->qty ?? 0);
        }

        if (!empty($this->quote_lines_id)) {
            if ($this->relationLoaded('QuoteLines') && $this->QuoteLines) {
                if (!empty($this->QuoteLines->qty)) {
                    return $this->cachedOrderQtyLine = (float) $this->QuoteLines->qty;
                }
            } else {
                $QuoteLine = QuoteLines::find($this->quote_lines_id);
                if (!empty($QuoteLine->qty)) {
                    return $this->cachedOrderQtyLine = (float) $QuoteLine->qty;
                }
            }
        }

        return $this->cachedOrderQtyLine = (float) ($this->qty ?? 0);
    }

    /**
     * Résout en quelques requêtes la quantité de ligne des tâches de
     * sous-ensemble d'une collection (une requête par niveau + lignes racines),
     * au lieu d'une remontée par tâche dans les boucles (planning, Gantt,
     * calcul des dates). Les autres tâches ne sont pas touchées.
     *
     * @param  iterable  $tasks  tâches (les autres éléments sont ignorés)
     */
    public static function preloadLineQuantities(iterable $tasks): void
    {
        $pending = [];
        foreach ($tasks as $task) {
            if ($task instanceof self && $task->sub_assembly_id && $task->cachedOrderQtyLine === null && !$task->subAssemblyLookedUp) {
                $pending[] = $task;
            }
        }
        if ($pending === []) {
            return;
        }

        $quantities = app(\App\Services\Planning\SubAssemblyQuantities::class)
            ->lineQuantities(array_map(fn (self $task) => (int) $task->sub_assembly_id, $pending));

        foreach ($pending as $task) {
            $task->subAssemblyLookedUp = true;
            if (isset($quantities[(int) $task->sub_assembly_id])) {
                $task->cachedOrderQtyLine = $quantities[(int) $task->sub_assembly_id];
            }
        }
    }

    /**
     * Quantité traitée par l'opération : sa quantité propre (`planned_qty`, lot
     * partagé entre deux machines) si elle est saisie, sinon celle de la ligne.
     * Temps, coût, prix, quantité à produire et performance s'y rapportent.
     *
     * @param  float|int|string|null  $lineQty  quantité de la ligne, si l'appelant l'a déjà
     */
    public function operationQty($lineQty = null): float
    {
        if ($this->hasOperationQty()) {
            return (float) $this->planned_qty;
        }

        return (float) ($lineQty ?? $this->GetOrderQtyLine());
    }

    /**
     * Part de la ligne traitée par l'opération, 1 sans quantité propre : pondère
     * ses temps, coût et prix unitaires dans ceux de la ligne.
     *
     * @param  float|int|string|null  $lineQty
     */
    public function lineShare($lineQty): float
    {
        if (! $this->hasOperationQty() || (float) $lineQty <= 0) {
            return 1.0;
        }

        return (float) $this->planned_qty / (float) $lineQty;
    }

    /**
     * Montant de la tâche pour une pièce de la ligne, selon la règle du prix
     * calculé : opération (1, 7) = unitaire × part de la ligne, nomenclature
     * (2-6, 8) = unitaire × quantité. Autre type : null (non compté).
     *
     * @param  'unit_price'|'unit_cost'  $field
     * @param  float|int|string|null  $lineQty
     */
    public function perPartAmount(string $field, $lineQty): ?float
    {
        $unit = (float) $this->{$field};
        $type = (int) $this->type;

        if (in_array($type, [1, 7], true)) {
            return $unit * $this->lineShare($lineQty);
        }

        if (in_array($type, [2, 3, 4, 5, 6, 8], true)) {
            return $unit * (float) $this->qty;
        }

        return null;
    }

    private function hasOperationQty(): bool
    {
        return $this->planned_qty !== null && $this->planned_qty !== '';
    }

    /**
     * Calculate the product time.
     *
     * This method calculates the product time by multiplying the operation quantity by the unit time.
     *
     * @return float The product time.
     */
    public function ProductTime()
    {
        return $this->operationQty()*$this->unit_time;
    }

    /**
     * Get the formatted unit cost attribute.
     *
     * This method retrieves the unit cost  attribute, formats it as a currency
     * using the specified factory currency and application locale, and returns
     * the formatted value.
     *
     * @return string The formatted unit cost .
     */
    public function getFormattedUnitCostAttribute()
    {
        $factory = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        return Number::currency($this->unit_cost, $currency, config('app.locale'));

    }

    /**
     * Get the formatted unit price attribute.
     *
     * This method retrieves the unit price  attribute, formats it as a currency
     * using the specified factory currency and application locale, and returns
     * the formatted value.
     *
     * @return string The formatted unit price .
     */
    public function getFormattedUnitPriceAttribute()
    {
        $factory = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        return Number::currency($this->unit_price, $currency, config('app.locale'));
    }

    /**
     * Calculate the total cost.
     *
     * This method calculates the total cost by multiplying the operation quantity by the unit cost.
     * The result is rounded to 2 decimal places.
     *
     * @return float The total cost.
     */
    public function TotalCost()
    {
        return round($this->operationQty()*$this->unit_cost,2);
    }

    /**
     * Get the formatted total cost attribute.
     *
     * This method retrieves the total cost  attribute, formats it as a currency
     * using the specified factory currency and application locale, and returns
     * the formatted value.
     *
     * @return string The formatted total cost .
     */
    public function getFormattedTotalCostAttribute()
    {
        $factory = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        return Number::currency($this->TotalCost(), $currency, config('app.locale'));
    }

    /**
     * Calculate the total price.
     *
     * This method calculates the total price by multiplying the operation quantity by the unit price.
     * The result is rounded to 2 decimal places.
     *
     * @return float The total price.
     */
    public function TotalPrice()
    {
        return round($this->operationQty()*$this->unit_price,2);
    }

    /**
     * Get the formatted total price attribute.
     *
     * This method retrieves the total price  attribute, formats it as a currency
     * using the specified factory currency and application locale, and returns
     * the formatted value.
     *
     * @return string The formatted total price .
     */
    public function getFormattedTotalPriceAttribute()
    {
        $factory = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        return Number::currency($this->TotalPrice(), $currency, config('app.locale'));
    }

    /**
     * Calculate the margin.
     *
     * This method calculates the margin as a percentage by dividing the unit price by the unit cost,
     * subtracting 1, and then multiplying by 100. The result is rounded to 2 decimal places.
     *
     * @return float The margin percentage.
     */
    public function Margin()
    {
        return round((($this->unit_price/$this->unit_cost)-1)*100,2);
    }
    
    /**
     * Calculate the total time.
     *
     * This method calculates the total time by adding the product time to the setting time.
     *
     * @return float The total time.
     */
    public function TotalTime()
    {
        return round($this->ProductTime() + $this->seting_time, 2);
    }


    /**
     * Liens vers les opérations dont celle-ci dépend (elle en est le successeur),
     * dans l'ordre de saisie : la notation relue reste celle qui a été écrite.
     */
    public function predecessorLinks()
    {
        return $this->hasMany(TaskDependency::class, 'task_id')->orderBy('id');
    }

    /** Liens des opérations qui dépendent de celle-ci. */
    public function successorLinks()
    {
        return $this->hasMany(TaskDependency::class, 'predecessor_task_id');
    }

    /**
     * Define a one-to-many relationship with the TaskActivities model.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function taskActivities()
    {
        return $this->hasMany(TaskActivities::class);
    }

    /**
     * Somme (en secondes) des durées réellement travaillées sur la tâche, obtenue
     * en appariant chaque START (type=1) avec le STOP suivant (type=2 ou 3) dans
     * l'ordre chronologique. Les STOP orphelins sont ignorés ; un START encore
     * ouvert est compté jusqu'à maintenant. L'ancienne formule
     * `Σ(now - start) - Σ(now - stop)` divergeait dès qu'un start ou un stop
     * manquait (bilan d'affaire commande 536).
     */
    private function computeWorkedSeconds(): int
    {
        if ($this->cachedLogWorkedSeconds !== null) {
            return $this->cachedLogWorkedSeconds;
        }

        $activities = TaskActivities::where('task_id', $this->id)
            ->whereIn('type', [
                TaskActivities::TYPE_START,
                TaskActivities::TYPE_END,
                TaskActivities::TYPE_FINISH,
            ])
            ->orderBy('timestamp')
            ->orderBy('id')
            ->get(['type', 'timestamp', 'user_id', 'methods_ressources_id']);

        return $this->cachedLogWorkedSeconds = self::workedSecondsFrom($activities);
    }

    /**
     * Appariement START → STOP décrit sur computeWorkedSeconds(), à partir
     * d'activités déjà chargées et triées par (timestamp, id). Public pour les
     * agrégats multi-tâches (synthèse d'affaire) qui chargent toutes les
     * activités en une requête au lieu d'une par tâche.
     *
     * L'appariement se fait PAR COUPLE (opérateur, ressource) : deux opérateurs
     * qui pointent la même tâche en même temps sont comptés chacun, au lieu de
     * n'en retenir qu'un seul (l'ancienne boucle n'ouvrait qu'une session
     * globale). Un second START d'un couple déjà ouvert est ignoré : un double
     * « Démarrer » (double-clic, oubli de pointer la fin) ne crée pas de session
     * fantôme qui grossirait d'heure en heure. Un END sans START du même couple
     * referme la session ouverte la plus ancienne. Un FINISH (tâche terminée)
     * referme TOUTES les sessions ouvertes, quel que soit l'opérateur qui le
     * déclare. Sans simultanéité, le résultat est identique au comportement
     * précédent.
     *
     * @param iterable<object{type:int|string,timestamp:mixed,user_id?:mixed,methods_ressources_id?:mixed}> $activities
     */
    public static function workedSecondsFrom(iterable $activities, ?Carbon $now = null): int
    {
        $worked = 0;
        foreach (self::sessionsFrom($activities, $now) as $session) {
            // Carbon 3 : écart signé, $debut->diffInSeconds($fin) est positif.
            $worked += (int) max(0, $session['start']->diffInSeconds($session['end']));
        }

        return $worked;
    }

    /**
     * Sessions de travail (début, fin) issues de l'appariement décrit sur
     * workedSecondsFrom(), qui n'en fait que la somme. `key` = « opérateur|ressource »,
     * `open` = session jamais refermée, comptée jusqu'à $now (maintenant par défaut).
     * Sert aussi à placer un temps ajouté à la main sans chevaucher les pointages
     * de l'opérateur (ManualTimeEntry).
     *
     * @return list<array{key:string, start:Carbon, end:Carbon, open:bool}>
     */
    public static function sessionsFrom(iterable $activities, ?Carbon $now = null): array
    {
        $sessions = [];
        $open     = [];   // couple « opérateur|ressource » => début de la session ouverte

        foreach ($activities as $activity) {
            $ts  = Carbon::parse($activity->timestamp);
            $key = ($activity->user_id ?? '-') . '|' . ($activity->methods_ressources_id ?? '-');

            if ((int) $activity->type === TaskActivities::TYPE_START) {
                // Un seul START compte par couple : un second « Démarrer » sans FIN
                // ne rouvre pas de session (sinon elle reste ouverte et gonfle).
                if (! isset($open[$key])) {
                    $open[$key] = $ts;
                }
                continue;
            }

            if ((int) $activity->type === TaskActivities::TYPE_FINISH) {
                // Tâche terminée : plus aucune session ne peut rester ouverte,
                // quel que soit l'opérateur qui déclare la fin (souvent le bureau,
                // via closeTasks() ou le tableau GTD, qui n'a rien pointé).
                foreach ($open as $openKey => $openAt) {
                    $sessions[] = ['key' => (string) $openKey, 'start' => $openAt, 'end' => $ts, 'open' => false];
                }
                $open = [];
                continue;
            }

            // FIN de session (END) : referme la session du même couple ; à défaut (FIN orpheline),
            // la session ouverte la plus ancienne.
            if (isset($open[$key])) {
                $sessions[] = ['key' => $key, 'start' => $open[$key], 'end' => $ts, 'open' => false];
                unset($open[$key]);
            } elseif (! empty($open)) {
                $oldest = array_key_first($open);
                $sessions[] = ['key' => (string) $oldest, 'start' => $open[$oldest], 'end' => $ts, 'open' => false];
                unset($open[$oldest]);
            }
        }

        // Sessions jamais refermées (tâche en cours) : comptées jusqu'à maintenant.
        $now ??= Carbon::now();
        foreach ($open as $openKey => $openAt) {
            $sessions[] = ['key' => (string) $openKey, 'start' => $openAt, 'end' => $now, 'open' => true];
        }

        return $sessions;
    }

    /**
     * Somme (en secondes) des timestamps de démarrage relatifs à maintenant.
     * Conservée pour rétro-compatibilité éventuelle — préférer computeWorkedSeconds().
     */
    public function getTotalLogStartTime()
    {
        if ($this->cachedLogStartTime !== null) {
            return $this->cachedLogStartTime;
        }
        $current_date_time = Carbon::now()->toDateTimeString();
        return $this->cachedLogStartTime = (int) TaskActivities::where('task_id', $this->id)
                                ->where('type', 1)
                                ->sum(DB::raw("TIMESTAMPDIFF(SECOND, timestamp, '". $current_date_time ."')"));
    }

    /**
     * Somme (en secondes) des timestamps d'arrêt relatifs à maintenant.
     * Conservée pour rétro-compatibilité éventuelle — préférer computeWorkedSeconds().
     */
    public function getTotalLogEndTime()
    {
        if ($this->cachedLogEndTime !== null) {
            return $this->cachedLogEndTime;
        }
        $current_date_time = Carbon::now()->toDateTimeString();
        return $this->cachedLogEndTime = (int) TaskActivities::where('task_id', $this->id)
                                ->where(function (Builder $query) {
                                    return $query->where('type', 2)
                                                ->orWhere('type', 3);
                                })
                                ->sum(DB::raw("TIMESTAMPDIFF(SECOND, timestamp, '". $current_date_time ."')"));
    }

    /**
     * Temps réel passé sur la tâche, en heures, arrondi à 2 décimales.
     */
    public function getTotalLogTime()
    {
        return round($this->computeWorkedSeconds() / 3600, 2);
    }

    /**
     * Temps réel passé sur la tâche, en secondes (affichage hh:mm:ss de l'écran opérateur).
     */
    public function getTotalLogSeconds(): int
    {
        return $this->computeWorkedSeconds();
    }

    /**
     * Get the total realized cost.
     *
     * This method calculates the total realized cost by multiplying the total log time
     * by the hourly rate of the service. The result is rounded to 2 decimal places.
     *
     * @return float The total realized cost.
     */
    public function getTotalRealizedCost()
    {
        $hourlyRate = (float) ($this->service->hourly_rate ?? 0);
        return round($this->getTotalLogTime() * $hourlyRate, 2);
    }

    /**
     * Calculate the progress.
     *
     * This method calculates the progress as a percentage by dividing the total log time
     * by the total time and multiplying by 100. The result is rounded to 2 decimal places.
     * If the total time is less than or equal to 0, it returns 0.
     *
     * @return float The progress percentage.
     */
    public function progress()
    {
        if($this->TotalTime() <= 0){
            return 0;
        }
        return   round($this->getTotalLogTime()/$this->TotalTime()*100,2);
    }

    /**
     * Get the total log good quantity.
     *
     * This method calculates the total log good quantity by summing the good quantity
     * of all task activities of type 4.
     *
     * @return int The total log good quantity.
     */
    public function getTotalLogGoodQt()
    {
        return   TaskActivities::where('task_id', $this->id)
                                ->where('type', 4)
                                ->sum('good_qt');
    }

    /**
     * Get the total log bad quantity.
     *
     * This method calculates the total log bad quantity by summing the bad quantity
     * of all task activities of type 5.
     *
     * @return int The total log bad quantity.
     */
    public function getTotalLogBadQt()
    {
        return   TaskActivities::where('task_id', $this->id)
                                ->where('type', 5)
                                ->sum('bad_qt');
    }

    /**
     * Get the total net good quantity.
     *
     * This method calculates the total net good quantity by subtracting the total log bad quantity
     * from the total log good quantity.
     *
     * @return int The total net good quantity.
     */
    public function getTotalNetGoodQt()
    {
        return  $this->getTotalLogGoodQt()-$this->getTotalLogBadQt();
    }

    /**
     * Get the formatted end date.
     *
     * This accessor method returns the end date formatted as 'Y-m-d'.
     * If the end date is null, it returns "NULL".
     *
     * @return string The formatted end date or "NULL".
     */
    public function getFormattedEndDateAttribute()
    {
        if(!is_null($this->end_date)){
            return date('Y-m-d', strtotime($this->end_date));
        }
        return "NULL";
    }

    // Calculation of availability time
    public function getAvailabilityAttribute()
    {
        $plannedTime = $this->TotalTime();
        if ($plannedTime <= 0) {
            return 0;
        }
        $operationalTime = $this->getTotalLogTime();
        return $operationalTime / $plannedTime;
    }

    // Performance calculation
    public function getPerformanceAttribute()
    {
        $producedQty = $this->getTotalLogGoodQt();
        $theoreticalQty = $this->operationQty(); 
        if ($theoreticalQty <= 0) {
            return 0;
        }
        return $producedQty / $theoreticalQty;
    }

    // Quality calculation
    public function getQualityAttribute()
    {
        $goodQty = $this->getTotalLogGoodQt();
        $totalQty = $goodQty + $this->getTotalLogBadQt();
        if ($totalQty <= 0) {
            return 0;
        }
        return $goodQty / $totalQty;
    }

    /**
     * Quantité à acheter : le besoin arrondi à l'unité supérieure (0,4 tôle → 1).
     * `purchase_lines.qty` est entier : sans cela, MySQL arrondissait au plus
     * proche et pouvait commander 0. round() d'abord : 3,0000001 reste 3.
     */
    public function purchaseQty(): int
    {
        return (int) ceil(round((float) $this->getQualityRequiredAttribute(), 6));
    }

    // Quality calculation
    public function getQualityRequiredAttribute()
    {
        $qualityRequired = $this->qty * $this->operationQty();
        if ($qualityRequired <= 0) {
            return $this->operationQty();
        }
        return $qualityRequired;
    }

    // calculation TRS/OEE
    public function getTRSAttribute()
    {
        $availability = $this->availability;
        $performance = $this->performance; 
        $quality = $this->quality;
        $trs = $availability * $performance * $quality * 100; 

        return number_format($trs, 2);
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
        return \Illuminate\Support\Carbon::parse($this->created_at)->locale(app()->getLocale())->translatedFormat('d F Y');
    }

    public function getOpenAttribute(){
        return true;
    }

    public function getActivitylogOptions(): LogOptions
    {
        // released_* : visa de libération de phase (écrit par TaskRelease), journalisé avec
        // l'ancienne valeur en plus de l'entrée « task_released ». welding_procedure_id :
        // changement de mode opératoire de soudage.
        return LogOptions::defaults()->logOnly(['code', 'quote_lines_id', 'order_lines_id', 'products_id',
            'released_at', 'released_by', 'release_comment', 'welding_procedure_id']);
        // Chain fluent methods for configuration options
    }

    /**
     * Reverse-lookup pour les events entrants d'intégration (Nest2Prod, etc.).
     *
     * Clé métier stable (voir ligne directrice) :
     *  - $ofCode       : "OF" + orderLine.id (format produit par N2PPayloadBuilder)
     *  - $lineRef      : orderLine.id (string), redondant avec ofCode mais transporté
     *  - $operationCode: task.code si défini, sinon methods_services.code
     *                    (LASER, PLI...), sinon "op-<task.id>" (voir
     *                    N2PPayloadBuilder::OPERATION_CODE_FALLBACK_PREFIX)
     *  - $seq          : rang de l'opération dans la gamme (tasks.ordre, `seq` du
     *                    payload). Distingue deux opérations de même code sur une
     *                    ligne ; renseigné, la tâche de ce rang doit porter le code
     *                    reçu, sinon rien n'est trouvé.
     */
    public static function resolveByExternalRef(string $ofCode, string $lineRef, string $operationCode, ?int $seq = null): ?self
    {
        $fromOf = str_starts_with($ofCode, 'OF') && ctype_digit(substr($ofCode, 2))
            ? (int) substr($ofCode, 2)
            : null;
        $fromLine = $lineRef !== '' && ctype_digit($lineRef) ? (int) $lineRef : null;

        // Les deux désignent la même ligne de commande : s'ils divergent (code
        // de scan altéré, saisie à la main), rien n'est trouvé plutôt que de
        // pointer sur la ligne de l'un des deux.
        if ($fromOf !== null && $fromLine !== null && $fromOf !== $fromLine) {
            return null;
        }

        $orderLineId = $fromLine ?? $fromOf;

        if ($orderLineId === null || $orderLineId <= 0 || $operationCode === '') {
            return null;
        }

        $query = static::query()->where('order_lines_id', $orderLineId);

        if ($seq !== null) {
            return $query->where('ordre', $seq)
                ->with('service:id,code')
                ->orderBy('id')
                ->get()
                ->first(fn (self $task) => in_array($operationCode, [
                    (string) $task->code,
                    (string) $task->service?->code,
                    \App\Services\N2P\N2PPayloadBuilder::OPERATION_CODE_FALLBACK_PREFIX . $task->getKey(),
                ], true));
        }

        $fallbackPrefix = \App\Services\N2P\N2PPayloadBuilder::OPERATION_CODE_FALLBACK_PREFIX;
        if (str_starts_with($operationCode, $fallbackPrefix)) {
            $taskId = (int) substr($operationCode, strlen($fallbackPrefix));
            return $query->whereKey($taskId)->first();
        }

        // tasks.code n'est pas unique par order_line — deux ops "PLIAGE" sur
        // la même ligne existent. On trie par ordre puis id pour cibler la
        // 1re occurrence (celle qui doit démarrer/finir en premier) et on
        // logue une ambiguïté détectée pour audit.
        //
        // Repli sur methods_services.code : sur les tâches héritées, tasks.code
        // est vide et le payload emet le code service (LASER, PLI...) via
        // N2PPayloadBuilder::mapTasks(). On matche donc aussi les tâches dont
        // le service porte ce code, pour que le canal de retour retrouve bien
        // la tâche même sans tasks.code renseigné.
        $matches = $query
            ->where(function ($q) use ($operationCode) {
                $q->where('code', $operationCode)
                  ->orWhereHas('service', fn ($s) => $s->where('code', $operationCode));
            })
            ->orderBy('ordre')
            ->orderBy('id')
            ->get();

        if ($matches->count() > 1) {
            \Illuminate\Support\Facades\Log::channel('n2p')->warning('Ambiguous task code on order line', [
                'order_line_id' => $orderLineId,
                'operation_code' => $operationCode,
                'candidate_ids' => $matches->pluck('id')->all(),
                'chosen_id' => $matches->first()->id,
            ]);
        }

        return $matches->first();
    }
}

<?php

namespace App\Models\Workflow;

use App\Models\File;
use App\Enums\SalesLineType;
use App\Models\Concerns\HasEquipmentTags;
use App\Models\Concerns\HasSalesLineType;
use App\Models\Planning\Task;
use Illuminate\Support\Number;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Models\Products\Products;
use App\Models\Products\StockMove;
use Spatie\Activitylog\LogOptions;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\SubAssembly;
use App\Models\Workflow\InvoiceLines;
use App\Models\Products\SerialNumbers;
use App\Models\Workflow\DeliveryLines;
use Illuminate\Database\Eloquent\Model;
use App\Models\Accounting\AccountingVat;
use App\Models\Workflow\OrderLineDetails;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Models\Quality\QualityNonConformity;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class OrderLines extends Model
{
    use HasFactory, LogsActivity, HasSalesLineType, HasEquipmentTags;

    // Fillable attributes for mass assignment.
    // promised_delivery_date n'y figure pas : posée par OrderLinesObserver à la création, jamais modifiée.
    protected $fillable= ['ind', 'orders_id',
                            'quote_lines_id',
                            'ordre',
                            'code',
                            'product_id',
                            'label',
                            'qty',
                            'delivered_qty',
                            'delivered_remaining_qty',
                            'invoiced_qty',
                            'invoiced_remaining_qty',
                            'methods_units_id',
                            'selling_price',
                            'discount',
                            'accounting_vats_id',
                            'delivery_date',
                            'tasks_status',
                            'internal_delay',
                            'delivery_status',
                            'invoice_status',
                            'use_calculated_price',
                            'line_type',
                            'hide_on_pdf',
                            'pdf_package',
                        ];

    // released_for_production_* ne sont pas $fillable : seul ProductionRelease les écrit.
    // dossier_* non plus : seul ManufacturingDossierGate les écrit (exigence reprise de la catégorie à la création).
    // cancelled_* / cancel_reason non plus : seul OrderLineCancellation les écrit.
    protected $casts = [
        'hide_on_pdf' => 'boolean',
        'pdf_package' => 'integer',
        'released_for_production_at' => 'datetime',
        'dossier_required' => 'boolean',
        'dossier_validated_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /** Reste non livré annulé (OrderLineCancellation). */
    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Verrou : une ligne de présentation (section, sous-total, texte) ne se
     * livre ni ne se facture. Appelé à la création de toute ligne de BL et de
     * facture, quel que soit le chemin qui la crée.
     *
     * @throws \DomainException
     */
    public static function guardArticle($orderLineId): void
    {
        if ($orderLineId === null) {
            return;
        }

        $type = static::whereKey($orderLineId)->value('line_type');
        if ($type !== null && $type !== SalesLineType::Article->value) {
            throw new \DomainException("La ligne de commande #{$orderLineId} est une ligne de présentation : elle ne se livre ni ne se facture.");
        }
    }

    /**
     * Une ligne de présentation naît livrée et facturée : rien ne reste à
     * livrer ni à facturer, et CheckOrderDeliveredStatus ne l'attend jamais.
     */
    protected function neutralizePresentationLine(): void
    {
        $this->use_calculated_price    = false;
        $this->delivered_qty           = 0;
        $this->delivered_remaining_qty = 0;
        $this->invoiced_qty            = 0;
        $this->invoiced_remaining_qty  = 0;
        $this->delivery_status         = 3;
        $this->invoice_status          = 3;
    }

    public function order()
    {
        return $this->belongsTo(Orders::class, 'orders_id');
    }

    /** Auteur du bon pour fabrication (ProductionRelease). */
    public function releasedBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'released_for_production_by');
    }

    /** Auteur de la validation du dossier de fin de fabrication (ManufacturingDossierGate). */
    public function dossierValidatedBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'dossier_validated_by');
    }

    public function quoteLine()
    {
        return $this->belongsTo(QuoteLines::class, 'quote_lines_id');
    }

    public function Product()
    {
        return $this->belongsTo(Products::class, 'product_id');
    }

    public function Unit()
    {
        return $this->belongsTo(MethodsUnits::class, 'methods_units_id');
    }
    
    public function VAT()
    {
        return $this->belongsTo(AccountingVat::class, 'accounting_vats_id');
    }

    public function Task()
    {
        return $this->hasMany(Task::class, 'order_lines_id')->orderBy('ordre');
    }

    public function getPurchaseLinesAttribute()
    {
        return $this->Task->flatMap(function ($task) {
            return $task->purchaseLines;
        });
    }

    public function OrderLineDetails()
    {
        return $this->hasOne(OrderLineDetails::class, 'order_lines_id');
    }

    /** Options, cotes, exigences et référence fournisseur d'une ligne configurée. */
    public function configurationItems()
    {
        return $this->morphMany(LineConfigurationItem::class, 'configurable')->orderBy('sort');
    }

    // GED — plans DXF, images, SVG, PDF... attachés à la ligne via le pivot polymorphe.
    /** Reports successifs de delivery_date / internal_delay, du plus ancien au plus récent. */
    public function delayHistories()
    {
        return $this->hasMany(OrderLineDelayHistory::class, 'order_lines_id')->orderBy('id');
    }

    public function files()
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    public function DeliveryLines()
    {
        return $this->hasMany(DeliveryLines::class, 'order_line_id');
    }

    public function InvoiceLines()
    {
        return $this->hasMany(InvoiceLines::class, 'order_line_id');
    }

    public function QualityNonConformity()
    {
        return $this->hasMany(QualityNonConformity::class);
    }

    public function StockMove()
    {
        return $this->hasMany(StockMove::class);
    }

    public function SerialNumbers()
    {
        return $this->hasMany(SerialNumbers::class);
    }

    public function getAllTaskCountAttribute()
    {        
        $taskCount =  $this->Task()->count();
        $subAssemblyCount = $this->SubAssembly()->count();
        return '('. $taskCount .') ('. $subAssemblyCount .')';
    }

    public function TechnicalCut()
    {
        return $this->hasMany(Task::class, 'order_lines_id')
                    ->where(function (Builder $query) {
                        return $query->where('type', 1)
                                    ->orWhere('type', 7);
                    })
                    ->orderBy('ordre');
    }

    public function getTechnicalCutTotalSettingTimeAttribute()
    {
        return $this->TechnicalCut->reduce(function ($totalSettingTime, $TechnicalCut) {
        return $totalSettingTime + $TechnicalCut->seting_time;
        },0);
    }

    public function getTechnicalCutTotalUnitTimeAttribute()
    {
        return $this->TechnicalCut->reduce(function ($totalUnitTime, $TechnicalCut) {
        return $totalUnitTime + $TechnicalCut->unit_time * $TechnicalCut->lineShare($this->qty);
        },0);
    }

    public function getTechnicalCutTotalUnitPricettribute()
    {
        return $this->TechnicalCut->reduce(function ($totalUnitPrice, $TechnicalCut) {
        return $totalUnitPrice + $TechnicalCut->unit_price * $TechnicalCut->lineShare($this->qty);
        },0);
    }

    public function getTechnicalCutTotalUnitCostAttribute()
    {
        return $this->TechnicalCut->reduce(function ($totalUnitCost, $TechnicalCut) {
        return $totalUnitCost + $TechnicalCut->unit_cost * $TechnicalCut->lineShare($this->qty);
        },0);
    }

    public function getTechnicalCutTMarginAttribute()
    {
        $price = $this->getTechnicalCutTotalUnitPricettribute();
        $cost = $this->getTechnicalCutTotalUnitCostAttribute();
        if ($price <= 0 || $cost <= 0) {
            return 0;
        }
        return round((($price / $cost) - 1) * 100, 2);
    }

    public function getSellingPriceAttribute()
    {
        if ($this->use_calculated_price) {
            // Sum TechnicalCutTotalUnitPrice, BOMTotalUnitPrice, & SubAssembly unit_price
            $technicalCutPrice = $this->getTechnicalCutTotalUnitPricettribute();
            $bomPrice = $this->getBOMTotalUnitPricettribute();
            $subAssemblyPrice = $this->SubAssembly->reduce(function ($totalUnitPrice, $subAssembly) {
                return $totalUnitPrice + $subAssembly->unit_price;
            }, 0);
            
            // sum return
            return $technicalCutPrice + $bomPrice + $subAssemblyPrice;
        }

        // return curent attribute if false
        return $this->attributes['selling_price'];
    }

    public function BOM()
    {
        return $this->hasMany(Task::class, 'order_lines_id')
                    ->where(function (Builder $query) {
                        return $query->where('type', 2)
                                    ->orWhere('type','=', 3)
                                    ->orWhere('type','=', 4)
                                    ->orWhere('type','=', 5)
                                    ->orWhere('type','=', 6)
                                    ->orWhere('type','=', 8);
                    })
                    ->orderBy('ordre');
    }

    public function getBOMTotalUnitPricettribute()
    {
        return $this->BOM->reduce(function ($totalUnitPrice, $BOM) {
        return $totalUnitPrice + $BOM->unit_price*$BOM->qty;
        },0);
    }

    public function getBOMTotalUnitCostAttribute()
    {
        return $this->BOM->reduce(function ($totalUnitCost, $BOM) {
        return $totalUnitCost + $BOM->unit_cost*$BOM->qty;
        },0);
    }

    public function getBOMTMarginAttribute()
    {
        $price = $this->getBOMTotalUnitPricettribute();
        $cost = $this->getBOMTotalUnitCostAttribute();
        if ($price <= 0 || $cost <= 0) {
            return 0;
        }
        return round((($price / $cost) - 1) * 100, 2);
    }

    public function getAveragePercentProgressTaskAttribute()
    {
        $SumPercentTech = $this->TechnicalCut->reduce(function ($SumPercent, $TechnicalCut) {
            if($TechnicalCut->progress() > 100) $TechnicalCutPerCent = 100;
            else  $TechnicalCutPerCent = $TechnicalCut->progress();

            return $SumPercent + $TechnicalCutPerCent;
            },0);

        $SumPercentBOM = $this->BOM->reduce(function ($SumPercent, $BOM) {
            if($BOM->progress() > 100) $BOMPerCent = 100;
            else  $BOMPerCent = $BOM->progress();
                return $SumPercent + $BOMPerCent;
            },0);

        // Phase 10 : inclure aussi les tâches rangées sous un sous-ensemble
        // descendant. Avant, la progression était calculée uniquement sur les
        // tâches directes, ignorant tout l'arbre multi-niveau.
        $subAssemblyIds = app(\App\Services\Planning\SubAssemblyTree::class)
            ->descendantIds('order_lines_id', [$this->id]);
        $sumPercentNested = 0.0;
        $nestedCount = 0;
        if (!empty($subAssemblyIds)) {
            $nested = \App\Models\Planning\Task::whereIn('sub_assembly_id', $subAssemblyIds)->get();
            // Quantité de ligne des tâches de sous-ensemble en une requête par niveau
            \App\Models\Planning\Task::preloadLineQuantities($nested);
            $nestedCount = $nested->count();
            $sumPercentNested = $nested->reduce(function ($sum, $task) {
                return $sum + min(100, $task->progress());
            }, 0.0);
        }

        $TotalCountTask = $this->Task()->count() + $nestedCount;
        if($TotalCountTask <= 0 ) $TotalCountTask = 1;

        return ($SumPercentTech + $SumPercentBOM + $sumPercentNested) / $TotalCountTask;
    }

    public function getAveragePercentProgressDeleveryAttribute()
    {
        if ((float) $this->qty == 0) {
            return 0;
        }
        return ($this->delivered_qty / $this->qty)*100;
    }

    public function getAveragePercentProgressInvoiceAttribute()
    {
        if ((float) $this->qty == 0) {
            return 0;
        }
        return ($this->invoiced_qty / $this->qty)*100;
    }

    public function SubAssembly()
    {
        return $this->hasMany(SubAssembly::class, 'order_lines_id')->orderBy('ordre');
    }

    // Calculation of the Overall Equipment Effectiveness for an order line
    public function getTRSAttribute()
    {
        $tasks = $this->Task;

        if ($tasks->isEmpty()) {
            return 0;
        }

        $availability = $tasks->avg('availability');
        $performance = $tasks->avg('performance');
        $quality = $tasks->avg('quality');

        return round($availability * $performance * $quality * 100, 2);
    }

    public function getTotalAttribute()
    {
        
        $price = $this->selling_price;
        $qty = $this->qty;
        $discount = $this->discount ?? 0;
        
        $total = $price * $qty;
        $discountedTotal = $total - ($total * ($discount / 100));

        return round($discountedTotal, 2);
    }

    /**
     * Get the formatted selling price attribute.
     *
     * This method retrieves the selling price attribute, formats it as a currency
     * using the specified factory currency and application locale, and returns
     * the formatted value.
     *
     * @return string The formatted selling price.
     */
    public function getFormattedSellingPriceAttribute()
    {
        $factory = app('Factory'); 
        $currency = $factory->curency ?? 'EUR';
        return Number::currency($this->getSellingPriceAttribute(), $currency, config('app.locale'));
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

    public function getActivitylogOptions(): LogOptions
    {
        // BPF et indice tracés : qui a libéré quelle ligne, et pourquoi le BPF est tombé.
        return LogOptions::defaults()->logOnly(['orders_id', 'code', 'label', 'statu', 'ind', 'released_for_production_at', 'released_for_production_by',
            'dossier_required', 'dossier_validated_at', 'dossier_validated_by', 'dossier_source',
            'qty', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'cancelled_qty']);
        // Chain fluent methods for configuration options
    }
}

<?php

namespace App\Models\Workflow;

use App\Models\File;
use App\Models\Concerns\HasEquipmentTags;
use App\Models\Concerns\HasSalesLineType;
use App\Models\Planning\Task;
use Illuminate\Support\Number;
use App\Models\Workflow\Quotes;
use App\Models\Workflow\OrderLines;
use App\Models\Products\Products;
use Spatie\Activitylog\LogOptions;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\SubAssembly;
use Illuminate\Database\Eloquent\Model;
use App\Models\Accounting\AccountingVat;
use App\Models\Workflow\QuoteLineDetails;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Traits\LogsActivity;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class QuoteLines extends Model
{
    use HasFactory, SoftDeletes, LogsActivity, HasSalesLineType, HasEquipmentTags;
    
    // Fillable attributes for mass assignment
    protected $fillable= ['ind', 'quotes_id', 
                            'ordre', 
                            'code',
                            'product_id',
                            'label',
                            'qty',
                            'methods_units_id',
                            'selling_price',
                            'discount',
                            'accounting_vats_id',
                            'delivery_date',
                            'statu',
                            'use_calculated_price',
                            'line_type',
                            'hide_on_pdf',
                            'pdf_package',
                        ];

    protected $casts = [
        'hide_on_pdf' => 'boolean',
        'pdf_package' => 'integer',
    ];

    protected function neutralizePresentationLine(): void
    {
        $this->use_calculated_price = false;
    }

    public function quote()
    {
        // Une ligne de trame doit retrouver sa trame (gamme, fichiers…).
        return $this->belongsTo(Quotes::class, 'quotes_id')->withoutGlobalScope(Quotes::TEMPLATE_SCOPE);
    }

    /**
     * Écarte les lignes des trames de devis, que le scope global de Quotes ne
     * filtre pas quand on interroge les lignes directement.
     */
    public function scopeExcludingTemplates(Builder $query): Builder
    {
        return $query->whereNotIn(
            $query->qualifyColumn('quotes_id'),
            Quotes::onlyTemplates()->withTrashed()->select('id')
        );
    }

    public function orderLine()
    {
        return $this->hasOne(OrderLines::class, 'quote_lines_id');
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
        return $this->hasMany(Task::class, 'quote_lines_id')->orderBy('ordre');
    }

    public function QuoteLineDetails()
    {
        return $this->hasOne(QuoteLineDetails::class, 'quote_lines_id');
    }

    /** Options, cotes, exigences et référence fournisseur d'une ligne configurée. */
    public function configurationItems()
    {
        return $this->morphMany(LineConfigurationItem::class, 'configurable')->orderBy('sort');
    }

    // GED — plans DXF, images, SVG, PDF... attachés à la ligne via le pivot polymorphe.
    public function files()
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    public function getAllTaskCountAttribute()
    {
        $taskCount =  $this->Task()->count();
        $subAssemblyCount = $this->SubAssembly()->count();
        return '('. $taskCount .') ('. $subAssemblyCount .')';
    }

    public function TechnicalCut()
    {
        return $this->hasMany(Task::class, 'quote_lines_id')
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
        return $this->TechnicalCut->reduce(function ($TotalUnitTime, $TechnicalCut) {
        return $TotalUnitTime + $TechnicalCut->unit_time * $TechnicalCut->lineShare($this->qty);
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

    public function BOM()
    {
        return $this->hasMany(Task::class, 'quote_lines_id')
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

    public function SubAssembly()
    {
        return $this->hasMany(SubAssembly::class, 'quote_lines_id')->orderBy('ordre');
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
        return LogOptions::defaults()->logOnly(['quotes_id', 'code', 'label', 'statu']);
        // Chain fluent methods for configuration options
    }
}

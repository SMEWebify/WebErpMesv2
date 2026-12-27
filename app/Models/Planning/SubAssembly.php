<?php

namespace App\Models\Planning;

use App\Models\Concerns\HasEquipmentTags;
use App\Models\File;
use App\Models\Products\Products;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\QuoteLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;

class SubAssembly extends Model
{
    use HasFactory, SoftDeletes, HasEquipmentTags;


    // Fillable attributes for mass assignment. `equipment_tag` est fourni par
    // le trait HasEquipmentTags (initializeHasEquipmentTags).
    protected $fillable= ['ordre',
                            'quote_lines_id',
                            'order_lines_id',
                            'products_id',
                            'sub_assembly_id',
                            'child_id',
                            'code',
                            'label',
                            'ind',
                            'qty',
                            'unit_cost',
                            'unit_price',
                            'origin'];

    public function Detail()
    {
        return $this->hasOne(SubAssemblyDetail::class, 'sub_assemblies_id');
    }

    public function QuoteLines()
    {
        return $this->belongsTo(QuoteLines::class, 'quote_lines_id');
    }

    public function OrderLines()
    {
        return $this->belongsTo(OrderLines::class, 'order_lines_id');
    }

    public function Product()
    {
        return $this->belongsTo(Products::class, 'products_id');
    }

    public function Child()
    {
        return $this->belongsTo(Products::class, 'child_id');
    }

    public function Task() //https://github.com/SMEWebify/WebErpMesv2/issues/334
    {
        return $this->hasMany(Task::class, 'sub_assembly_id')->orderBy('ordre');
    }

    public function TechnicalCut()
    {
        return $this->hasMany(Task::class, 'sub_assembly_id')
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
        return $TotalUnitTime + $TechnicalCut->unit_time;
        },0);
    }

    public function getTechnicalCutTotalUnitPricettribute()
    {
        return $this->TechnicalCut->reduce(function ($totalUnitPrice, $TechnicalCut) {
        return $totalUnitPrice + $TechnicalCut->unit_price;
        },0);
    }

    public function getTechnicalCutTotalUnitCostAttribute()
    {
        return $this->TechnicalCut->reduce(function ($totalUnitCost, $TechnicalCut) {
        return $totalUnitCost + $TechnicalCut->unit_cost;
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

    public function BOM() //https://github.com/SMEWebify/WebErpMesv2/issues/334
    {
        return $this->hasMany(Task::class, 'sub_assembly_id')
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
        return $this->hasMany(SubAssembly::class, 'sub_assembly_id')->orderBy('ordre');
    }

    // GED — plans DXF, images, SVG, PDF... attachés au sous-ensemble via le
    // pivot polymorphe fileable. Alias `sub-assembly` dans FileableRegistry :
    // permet le dépôt de fichiers par /files/json/store et /api/files/json/store.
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



}

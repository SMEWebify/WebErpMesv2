<?php

namespace App\Http\Controllers;

use App\Models\Products\SerialNumbers;

use App\Models\Products\StockMove;
use App\Models\Planning\Task;
use App\Models\Quality\QualityNonConformity;

class ProductionTraceController extends Controller
{
    /**
     * Display production trace for a given serial number.
     *
     * @param string $serial
     * @return \Illuminate\Contracts\View\View
     */
    public function show(string $serial)
    {
        // Retrieve serial number
        $serialNumber = SerialNumbers::with('Product')
            ->where('serial_number', $serial)
            ->firstOrFail();

        $timeline = collect();

        // Serial number creation event
        $timeline->push([
            'date' => $serialNumber->created_at,
            'operation' => __('Serial number created'),
            'user' => '',
            'component' => optional($serialNumber->Product)->code,
        ]);

        // Stock moves related to this serial number
        $stockMoves = StockMove::with(['UserManagement', 'StockLocationProducts.product'])
            ->where('tracability', $serial)
            ->get();

        foreach ($stockMoves as $move) {
            $timeline->push([
                'date' => $move->created_at,
                'operation' => __('Stock move'),
                'user' => optional($move->UserManagement)->name,
                'component' => optional(optional($move->StockLocationProducts)->product)->code,
            ]);
        }

        // Tasks linked to order line + descendants sous-ensembles (Phase 10) :
        // sans ça, les opérations sous SA étaient invisibles dans la traçabilité
        // du numéro de série, et les NC qui en découlent aussi.
        $subAssemblyIds = app(\App\Services\Planning\SubAssemblyTree::class)
            ->descendantIds('order_lines_id', [$serialNumber->order_line_id]);
        $tasks = Task::with('Component')
            ->where(function ($q) use ($serialNumber, $subAssemblyIds) {
                $q->where('order_lines_id', $serialNumber->order_line_id);
                if (!empty($subAssemblyIds)) {
                    $q->orWhereIn('sub_assembly_id', $subAssemblyIds);
                }
            })
            ->get();

        foreach ($tasks as $task) {
            $timeline->push([
                'date' => $task->created_at,
                'operation' => __('Task') . ' ' . $task->label,
                'user' => '',
                'component' => optional($task->Component)->code,
            ]);
        }

        // Quality non conformities
        $nonConformities = QualityNonConformity::with('UserManagement')
            ->where('order_lines_id', $serialNumber->order_line_id)
            ->orWhereIn('task_id', $tasks->pluck('id'))
            ->get();

        foreach ($nonConformities as $nc) {
            $timeline->push([
                'date' => $nc->created_at,
                'operation' => __('Non conformity') . ' ' . $nc->code,
                'user' => optional($nc->UserManagement)->name,
                'component' => '',
            ]);
        }

        $timeline = $timeline->sortBy('date');

        return view('production-trace', [
            'serialNumber' => $serialNumber,
            'timeline' => $timeline,
        ]);
    }
}

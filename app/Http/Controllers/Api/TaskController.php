<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsForApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\TaskResource;
use App\Models\Planning\Task;
use Illuminate\Http\Request;

/** Opérations de production (gammes de devis et OF) en lecture (capacité tasks:read). */
class TaskController extends Controller
{
    use ListsForApi;

    /** Filtres : order_lines_id, quote_lines_id, status_id, methods_services_id, updated_since. */
    public function index(Request $request)
    {
        return TaskResource::collection($this->listForApi(Task::query(), $request, [
            'order_lines_id'      => 'order_lines_id',
            'quote_lines_id'      => 'quote_lines_id',
            'status_id'           => 'status_id',
            'methods_services_id' => 'methods_services_id',
        ]));
    }

    public function show(Task $task)
    {
        return new TaskResource($task);
    }
}

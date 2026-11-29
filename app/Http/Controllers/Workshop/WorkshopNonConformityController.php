<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\Planning\Task;
use App\Models\Quality\QualityFailure;
use App\Models\Quality\QualityNonConformity;
use App\Notifications\NonConformityNotification;
use App\Services\DocumentCodeGenerator;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Non-conformité déclarée au poste : quantité, défaut, description, photos. Créée
 * comme une NC interne du module qualité, rattachée à la tâche et à sa ligne de
 * commande ; l'analyse (causes, corrections, impact) se fait au bureau.
 */
class WorkshopNonConformityController extends Controller
{
    private const MAX_PHOTOS = 5;

    public function create(Task $task)
    {
        $task->load(['OrderLines.order:id,code', 'SubAssembly.OrderLines.order:id,code', 'service:id,label']);
        $orderLine = $this->orderLine($task);

        return view('workshop/workshop-non-conformity', [
            'task'      => $task,
            'orderCode' => $orderLine?->order?->code,
            'failures'  => QualityFailure::orderBy('label')->get(['id', 'code', 'label']),
            'maxPhotos' => self::MAX_PHOTOS,
        ]);
    }

    public function store(Request $request, Task $task, DocumentCodeGenerator $codes, FileStorageService $storage)
    {
        $validated = $request->validate([
            'qty'         => 'required|integer|min:1|max:999999',
            'failure_id'  => 'nullable|integer|exists:quality_failures,id',
            'description' => 'required|string|max:5000',
            'photos'      => 'nullable|array|max:' . self::MAX_PHOTOS,
            'photos.*'    => 'image|mimes:jpg,jpeg,png,webp|max:20480',
        ]);

        $task->load(['OrderLines.order', 'SubAssembly.OrderLines.order']);
        $orderLine = $this->orderLine($task);

        $nc = DB::transaction(function () use ($validated, $task, $orderLine, $codes, $storage, $request) {
            $last = QualityNonConformity::latest('id')->first();
            $label = __('workshop_nc.nc_label', ['task' => $task->label, 'order' => $orderLine?->order?->code ?? '—']);

            $nc = QualityNonConformity::create([
                'code'            => $codes->generateDocumentCode('non-conformities', $last?->id ?? 0),
                'label'           => mb_substr($label, 0, 255),
                'statu'           => 1,
                'type'            => 1,
                'user_id'         => $request->user()->id,
                'service_id'      => $task->methods_services_id,
                'failure_id'      => $validated['failure_id'] ?? null,
                'failure_comment' => $validated['description'],
                'companie_id'     => $orderLine?->order?->companies_id,
                'order_lines_id'  => $orderLine?->id,
                'task_id'         => $task->id,
                'ind'             => $orderLine?->ind,
                'qty'             => $validated['qty'],
            ]);

            foreach ($request->file('photos', []) as $photo) {
                $storage->attach($storage->store($photo), $nc, FileRole::PHOTO);
            }

            return $nc;
        });

        app(NotificationService::class)->sendNotification(NonConformityNotification::class, $nc, 'non_conformity_notification');

        return redirect()->route('workshop.task.statu.id', ['id' => $task->id])
            ->with('success', __('workshop_nc.created', ['code' => $nc->code]));
    }

    /** Ligne de commande de la tâche, directe ou par son sous-ensemble. */
    private function orderLine(Task $task)
    {
        return $task->OrderLines ?? $task->SubAssembly?->OrderLines;
    }
}

<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Models\Planning\Task;
use App\Models\Planning\Status;
use App\Services\TaskService;
use App\Models\Planning\TaskActivities;
use App\Models\Planning\TaskResources;
use App\Models\Methods\MethodsRessources;
use App\Models\Products\Batch;
use App\Models\Products\Products;
use App\Models\Products\StockMove;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockReservation;
use App\Models\Products\SerialNumbers;
use App\Services\QualityNonConformityService;
use App\Services\Files\FileKindResolver;
use App\Services\Inspection\TaskInspection;
use App\Services\Production\ManualTimeEntry;
use App\Services\Production\ManualTimeEntryException;
use App\Services\Production\ProductionRelease;
use App\Services\Production\ProductionTimesVisibility;
use App\Services\Production\ScanCode;
use App\Services\Production\TaskRelease;
use App\Services\Production\TaskReleaseException;
use App\Services\Stock\SheetRemnants;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TaskStatuController extends Controller
{
    public function __construct(
        private readonly TaskService $taskService,
        private readonly QualityNonConformityService $qualityNonConformityService,
        private readonly ProductionRelease $productionRelease,
    ) {}

    // -------------------------------------------------------------------------
    // GET /production/Task/Statu/Api/resolve?code=
    // Saisie de douchette : code N2P:{of}*{ligne}*{op}*{seq} (docs/pointage-scan.md)
    // ou ancien n° de tâche. Renvoie l'id de la tâche, sans rien enregistrer.
    // -------------------------------------------------------------------------
    public function resolve(Request $request)
    {
        $validated = $request->validate(['code' => 'required|string|max:200']);

        $task = ScanCode::resolveTask($validated['code']);
        if (! $task) {
            return response()->json([
                'message' => __('general_content.scan_code_not_found_trans_key', ['code' => trim($validated['code'])]),
            ], 404);
        }

        return response()->json(['id' => $task->getKey()]);
    }

    // -------------------------------------------------------------------------
    // GET /production/Task/Statu/Api/{id}
    // -------------------------------------------------------------------------
    public function show(int $id)
    {
        $task = Task::with([
            'status',
            'service.Ressources',
            'resources',
            'OrderLines.order',
            'OrderLines.OrderLineDetails',
            'OrderLines.Product',
            'OrderLines.files',
            'OrderLines.Product.files',
            'Component.family',
            'Component.files',
            'purchaseLines.purchase',
            'purchaseLines.purchaseReceiptLines',
            'StockMove',
            'taskActivities.user',
            'taskActivities.resource',
        ])->findOrFail($id);

        $previousTask = null;
        $nextTask     = null;

        // Phase 10 : prev/next fonctionne aussi pour une tâche rangée sous un
        // sous-ensemble — on cherche d'abord parmi les voisines du même SA, et
        // à défaut sur l'ensemble des tâches de la ligne de commande racine.
        if ($task->order_lines_id || $task->sub_assembly_id) {
            $siblingQuery = $task->sub_assembly_id
                ? Task::where('sub_assembly_id', $task->sub_assembly_id)
                : Task::where('order_lines_id', $task->order_lines_id);
            $previousTask = (clone $siblingQuery)
                ->where('ordre', '<', $task->ordre)
                ->orderBy('ordre', 'desc')
                ->first(['id', 'ordre', 'label']);
            $nextTask = (clone $siblingQuery)
                ->where('ordre', '>', $task->ordre)
                ->orderBy('ordre', 'asc')
                ->first(['id', 'ordre', 'label']);
        }

        // État de marche (Play / Pause / Fin) : seules ces activités comptent ; une
        // déclaration de quantités ne doit pas faire croire que la tâche est arrêtée.
        $lastActivity    = TaskActivities::where('task_id', $id)
            ->whereIn('type', [TaskActivities::TYPE_START, TaskActivities::TYPE_END, TaskActivities::TYPE_FINISH])
            ->orderByDesc('id')
            ->first(['id', 'type']);
        $serviceResources = $task->service
            ? $task->service->Ressources->where('is_labor', false)->map(fn ($r) => ['id' => $r->id, 'label' => $r->label])->values()
            : [];
        $serviceLaborResources = $task->service
            ? $task->service->Ressources->where('is_labor', true)->map(fn ($r) => ['id' => $r->id, 'label' => $r->label])->values()
            : [];

        // Une tâche porte au plus une ligne par rôle : la machine et, si elle en
        // consomme, la main-d'œuvre. Ne jamais repartir du premier venu.
        $machineRow = $task->resources->firstWhere('pivot.role', TaskResources::ROLE_MACHINE);
        $laborRow   = $task->resources->firstWhere('pivot.role', TaskResources::ROLE_LABOR);

        $selectedResourceId      = $machineRow?->id;
        $selectedLaborResourceId = $laborRow?->id;
        $userforcedResource      = ($machineRow?->pivot->source ?? null) === TaskResources::SOURCE_FORCED;

        $stockLocations = $task->component_id
            ? StockLocationProducts::where('products_id', $task->component_id)
                ->get(['id', 'products_id'])
                ->map(fn ($s) => ['id' => $s->id, 'current_stock' => $s->getCurrentStockMove()])
                ->values()
            : [];

        $reservation = null;
        if ($task->component_id) {
            $r = StockReservation::where('task_id', $task->id)
                ->where('products_id', $task->component_id)
                ->first(['qty_requested', 'qty_reserved', 'qty_missing']);
            if ($r) {
                $reservation = [
                    'requested' => (float) $r->qty_requested,
                    'reserved'  => (float) $r->qty_reserved,
                    'missing'   => (float) $r->qty_missing,
                ];
            }
        }

        $timeline = $this->buildTimeline($task);

        // Ligne de commande directe, sinon remontée par les sous-ensembles : une
        // opération de sous-ensemble ne porte que `sub_assembly_id`.
        $ol = $this->productionRelease->orderLineOf($task);
        $ol?->loadMissing('order', 'OrderLineDetails', 'Product');

        $orderLines = null;
        if ($ol) {
            $orderLines = [
                'id'        => $ol->id,
                'orders_id' => $ol->orders_id,
                'label'     => $ol->label,
                'qty'       => $ol->qty,
                'order'     => $ol->order ? ['id' => $ol->order->id, 'code' => $ol->order->code] : null,
                'picture'   => $ol->OrderLineDetails?->picture,
                'product'   => $ol->product_id ? [
                    'id'           => $ol->Product->id,
                    'label'        => $ol->Product->label,
                    'drawing_file' => $ol->Product->drawing_file,
                ] : null,
            ];
        }

        // Option « masquer les temps » : retirés de la réponse, pas seulement de
        // l'écran. Coût, prix et marge ne sont jamais envoyés à l'atelier.
        $timesHidden = app(ProductionTimesVisibility::class)->hiddenFor(Auth::user());

        return response()->json([
            'id'                  => $task->id,
            'label'               => $task->label,
            'ordre'               => $task->ordre,
            'type'                => $task->type,
            'status_id'           => $task->status_id,
            'methods_services_id' => $task->methods_services_id,
            'order_lines_id'      => $task->order_lines_id,
            // ligne de commande racine (directe ou par les sous-ensembles) ; null =
            // tâche de devis ou de gamme d'article
            'root_order_line_id'  => $ol?->id,
            'component_id'      => $task->component_id,
            'seting_time'         => $timesHidden ? null : $task->seting_time,
            'unit_time'           => $timesHidden ? null : $task->unit_time,
            'qty'                 => $task->qty,
            'end_date'            => $task->end_date,
            'not_recalculate'     => (bool) $task->not_recalculate,
            'times_hidden'        => $timesHidden,
            // computed
            'total_log_time'      => $timesHidden ? null : $task->getTotalLogTime(),
            'total_log_seconds'   => $timesHidden ? null : $task->getTotalLogSeconds(),
            'total_log_good_qt'   => $task->getTotalLogGoodQt(),
            'total_log_bad_qt'    => $task->getTotalLogBadQt(),
            'total_net_good_qt'   => $task->getTotalNetGoodQt(),
            'trs'                 => $timesHidden ? null : $task->getTRSAttribute(),
            'progress'            => $timesHidden ? null : $task->progress(),
            'formatted_end_date'  => $task->getFormattedEndDateAttribute(),
            'total_time'          => $timesHidden ? null : $task->TotalTime(),
            'order_qty'           => $task->GetOrderQtyLine(),
            // relations
            'status'              => $task->status ? ['id' => $task->status->id, 'title' => $task->status->title] : null,
            'service'             => $task->service ? [
                'id'      => $task->service->id,
                'label'   => $task->service->label,
                'type'    => $task->service->type,
                'picture' => $task->service->picture,
                'color'   => $task->service->color,
            ] : null,
            'resources'           => $task->resources->map(fn ($r) => [
                'id'                  => $r->id,
                'label'               => $r->label,
                'picture'             => $r->picture,
                'role'                => $r->pivot->role,
                'source'              => $r->pivot->source,
                'load_factor'         => (float) $r->pivot->load_factor,
                // conservé pour le front existant, dérivé de `source`
                'userforced_ressource'=> $r->pivot->source === TaskResources::SOURCE_FORCED ? 1 : 0,
            ])->values(),
            'order_lines'         => $orderLines,
            'component'           => $task->Component ? [
                'id'           => $task->Component->id,
                'code'         => $task->Component->code,
                'label'        => $task->Component->label,
                'drawing_file' => $task->Component->drawing_file,
                // format de tôle : l'écran propose de remettre la chute en stock
                'x_size'       => $task->Component->x_size !== null ? (float) $task->Component->x_size : null,
                'y_size'       => $task->Component->y_size !== null ? (float) $task->Component->y_size : null,
                // barre / tube : la chute se saisit en longueur seule
                'is_bar'       => SheetRemnants::isBar($task->Component),
            ] : null,
            // navigation
            'previous_task'       => $previousTask,
            'next_task'           => $nextTask,
            // activity
            'last_activity_type'  => $lastActivity?->type,
            // resources
            'service_resources'         => $serviceResources,
            'service_labor_resources'   => $serviceLaborResources,
            'selected_resource_id'      => $selectedResourceId,
            'selected_labor_resource_id'=> $selectedLaborResourceId,
            'userforced_resource'       => $userforcedResource,
            // stock
            'stock_locations'     => $stockLocations,
            'reservation'         => $reservation,
            // lots (coulées) consommés sur la tâche ; vide sans suivi par lot
            'consumed_batches'    => $this->consumedBatches($task),
            // timeline
            'timeline'            => $timeline,
            // documents (plan, 3D, DXF...) shown by the operator viewer
            'documents'           => $this->buildDocuments($task),
            // contrôle : plan de contrôle validé de l'article, dossier de la ligne
            'inspection'          => app(TaskInspection::class)->summary($task),
            // bon pour fabrication : message si le démarrage est bloqué, sinon null
            'release_blocked'     => $this->productionRelease->blockingReason($task),
            // visa de libération de la phase : null si le poste n'en demande pas
            // et qu'aucune précédente n'attend son visa (écran inchangé)
            'phase_release'       => app(TaskRelease::class)->payload($task, Auth::user()),
            // soudage : mode opératoire de l'opération et avertissement si la
            // qualification du soudeur connecté ne le couvre pas ; null sans DMOS
            'welding'             => app(\App\Services\Welding\WelderQualifications::class)->payload($task, Auth::user()),
        ]);
    }

    /**
     * Rank of a document in the operator viewer, lowest wins.
     *
     * The order was set by production: a 3D model first, then the drawing, then
     * the flat pattern. `geo` (RADAN source) has no inline viewer and sits last
     * of the requested formats, images being only a fallback after that.
     */
    private function documentRank(string $kind, ?string $extension): int
    {
        if ($extension === 'geo') {
            return 5;
        }

        return match ($kind) {
            FileKindResolver::KIND_BREP   => 0,  // step, stp, iges, igs, brep
            FileKindResolver::KIND_DOC    => 1,  // pdf
            FileKindResolver::KIND_CAD2D  => 2,  // dxf
            FileKindResolver::KIND_VECTOR => 3,  // svg
            FileKindResolver::KIND_MESH   => 4,  // stl, obj, 3mf...
            FileKindResolver::KIND_IMAGE  => 6,
            default                       => 7,
        };
    }

    /**
     * Documents an operator may need on the task screen, most relevant first.
     *
     * Sources are walked from the most specific to the most generic: files
     * attached to this very order line override the ones carried by the product,
     * and the consumed component comes last. The legacy `products.drawing_file`
     * column is only used when the product carries nothing in the GED, so a
     * migrated product does not show its drawing twice.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildDocuments(Task $task): array
    {
        $documents = [];
        $seen      = [];

        $push = function ($file, string $source) use (&$documents, &$seen) {
            if ($file === null || isset($seen[$file->id])) {
                return;
            }

            $seen[$file->id] = true;
            $kind            = $file->kind ?? FileKindResolver::KIND_OTHER;
            $extension       = $file->extension ? mb_strtolower($file->extension) : null;

            $documents[] = [
                'id'           => $file->id,
                'name'         => $file->original_file_name ?: $file->name,
                'extension'    => $extension,
                'kind'         => $kind,
                'icon'         => $file->icon,
                'is_viewable'  => $file->is_viewable,
                'view_url'     => $file->view_url,
                'preview_url'  => $file->preview_url,
                'download_url' => $file->download_url,
                'source'       => $source,
                'rank'         => $this->documentRank($kind, $extension),
            ];
        };

        $orderLine = $task->OrderLines;
        $product   = $orderLine?->Product;

        if ($orderLine) {
            foreach ($orderLine->files as $file) {
                $push($file, 'order_line');
            }
        }

        if ($product) {
            foreach ($product->files as $file) {
                $push($file, 'product');
            }

            // Pre-GED products only carry the legacy path columns.
            if ($product->files->isEmpty()) {
                foreach ($this->legacyDocuments($product, 'product') as $legacy) {
                    $documents[] = $legacy;
                }
            }
        }

        if ($task->Component) {
            foreach ($task->Component->files as $file) {
                $push($file, 'component');
            }

            if ($task->Component->files->isEmpty()) {
                foreach ($this->legacyDocuments($task->Component, 'component') as $legacy) {
                    $documents[] = $legacy;
                }
            }
        }

        usort($documents, fn ($a, $b) => $a['rank'] <=> $b['rank']);

        return $documents;
    }

    /**
     * Documents rebuilt from the legacy `products.*_file` columns, served by
     * LegacyFileController on their historical public URLs.
     *
     * @return array<int, array<string, mixed>>
     */
    private function legacyDocuments($product, string $source): array
    {
        $columns = [
            'drawing_file' => '/drawing/',
            'stl_file'     => '/stl/',
            'svg_file'     => '/svg/',
        ];

        $documents = [];

        foreach ($columns as $column => $prefix) {
            $name = $product->{$column} ?? null;

            if (empty($name)) {
                continue;
            }

            $extension = FileKindResolver::extensionOf($name);
            $kind      = FileKindResolver::fromExtension($extension);
            $url       = $prefix . rawurlencode($name);

            $documents[] = [
                'id'           => 'legacy-' . $source . '-' . $column,
                'name'         => $name,
                'extension'    => $extension,
                'kind'         => $kind,
                'icon'         => FileKindResolver::icon($kind),
                'is_viewable'  => FileKindResolver::isViewable($kind),
                'view_url'     => $url,
                'download_url' => $url,
                'source'       => $source,
                'rank'         => $this->documentRank($kind, $extension),
            ];
        }

        return $documents;
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/start
    // -------------------------------------------------------------------------
    public function start(int $id)
    {
        // Bon pour fabrication : refus avant toute écriture. Achats, matière et
        // sous-traitance ne sont jamais concernés (ProductionRelease).
        $reason = $this->productionRelease->blockingReason(Task::with('service', 'OrderLines')->findOrFail($id));
        if ($reason !== null) {
            return response()->json(['message' => $reason, 'production_release' => false], 422);
        }

        $this->taskService->recordTaskActivity($id, TaskActivities::TYPE_START, 0, 0);

        $status = Status::where('title', 'In progress')->first()
               ?? Status::where('title', 'In Progress')->first();

        if ($status) {
            Task::where('id', $id)->update(['status_id' => $status->id]);
            event(new \App\Events\TaskChangeStatu($id));
        }

        // Dossier de contrôle créé au démarrage quand l'article a un plan validé.
        // Un échec ici ne doit jamais empêcher de démarrer la production.
        try {
            app(TaskInspection::class)->dossierFor(Task::with('OrderLines.Product', 'OrderLines.order')->find($id), create: true);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['success' => true]);
    }

    // -------------------------------------------------------------------------
    // POST|DELETE /production/Task/Statu/Api/{id}/release (permission task-release)
    // -------------------------------------------------------------------------
    public function release(Request $request, int $id, TaskRelease $release)
    {
        $validated = $request->validate(['comment' => 'nullable|string|max:2000']);
        $task = Task::with('service', 'status')->findOrFail($id);

        try {
            $release->release($task, Auth::user(), TaskRelease::SOURCE_MANUAL, $validated['comment'] ?? null);
        } catch (TaskReleaseException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => __('task_release.released_ok')]);
    }

    public function revokeRelease(int $id, TaskRelease $release)
    {
        $task = Task::findOrFail($id);

        try {
            $release->revoke($task, Auth::user());
        } catch (TaskReleaseException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => __('task_release.revoked_ok')]);
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/pause
    // -------------------------------------------------------------------------
    public function pause(int $id)
    {
        $this->taskService->recordTaskActivity($id, TaskActivities::TYPE_END, 0, 0);
        return response()->json(['success' => true]);
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/add-time
    // « + du temps » : durée oubliée, ajoutée pour l'utilisateur connecté.
    // -------------------------------------------------------------------------
    public function addTime(Request $request, int $id, ManualTimeEntry $entry)
    {
        $validated = $request->validate([
            'minutes' => 'required|integer|min:1|max:' . ManualTimeEntry::MAX_MINUTES,
        ]);

        $task = Task::with('service', 'OrderLines')->findOrFail($id);

        // Du temps passé sur une opération = elle a démarré : même règle que Play.
        $reason = $this->productionRelease->blockingReason($task);
        if ($reason !== null) {
            return response()->json(['message' => $reason, 'production_release' => false], 422);
        }

        try {
            $slot = $entry->add($task, Auth::user(), (int) $validated['minutes']);
        } catch (ManualTimeEntryException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $sameDay = $slot['start']->isSameDay(now());

        return response()->json([
            'message' => __($sameDay ? 'manual_time.added' : 'manual_time.added_on', [
                'duration' => ManualTimeEntry::formatMinutes((int) $validated['minutes']),
                'date'     => $slot['start']->format('d/m'),
                'start'    => $slot['start']->format('H:i'),
                'end'      => $slot['end']->format('H:i'),
            ]),
            'start' => $slot['start']->toIso8601String(),
            'end'   => $slot['end']->toIso8601String(),
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/finish
    // -------------------------------------------------------------------------
    public function finish(int $id)
    {
        $this->taskService->recordTaskActivity($id, TaskActivities::TYPE_FINISH, 0, 0);

        $status = Status::where('title', 'Finished')->first();
        if ($status) {
            Task::where('id', $id)->update(['status_id' => $status->id]);
            event(new \App\Events\TaskChangeStatu($id));
        }

        return response()->json(['success' => true]);
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/good-qty
    // -------------------------------------------------------------------------
    public function goodQty(Request $request, int $id)
    {
        $request->validate(['qty' => 'required|numeric|min:0']);

        $this->taskService->recordTaskActivity($id, TaskActivities::TYPE_DECLARE_GOOD, $request->qty, 0);

        return response()->json(['success' => true]);
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/good-qty-stock
    // -------------------------------------------------------------------------
    public function goodQtyStock(Request $request, int $id)
    {
        $request->validate([
            'qty'          => 'required|numeric|min:0',
            'component_id' => 'required|integer',
            'remnants'     => 'nullable|array',
        ]);

        $qty         = (float) $request->qty;
        $componentId = (int) $request->component_id;
        $userId      = Auth::id();

        // Seul le composant de la tâche se sort depuis cette tâche.
        $task = Task::findOrFail($id);
        if ((int) $task->component_id !== $componentId) {
            return response()->json(['message' => __('stock_remnants.task_withdraw_wrong_component')], 422);
        }

        try {
            $remnants = app(SheetRemnants::class)->normalize($request->input('remnants'), null, Products::with('family')->find($componentId));
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Sérialise les consommations concurrentes sur ce composant :
        // verrou pessimiste sur les StockLocationProducts + calcul du
        // disponible en un unique SUM agrégé sous ce verrou.
        try {
            $withdrawn = $this->withdrawForTask($id, $qty, $componentId, $userId, $remnants);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Une sortie de matière n'est pas une déclaration de pièces bonnes : aucune
        // activité, le journal de la tâche liste déjà les mouvements de stock.
        $format = fn (float $v) => rtrim(rtrim(number_format($v, 3, ',', ''), '0'), ',');
        if ($withdrawn <= 0.0001) {
            return response()->json(['message' => __('stock_remnants.task_withdraw_none')], 422);
        }

        $partial = $withdrawn + 0.0001 < $qty;

        return response()->json([
            'success'        => true,
            'withdrawn'      => $withdrawn,
            'negative_stock' => $partial,
            'message'        => $partial
                ? __('stock_remnants.task_withdraw_partial', ['done' => $format($withdrawn), 'qty' => $format($qty)])
                : __('stock_remnants.task_withdraw_done', ['qty' => $format($withdrawn)]),
        ]);
    }

    /**
     * Sortie FIFO du composant de la tâche, puis remise en stock des chutes sur la
     * ligne et le lot de la dernière sortie (pièce au format de l'article).
     *
     * @param  array<int, array{x_size: float, y_size: float, qty: int}>  $remnants
     * @return float quantité réellement sortie (moins que demandé si le stock n'a pas suffi)
     */
    private function withdrawForTask(int $id, float $qty, int $componentId, ?int $userId, array $remnants): float
    {
        return DB::transaction(function () use ($id, $qty, $componentId, $userId, $remnants) {
            $remaining = $qty;
            $lastMove = null;

            $stocks = StockLocationProducts::where('products_id', $componentId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            foreach ($stocks as $stock) {
                $available = (float) StockMove::where('stock_location_products_id', $stock->id)
                    ->selectRaw("
                        COALESCE(SUM(CASE
                            WHEN typ_move IN (1,3,5,12,14) THEN qty
                            WHEN typ_move IN (2,4,6,9,15)  THEN -qty
                            ELSE 0
                        END), 0) AS available
                    ")
                    ->value('available');

                $toWithdraw = min($available, $remaining);
                if ($toWithdraw <= 0) {
                    continue;
                }

                // Une sortie par pièce prise (pièces entières d'abord, la plus ancienne en
                // premier, puis les chutes) : la tâche garde la coulée consommée et la
                // liste des pièces sait laquelle est partie. Sans lot ni format, une seule sortie.
                foreach ($this->splitByPiece($stock, $toWithdraw) as [$attributes, $tracability, $part]) {
                    $lastMove = StockMove::create($attributes + [
                        'user_id'                    => $userId,
                        'qty'                        => $part,
                        'stock_location_products_id' => $stock->id,
                        'task_id'                    => $id,
                        'tracability'                => $tracability,
                        'typ_move'                   => 2,
                    ]);
                }

                $remaining -= $toWithdraw;
                if ($remaining <= 0) break;
            }

            if ($remnants !== []) {
                if (! $lastMove) {
                    // Rien n'est sorti : pas de pièce d'où viendrait la chute.
                    throw new \DomainException(__('stock_remnants.task_withdraw_none'));
                }
                // Chute découpée dans la dernière pièce sortie : ses dimensions bornent la chute.
                app(SheetRemnants::class)->putBack(
                    $lastMove,
                    $remnants,
                    (float) $lastMove->qty,
                    $lastMove->x_size !== null ? (float) $lastMove->x_size : null,
                    $lastMove->y_size !== null ? (float) $lastMove->y_size : null,
                    $lastMove->z_size !== null ? (float) $lastMove->z_size : null,
                );
            }

            return $qty - max(0.0, $remaining);
        });
    }

    /**
     * Répartit une sortie sur les pièces d'un emplacement (SheetRemnants::consumptionOrder) :
     * pièces au format de l'article d'abord, en FIFO, puis les chutes. Chaque part
     * recopie le lot et la géométrie de sa pièce. Un reliquat éventuel part sans lot.
     *
     * @return array<int, array{0: array<string, mixed>, 1: string|null, 2: float}>
     */
    private function splitByPiece(StockLocationProducts $stock, float $qty): array
    {
        $parts = [];
        foreach (app(SheetRemnants::class)->consumptionOrder($stock) as $piece) {
            $take = min($piece['qty'], $qty);
            if ($take <= 0) {
                continue;
            }
            $parts[] = [
                SheetRemnants::pieceAttributes($piece),
                $piece['batch_code'],
                $take,
            ];
            $qty -= $take;
            if ($qty <= 0.0001) {
                $qty = 0;
                break;
            }
        }

        if ($qty > 0) {
            $parts[] = [[], null, $qty];
        }

        return $parts;
    }

    /**
     * Lots consommés par la tâche (sorties type 2), regroupés par lot, avec leur coulée.
     *
     * @return array<int, array<string, mixed>>
     */
    private function consumedBatches(Task $task): array
    {
        $moves = $task->StockMove->where('typ_move', 2)->whereNotNull('batch_id');
        if ($moves->isEmpty()) {
            return [];
        }

        $batches = Batch::whereIn('id', $moves->pluck('batch_id')->unique())->get()->keyBy('id');
        $canSee  = Auth::user()?->can('stock-lot-serial-management');

        return $moves->groupBy('batch_id')->map(function ($group, $batchId) use ($batches, $canSee) {
            $batch = $batches->get($batchId);

            return [
                'id'                  => (int) $batchId,
                'code'                => $batch?->code,
                'heat_number'         => $batch?->heat_number,
                'supplier_batch_code' => $batch?->supplier_batch_code,
                'certificate_type'    => $batch?->certificate_type,
                'qty'                 => (float) $group->sum('qty'),
                'url'                 => $canSee ? route('products.batches.show', ['batch' => $batchId]) : null,
            ];
        })->values()->all();
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/bad-qty
    // -------------------------------------------------------------------------
    public function badQty(Request $request, int $id)
    {
        $request->validate(['qty' => 'required|numeric|min:0']);

        $this->taskService->recordTaskActivity($id, TaskActivities::TYPE_DECLARE_BAD, 0, $request->qty);

        return response()->json(['success' => true]);
    }

    // -------------------------------------------------------------------------
    // PUT /production/Task/Statu/Api/{id}/date
    // -------------------------------------------------------------------------
    public function updateDate(Request $request, int $id)
    {
        $request->validate(['end_date' => 'required|date']);

        $notRecalculate = $request->boolean('not_recalculate') ? 1 : 0;

        Task::findOrFail($id)->fill([
            'not_recalculate' => $notRecalculate,
            'end_date'        => $request->end_date,
        ])->save();

        return response()->json(['success' => true]);
    }

    // -------------------------------------------------------------------------
    // PUT /production/Task/Statu/Api/{id}/resource
    // -------------------------------------------------------------------------
    public function updateResource(Request $request, int $id)
    {
        $task = Task::findOrFail($id);

        // La ressource doit savoir réaliser le service de la tâche : un simple
        // exists: laissait forcer une tâche de découpe sur une plieuse.
        $request->validate([
            'resource_id' => [
                'required',
                Rule::exists('methods_ressource_service', 'methods_ressources_id')
                    ->where('methods_services_id', $task->methods_services_id),
            ],
        ], [
            'resource_id.exists' => __('general_content.resource_not_in_service_trans_key'),
        ]);

        $resource = MethodsRessources::findOrFail($request->resource_id);

        // Le rôle découle de la nature de la ressource, il n'est pas choisi par
        // l'appelant : une capacité humaine ne peut pas être forcée comme machine.
        // Le sync porte sur la relation du rôle concerné et laisse l'autre en place.
        if ($resource->is_labor) {
            $machine    = $task->machineResource()->first();
            $loadFactor = (float) ($machine?->labor_ratio ?: 1);

            $task->laborResource()->sync([
                $resource->id => ['source' => TaskResources::SOURCE_FORCED, 'load_factor' => $loadFactor],
            ]);
        } else {
            $task->machineResource()->sync([
                $resource->id => ['source' => TaskResources::SOURCE_FORCED, 'load_factor' => 1],
            ]);
        }

        return response()->json(['success' => true]);
    }

    // -------------------------------------------------------------------------
    // POST /production/Task/Statu/Api/{id}/nc
    // -------------------------------------------------------------------------
    public function createNc(int $id)
    {
        $task = Task::with('OrderLines.order')->findOrFail($id);

        $companieId = $task->OrderLines?->order?->companies_id;
        $serviceId  = $task->methods_services_id;

        $this->qualityNonConformityService->createNC($id, $companieId, $serviceId, 'task');

        return response()->json([
            'success'      => true,
            'redirect_url' => route('quality.nonConformitie'),
        ]);
    }

    // -------------------------------------------------------------------------
    // Private: build timeline array sorted by datetime desc
    // -------------------------------------------------------------------------
    private function buildTimeline(Task $task): array
    {
        $timeline = [];

        foreach ($task->StockMove as $move) {
            [$icon, $content] = match ($move->typ_move) {
                3       => ['fas fa-list bg-primary', __('general_content.new_entry_stock_trans_key') . ' x' . $move->qty . ' - ' . __('general_content.purchase_order_reception_trans_key')],
                2, 6    => ['fas fa-list bg-warning', __('general_content.new_sorting_stock_trans_key') . ' x' . ($move->qty + 0) . ' - ' . __('general_content.task_allocation_trans_key')
                    . ($move->tracability ? ' — ' . $move->tracability : '')],
                default => ['fas fa-list bg-secondary', 'Stock move x' . $move->qty],
            };

            $timeline[] = [
                'datetime_iso' => $move->created_at->toIso8601String(),
                'date_label'   => $move->created_at->format('d M Y'),
                'icon_class'   => $icon,
                'content'      => $content,
                'details'      => $move->created_at->format('d F Y - H:i:s'),
            ];
        }

        foreach ($task->taskActivities as $activity) {
            $userName = $activity->user?->name ?? 'System';

            [$icon, $content] = match ($activity->type) {
                TaskActivities::TYPE_START         => ['fas fa-play-circle bg-primary',   $userName . ' - ' . __('general_content.set_to_start_trans_key')],
                TaskActivities::TYPE_END           => ['fas fa-stop-circle bg-warning',   $userName . ' - ' . __('general_content.set_to_end_trans_key')],
                TaskActivities::TYPE_FINISH        => ['fas fa-check-circle bg-info',     $userName . ' - ' . __('general_content.set_to_finish_trans_key')],
                TaskActivities::TYPE_DECLARE_GOOD  => ['fas fa-thumbs-up bg-success',     $userName . ' - ' . __('general_content.declare_finish_trans_key') . ' ' . $activity->good_qt . ' ' . __('general_content.part_trans_key')],
                TaskActivities::TYPE_DECLARE_BAD   => ['fas fa-thumbs-down bg-danger',    $userName . ' - ' . __('general_content.declare_rejected_trans_key') . ' ' . $activity->bad_qt . ' ' . __('general_content.part_trans_key')],
                TaskActivities::TYPE_COMMENT       => ['fas fa-comment-dots bg-secondary', $userName . ' - ' . $activity->comment],
                default                            => ['fas fa-circle bg-secondary',       $userName],
            };

            $timeline[] = [
                'datetime_iso' => $activity->created_at->toIso8601String(),
                'date_label'   => $activity->created_at->format('d M Y'),
                'icon_class'   => $icon,
                'content'      => $content,
                // Ressource figée à la déclaration : la traçabilité reste juste
                // même si la tâche est réaffectée par la suite.
                'details'      => $activity->created_at->format('d F Y - H:i:s')
                    . ($activity->resource ? ' — ' . $activity->resource->label : ''),
            ];
        }

        // Plus les lignes regroupées (PurchaseTaskGrouping) portées par une autre opération
        $groupedLines = \App\Models\Purchases\PurchaseLines::query()
            ->whereIn('id', \App\Models\Purchases\PurchaseLineTask::where('task_id', $task->id)
                ->whereNotNull('purchase_line_id')->select('purchase_line_id'))
            ->where('tasks_id', '!=', $task->id)
            ->with(['purchase', 'purchaseReceiptLines'])
            ->get();

        foreach ($task->purchaseLines->concat($groupedLines) as $line) {
            $timeline[] = [
                'datetime_iso' => $line->created_at->toIso8601String(),
                'date_label'   => $line->created_at->format('d M Y'),
                'icon_class'   => 'fas fa-calendar-alt bg-success',
                'content'      => __('general_content.purchase_trans_key') . ' ' . ($line->purchase?->code ?? '?') . ' - ' . __('general_content.qty_reciept_trans_key') . ': ' . $line->receipt_qty . '/' . $line->qty,
                'details'      => $line->created_at->format('d F Y - H:i:s'),
            ];

            foreach ($line->purchaseReceiptLines as $receipt) {
                $timeline[] = [
                    'datetime_iso' => $receipt->created_at->toIso8601String(),
                    'date_label'   => $receipt->created_at->format('d M Y'),
                    'icon_class'   => 'fas fa-calendar-alt bg-warning',
                    'content'      => __('general_content.po_receipt_trans_key') . ' ' . $receipt->label . ' - ' . __('general_content.qty_reciept_trans_key') . ': ' . $receipt->receipt_qty,
                    'details'      => $receipt->created_at->format('d F Y - H:i:s'),
                ];
            }
        }

        $timeline[] = [
            'datetime_iso' => $task->created_at->toIso8601String(),
            'date_label'   => $task->created_at->format('d M Y'),
            'icon_class'   => 'fa fa-tags bg-primary',
            'content'      => 'Task créée',
            'details'      => $task->created_at->format('d F Y - H:i:s'),
        ];

        usort($timeline, fn ($a, $b) => strcmp($b['datetime_iso'], $a['datetime_iso']));

        return $timeline;
    }
}

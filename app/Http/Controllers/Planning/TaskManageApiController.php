<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Listeners\CheckOrderLineTaskStatus;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsStandardNomenclature;
use App\Models\Methods\MethodsStandardTask;
use App\Models\Methods\MethodsTools;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\SubAssemblyDetail;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Admin\Factory;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\QuoteLines;
use App\Enums\TaskDependencyLagUnit;
use App\Enums\TaskDependencyType;
use App\Models\Planning\TaskDependency;
use App\Services\Files\LineThumbnailFile;
use App\Services\Planning\BillOfMaterialsCopier;
use App\Services\Planning\DependencyEdge;
use App\Services\Planning\DependencyGraph;
use App\Services\Planning\SubAssemblyTree;
use App\Services\Products\ProductCatalogAccess;
use App\Services\Workflow\LineExpandedDetail;
use App\Services\Workflow\LineTasksSummary;
use App\Services\Imports\SpreadsheetReader;
use App\Support\Planning\DependencyNotation;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TaskManageApiController extends Controller
{
    public function __construct(private SubAssemblyTree $tree)
    {
    }

    // -------------------------------------------------------------------------
    // Context resolution helpers
    // -------------------------------------------------------------------------

    /**
     * Resolve the Line model (QuoteLine, OrderLine, Product, SubAssembly…)
     * from the URL discriminator triplet.
     */
    private function resolveLine(string $idType, string $idPage, string $idLine): mixed
    {
        return match ($idType) {
            'quote_lines_id'       => QuoteLines::findOrFail($idLine),
            'order_lines_id'       => OrderLines::findOrFail($idLine),
            'products_id'          => Products::findOrFail($idPage),
            'sub_assembly_id'      => SubAssembly::findOrFail($idLine),
            'nomenclature_lines_id'=> MethodsStandardNomenclature::findOrFail($idPage),
            'generic'              => (object) ['id' => null, 'label' => '', 'qty' => 1],
            default                => abort(404),
        };
    }

    /**
     * Return the product_id associated with the current line context
     * (used to pre-filter tools linked to that product).
     */
    private function resolveContextProductId(string $idType, string $idLine): ?int
    {
        return match ($idType) {
            'products_id'     => (int) $idLine,
            'quote_lines_id'  => (int) (QuoteLines::whereKey($idLine)->value('product_id') ?? 0) ?: null,
            'order_lines_id'  => (int) (OrderLines::whereKey($idLine)->value('product_id') ?? 0) ?: null,
            'sub_assembly_id' => (int) (SubAssembly::whereKey($idLine)->value('products_id') ?? 0) ?: null,
            default           => null,
        };
    }

    /**
     * Canonical qty for the line (used in cost formula for TechCut).
     */
    private function resolveLineQty(string $idType, mixed $line): float
    {
        return match ($idType) {
            'products_id', 'nomenclature_lines_id' => 1.0,
            default => (float) ($line->qty ?? 1),
        };
    }

    /**
     * Check whether a tool is already booked in the given date range,
     * optionally excluding a task id (for updates).
     */
    private function toolIsAlreadyBooked(?int $toolId, ?string $start, ?string $end, ?int $excludeTaskId = null): bool
    {
        if (!$toolId || !$start || !$end) {
            return false;
        }

        $query = Task::where('methods_tools_id', $toolId)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('start_date', [$start, $end])
                  ->orWhereBetween('end_date', [$start, $end])
                  ->orWhere(function ($q2) use ($start, $end) {
                      $q2->where('start_date', '<=', $start)
                         ->where('end_date', '>=', $end);
                  });
            });

        if ($excludeTaskId) {
            $query->where('id', '!=', $excludeTaskId);
        }

        return $query->exists();
    }

    // -------------------------------------------------------------------------
    // Format helpers
    // -------------------------------------------------------------------------

    private function formatTask(Task $task, string $currency): array
    {
        return [
            'id'                   => $task->id,
            'ordre'                => $task->ordre,
            'label'                => $task->label,
            'code'                 => $task->code,
            'type'                 => $task->type,
            'methods_services_id'  => $task->methods_services_id,
            'service'              => $task->service
                ? ['id' => $task->service->id, 'code' => $task->service->code, 'label' => $task->service->label,
                   'color' => $task->service->color, 'picture' => $task->service->picture,
                   'margin' => (float) $task->service->margin, 'hourly_rate' => (float) $task->service->hourly_rate]
                : null,
            'component_id'         => $task->component_id,
            'component'            => $task->Component
                ? ['id' => $task->Component->id, 'code' => $task->Component->code, 'label' => $task->Component->label]
                : null,
            'methods_tools_id'     => $task->methods_tools_id,
            'welding_procedure_id' => $task->welding_procedure_id,
            'tool'                 => $task->MethodsTools
                ? ['id' => $task->MethodsTools->id, 'code' => $task->MethodsTools->code, 'label' => $task->MethodsTools->label]
                : null,
            'seting_time'          => (float) $task->seting_time,
            'unit_time'            => (float) $task->unit_time,
            'qty'                  => (float) ($task->qty ?? 0),
            'planned_qty'          => $task->planned_qty !== null ? (float) $task->planned_qty : null,
            'unit_cost'            => (float) $task->unit_cost,
            'unit_price'           => (float) $task->unit_price,
            'start_date'           => $task->start_date,
            'end_date'             => $task->end_date,
            'status_id'            => $task->status_id,
            'status'               => $task->status
                ? ['id' => $task->status->id, 'title' => $task->status->title]
                : null,
            'progress'             => (float) $task->progress(),
            'total_time'           => (float) $task->TotalTime(),
            'currency'             => $currency,
        ];
    }

    /**
     * $childrenCounts / $taskCounts : tables id => compteurs, fournies en lot par
     * initialDataJson / treeJson pour éviter N+1 ; null = requêtes unitaires
     * d'existence / comptage (acceptable pour une création / mise à jour).
     */
    private function formatSubAssembly(SubAssembly $sa, ?array $childrenCounts = null, ?array $taskCounts = null): array
    {
        $subCount  = $childrenCounts !== null
            ? (int) ($childrenCounts[$sa->id] ?? 0)
            : SubAssembly::where('sub_assembly_id', $sa->id)->count();
        $taskCount = $taskCounts !== null
            ? (int) ($taskCounts[$sa->id] ?? 0)
            : Task::where('sub_assembly_id', $sa->id)->count();

        // Détails techniques (symétrique de QuoteLineDetails) : seulement si saisis,
        // null sinon — un front qui n'en a pas besoin ignore simplement le champ.
        $detail = $sa->relationLoaded('Detail') ? $sa->Detail : $sa->Detail()->first();

        return [
            'id'        => $sa->id,
            'ordre'     => $sa->ordre,
            'code'      => $sa->code,
            'label'     => $sa->label,
            'ind'       => $sa->ind,
            'equipment_tag' => $sa->equipment_tag,
            'child_id'  => $sa->child_id,
            'child'     => $sa->Child
                ? ['id' => $sa->Child->id, 'code' => $sa->Child->code, 'label' => $sa->Child->label, 'drawing_file' => $sa->Child->drawing_file ?? null]
                : null,
            'qty'                 => (float) $sa->qty,
            'unit_cost'           => $sa->unit_cost !== null ? (float) $sa->unit_cost : null,
            'unit_price'          => (float) $sa->unit_price,
            'origin'              => $sa->origin,
            'has_children'        => $subCount > 0,
            'sub_assembly_count'  => $subCount,
            'task_count'          => $taskCount,
            'detail'              => $detail ? [
                'x_size'              => $detail->x_size !== null ? (float) $detail->x_size : null,
                'y_size'              => $detail->y_size !== null ? (float) $detail->y_size : null,
                'z_size'              => $detail->z_size !== null ? (float) $detail->z_size : null,
                'x_oversize'          => $detail->x_oversize !== null ? (float) $detail->x_oversize : null,
                'y_oversize'          => $detail->y_oversize !== null ? (float) $detail->y_oversize : null,
                'z_oversize'          => $detail->z_oversize !== null ? (float) $detail->z_oversize : null,
                'diameter'            => $detail->diameter !== null ? (float) $detail->diameter : null,
                'diameter_oversize'   => $detail->diameter_oversize !== null ? (float) $detail->diameter_oversize : null,
                'material'            => $detail->material,
                'thickness'           => $detail->thickness !== null ? (float) $detail->thickness : null,
                'finishing'           => $detail->finishing,
                'weight'              => $detail->weight !== null ? (float) $detail->weight : null,
                'bend_count'          => $detail->bend_count !== null ? (int) $detail->bend_count : null,
                'material_loss_rate'  => $detail->material_loss_rate !== null ? (float) $detail->material_loss_rate : null,
                'cad_file'            => $detail->cad_file,
                'cam_file'            => $detail->cam_file,
                'cad_file_path'       => $detail->cad_file_path,
                'cam_file_path'       => $detail->cam_file_path,
                'picture'             => $detail->picture,
                'internal_comment'    => $detail->internal_comment,
                'external_comment'    => $detail->external_comment,
                'custom_requirements' => $detail->custom_requirements,
            ] : null,
        ];
    }

    /**
     * Règles de validation du détail technique d'un sous-ensemble, identiques
     * dans store et update. Préfixées par `prefix.` pour s'insérer dans la
     * validation parente sans duplication.
     */
    private function subAssemblyDetailRules(string $prefix = 'detail'): array
    {
        return [
            $prefix                        => 'nullable|array',
            $prefix.'.x_size'              => 'nullable|numeric',
            $prefix.'.y_size'              => 'nullable|numeric',
            $prefix.'.z_size'              => 'nullable|numeric',
            $prefix.'.x_oversize'          => 'nullable|numeric',
            $prefix.'.y_oversize'          => 'nullable|numeric',
            $prefix.'.z_oversize'          => 'nullable|numeric',
            $prefix.'.diameter'            => 'nullable|numeric',
            $prefix.'.diameter_oversize'   => 'nullable|numeric',
            $prefix.'.material'            => 'nullable|string|max:255',
            $prefix.'.thickness'           => 'nullable|numeric',
            $prefix.'.finishing'           => 'nullable|string|max:255',
            $prefix.'.weight'              => 'nullable|numeric',
            $prefix.'.bend_count'          => 'nullable|integer',
            $prefix.'.material_loss_rate'  => 'nullable|numeric',
            $prefix.'.cad_file'            => 'nullable|string|max:255',
            $prefix.'.cam_file'            => 'nullable|string|max:255',
            $prefix.'.cad_file_path'       => 'nullable|string|max:255',
            $prefix.'.cam_file_path'       => 'nullable|string|max:255',
            $prefix.'.internal_comment'    => 'nullable|string',
            $prefix.'.external_comment'    => 'nullable|string',
            $prefix.'.custom_requirements' => 'nullable|array',
        ];
    }

    /**
     * Upsert idempotent du détail d'un sous-ensemble : null = ne touche à rien,
     * tableau (même vide) = enregistre / écrase. Utilisé par store et update.
     */
    private function syncSubAssemblyDetail(SubAssembly $sa, ?array $detailData): void
    {
        if ($detailData === null) {
            return;
        }
        SubAssemblyDetail::updateOrCreate(
            ['sub_assemblies_id' => $sa->id],
            collect($detailData)->only([
                'x_size', 'y_size', 'z_size', 'x_oversize', 'y_oversize', 'z_oversize',
                'diameter', 'diameter_oversize', 'material', 'thickness', 'finishing',
                'weight', 'bend_count', 'material_loss_rate',
                'cad_file', 'cam_file', 'cad_file_path', 'cam_file_path', 'picture',
                'internal_comment', 'external_comment', 'custom_requirements',
            ])->all()
        );
    }

    private function formatStandardTask(\App\Models\Methods\MethodsStandardTask $task, string $currency): array
    {
        return [
            'id'                   => $task->id,
            'ordre'                => $task->ordre,
            'label'                => $task->label,
            'code'                 => $task->service?->code,
            'type'                 => $task->type,
            'methods_services_id'  => $task->methods_services_id,
            'service'              => $task->service
                ? ['id' => $task->service->id, 'code' => $task->service->code, 'label' => $task->service->label,
                   'color' => $task->service->color, 'picture' => $task->service->picture,
                   'margin' => (float) $task->service->margin, 'hourly_rate' => (float) $task->service->hourly_rate]
                : null,
            'component_id'         => $task->component_id,
            'component'            => $task->Component
                ? ['id' => $task->Component->id, 'code' => $task->Component->code, 'label' => $task->Component->label]
                : null,
            'methods_tools_id'     => $task->methods_tools_id,
            'tool'                 => $task->MethodsTools
                ? ['id' => $task->MethodsTools->id, 'code' => $task->MethodsTools->code, 'label' => $task->MethodsTools->label]
                : null,
            'seting_time'          => (float) ($task->seting_time ?? 0),
            'unit_time'            => (float) ($task->unit_time ?? 0),
            'qty'                  => (float) ($task->qty ?? 0),
            'unit_cost'            => (float) ($task->unit_cost ?? 0),
            'unit_price'           => (float) ($task->unit_price ?? 0),
            'start_date'           => null,
            'end_date'             => null,
            'status_id'            => null,
            'progress'             => 0.0,
            'total_time'           => (float) (($task->seting_time ?? 0) + ($task->unit_time ?? 0)),
            'currency'             => $currency,
        ];
    }

    // -------------------------------------------------------------------------
    // GET — initial data
    // -------------------------------------------------------------------------

    public function initialDataJson(string $idType, string $idPage, string $idLine)
    {
        abort_unless(auth()->check(), 403);

        $factory = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        // Generic mode: no parent document, empty lists. The card is only used
        // as an entry point to create standalone tasks.
        if ($idType === 'generic') {
            return response()->json([
                'line' => [
                    'id'                  => null,
                    'label'               => '',
                    'qty'                 => 1,
                    'custom_requirements' => [],
                ],
                'tasks' => [
                    'technical_cut' => [],
                    'bom'           => [],
                ],
                'sub_assemblies' => [],
            ]);
        }

        $line    = $this->resolveLine($idType, $idPage, $idLine);
        $lineQty = $this->resolveLineQty($idType, $line);

        // Custom requirements
        $detail = null;
        if ($idType === 'quote_lines_id') {
            $detail = $line->QuoteLineDetails ?? null;
        } elseif ($idType === 'order_lines_id') {
            $detail = $line->OrderLineDetails ?? null;
        }
        $customRequirements = collect($detail->custom_requirements ?? [])
            ->filter(fn($r) => !empty($r['label'] ?? null) || !empty($r['value'] ?? null))
            ->values();

        // Liens de la gamme technique, par opération (gammes de ligne et d'article).
        $dependencies = [];

        // Tasks
        if ($idType === 'nomenclature_lines_id') {
            // Standard tasks from MethodsStandardTask
            // Une tâche de modèle n'a pas de statut : pas de relation `status` à charger.
            $stdTasks = \App\Models\Methods\MethodsStandardTask::with(['service', 'Component', 'MethodsTools'])
                ->where('methods_nomenclature_standard_id', $idLine)
                ->orderBy('ordre')
                ->get();
            $techCut = $stdTasks->filter(fn($t) => in_array($t->type, [1, 7]))->values();
            $bom     = $stdTasks->filter(fn($t) => in_array($t->type, [2, 3, 4, 5, 6, 8]))->values();
            $technicalCutData = $techCut->map(fn($t) => $this->formatStandardTask($t, $currency))->values();
            $bomData          = $bom->map(fn($t) => $this->formatStandardTask($t, $currency))->values();
            $subAssembliesData = collect();
        } else {
            $fk = $idType; // e.g. 'quote_lines_id'
            $techCut = Task::with(['service', 'Component', 'MethodsTools', 'status', 'predecessorLinks'])
                ->where($fk, $idLine)
                ->whereIn('type', [1, 7])
                ->orderBy('ordre')
                ->get();
            $bom = Task::with(['service', 'Component', 'MethodsTools', 'status'])
                ->where($fk, $idLine)
                ->whereIn('type', [2, 3, 4, 5, 6, 8])
                ->orderBy('ordre')
                ->get();
            $subAssemblies = SubAssembly::with('Child')
                ->where($fk, $idLine)
                ->orderBy('ordre')
                ->get();

            // Quantité de ligne des tâches de sous-ensemble en quelques requêtes, pas par tâche.
            Task::preloadLineQuantities($techCut->concat($bom));
            $technicalCutData = $techCut->map(fn($t) => $this->formatTask($t, $currency))->values();
            $bomData          = $bom->map(fn($t) => $this->formatTask($t, $currency))->values();
            // Compteurs en 2 requêtes, pas une par ligne : enfants directs + tasks
            // (pour l'affichage « (n) (n) » aligné sur le pattern des lignes de devis).
            $subIds         = $subAssemblies->pluck('id')->all();
            $childrenCounts = $this->tree->childrenCountFor($subIds);
            $taskCounts     = empty($subIds) ? [] : Task::whereIn('sub_assembly_id', $subIds)
                ->selectRaw('sub_assembly_id, COUNT(*) as c')
                ->groupBy('sub_assembly_id')
                ->pluck('c', 'sub_assembly_id')
                ->all();
            $subAssembliesData = $subAssemblies->map(fn($sa) => $this->formatSubAssembly($sa, $childrenCounts, $taskCounts))->values();

            if (in_array($idType, ['quote_lines_id', 'order_lines_id', 'products_id', 'sub_assembly_id'], true)) {
                $dependencies = $this->routingLinks(DependencyGraph::fromTasks($techCut));
            }
        }

        return response()->json([
            'line' => [
                'id'                  => $line->id,
                'label'               => $line->label ?? ($line->code ?? ''),
                'qty'                 => $lineQty,
                'custom_requirements' => $customRequirements,
            ],
            'tasks' => [
                'technical_cut' => $technicalCutData,
                'bom'           => $bomData,
            ],
            'sub_assemblies' => $subAssembliesData,
            'dependencies'   => $dependencies,
            'breadcrumb'     => $this->buildBreadcrumb($idType, $idPage, $idLine),
        ]);
    }

    // -------------------------------------------------------------------------
    // GET — arborescence complète (vue arbre + breadcrumb)
    // -------------------------------------------------------------------------

    /**
     * Arbre complet des sous-ensembles sous une racine documentaire. Sert la
     * future vue arbre visuelle et toute navigation drill-down qui veut
     * afficher la hiérarchie en une passe.
     *
     * Périmètre : traverse `sub_assembly_id` uniquement. La traversée
     * cross-contexte via `child_id → Product` (Phase 2b) viendra plus tard —
     * la gamme d'un article rattaché reste consultable via son propre écran.
     */
    public function treeJson(string $idType, string $idPage, string $idLine)
    {
        abort_unless(auth()->check(), 403);

        if (! in_array($idType, ['quote_lines_id', 'order_lines_id', 'products_id'], true)) {
            abort(422, 'Tree view requires a document root (quote/order/product).');
        }

        $line = $this->resolveLine($idType, $idPage, $idLine);

        // BFS niveau par niveau, Child inclus. Plafonné à SubAssemblyTree::MAX_DEPTH
        // pour éviter un chargement sans fin sur une donnée corrompue.
        $roots = $this->tree->rootChildren($idType, (int) $idLine)->load('Child');
        $allNodes = $roots->keyBy('id');
        $frontier = $roots;
        $depth = 0;

        while ($frontier->isNotEmpty() && $depth++ < SubAssemblyTree::MAX_DEPTH) {
            $children = SubAssembly::whereIn('sub_assembly_id', $frontier->pluck('id')->all())
                ->with('Child')
                ->orderBy('ordre')
                ->get();

            if ($children->isEmpty()) {
                break;
            }

            $children->each(fn ($sa) => $allNodes->put($sa->id, $sa));
            $frontier = $children;
        }

        $childrenByParent = $allNodes->filter(fn ($sa) => $sa->sub_assembly_id !== null)
            ->groupBy('sub_assembly_id');

        $counts = $childrenByParent->map->count()->all();
        // Comptages des tâches pour tout l'arbre d'un coup (évite N+1 sur gros arbres).
        $allIds     = $allNodes->keys()->all();
        $taskCounts = empty($allIds) ? [] : Task::whereIn('sub_assembly_id', $allIds)
            ->selectRaw('sub_assembly_id, COUNT(*) as c')
            ->groupBy('sub_assembly_id')
            ->pluck('c', 'sub_assembly_id')
            ->all();

        $buildNode = function (SubAssembly $sa) use (&$buildNode, $childrenByParent, $counts, $taskCounts) {
            $node = $this->formatSubAssembly($sa, $counts, $taskCounts);
            $node['children'] = ($childrenByParent[$sa->id] ?? collect())
                ->map(fn ($child) => $buildNode($child))
                ->values()
                ->all();
            return $node;
        };

        return response()->json([
            'root' => [
                'type'  => $idType,
                'id'    => (int) $idLine,
                'label' => $line->label ?? ($line->code ?? ''),
            ],
            'nodes' => $roots->map($buildNode)->values()->all(),
        ]);
    }

    /**
     * GET — détail déplié d'un sous-ensemble (lecture seule) : notes, matière,
     * fichiers, vignette du plan et gamme du sous-ensemble pour une pièce,
     * même forme que le détail des lignes de devis / commande.
     */
    public function subAssemblyDetailJson(string $idType, string $idPage, int $id)
    {
        abort_unless(auth()->check(), 403);

        $sa = SubAssembly::with(['Detail', 'Child'])->findOrFail($id);

        $currency = app('Factory')->curency ?? 'EUR';
        $tasks = Task::with('service:id,label,color,picture,hourly_rate')
            ->where('sub_assembly_id', $sa->id)
            ->orderBy('ordre')
            ->get();

        // Vignette : fichiers du sous-ensemble, puis de son article. Pas
        // `LineThumbnailFile::forLine()` : `Product` d'un sous-ensemble est
        // l'article du contexte parent, pas celui du sous-ensemble.
        $planFile = null;
        foreach ([$sa, $sa->Child] as $owner) {
            if (! $owner) {
                continue;
            }
            $files = $owner->files()->whereNull('files.superseded_at')->get(LineThumbnailFile::COLUMNS);
            if ($file = LineThumbnailFile::pick($files)) {
                $planFile = LineThumbnailFile::summary($file);
                break;
            }
        }

        return response()->json(LineTasksSummary::build($tasks, (float) ($sa->qty ?: 1), $currency, config('app.locale')) + [
            'plan_file' => $planFile,
            'task_url'  => route('task.manage', ['id_type' => 'sub_assembly_id', 'id_page' => $idPage, 'id_line' => $sa->id]),
        ] + LineExpandedDetail::build($sa, $sa->Detail));
    }

    // -------------------------------------------------------------------------
    // GET — select data (dropdowns)
    // -------------------------------------------------------------------------

    public function selectDataJson(string $idType, string $idPage, string $idLine)
    {
        abort_unless(auth()->check(), 403);

        $contextProductId = $this->resolveContextProductId($idType, $idLine);

        // Tools: prefer product-linked tools, fall back to all available
        if ($contextProductId) {
            $product = Products::with('tools')->find($contextProductId);
            $tools = $product ? $product->tools->sortBy('code')->values() : MethodsTools::available()->orderBy('code')->get();
        } else {
            $tools = MethodsTools::available()->orderBy('code')->get();
        }

        return response()->json([
            'services_techcut' => MethodsServices::select('id', 'code', 'label', 'type', 'color', 'picture', 'margin', 'hourly_rate', 'ordre')
                ->whereIn('type', [1, 7])
                ->orderBy('ordre')
                ->get(),
            'services_bom' => MethodsServices::select('id', 'code', 'label', 'type', 'color', 'picture', 'margin', 'hourly_rate', 'ordre')
                ->whereIn('type', [2, 3, 4, 5, 6, 8])
                ->orderBy('ordre')
                ->get(),
            'tools' => $tools->map(fn($t) => ['id' => $t->id, 'code' => $t->code, 'label' => $t->label]),
            'products_bom' => Products::select('id', 'code', 'label', 'purchased_price', 'methods_services_id')
                ->with('service:id,type')
                ->whereRelation('service', function ($q) {
                    $q->whereIn('type', [2, 3, 4, 5, 6, 8]);
                })
                ->orderBy('code')
                ->get()
                ->map(fn($p) => ['id' => $p->id, 'code' => $p->code, 'label' => $p->label, 'purchased_price' => (float) ($p->purchased_price ?? 0)]),
            'products_subassembly' => Products::select('id', 'code', 'label', 'selling_price')
                ->with('service:id,type')
                ->whereRelation('service', 'type', 8)
                ->orderBy('code')
                ->get()
                ->map(fn($p) => ['id' => $p->id, 'code' => $p->code, 'label' => $p->label, 'selling_price' => (float) ($p->selling_price ?? 0)]),
            'units' => MethodsUnits::select('id', 'code', 'label')->orderBy('label')->get(),
            // Modes opératoires de soudage actifs ; vide = champ masqué dans la gamme
            'welding_procedures' => \App\Models\Welding\WeldingProcedure::active()->orderBy('code')->get()
                ->map(fn ($p) => ['id' => $p->id, 'reference' => $p->reference(), 'label' => $p->label]),
            'nomenclatures' => MethodsStandardNomenclature::withCount('tasks')->orderBy('id')->get()
                ->map(fn($n) => ['id' => $n->id, 'label' => $n->label, 'task_count' => $n->tasks_count]),
            'initial_status_id' => Status::orderBy('order')->value('id'),
        ]);
    }

    // -------------------------------------------------------------------------
    // POST — store task
    // -------------------------------------------------------------------------

    public function storeTaskJson(string $idType, string $idPage, string $idLine, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $this->abortUnlessCanEditContext($idType, $idLine);

        if ($idType !== 'nomenclature_lines_id') {
            $this->abortIfDocumentLocked($idType, $idPage);
        }

        $validated = $request->validate([
            'label'               => 'required|string|max:255',
            'ordre'               => 'required|numeric|gt:0',
            'methods_services_id' => 'required|exists:methods_services,id',
            'type'                => 'required|integer',
            'component_id'        => 'nullable|exists:products,id',
            // Composant ad hoc (sans article catalogue) : code externe conservé, utile
            // pour les imports et pour rattacher plus tard à un Product créé après coup.
            'component_code'      => 'nullable|string|max:50',
            'methods_tools_id'    => 'nullable|exists:methods_tools,id',
            'seting_time'         => 'nullable|numeric|min:0',
            'unit_time'           => 'nullable|numeric|min:0',
            'qty'                 => 'nullable|numeric|min:0',
            'planned_qty'         => 'nullable|numeric|min:0',
            'unit_cost'           => 'required|numeric|gt:0',
            'unit_price'          => 'required|numeric|gt:0',
            'methods_units_id'    => 'nullable|exists:methods_units,id',
            'start_date'          => 'nullable|date',
            'end_date'            => 'nullable|date|after_or_equal:start_date',
            // Soudage : absent de la requête = inchangé
            'welding_procedure_id' => 'sometimes|nullable|exists:welding_procedures,id',
        ]);

        if ($this->toolIsAlreadyBooked($validated['methods_tools_id'] ?? null, $validated['start_date'] ?? null, $validated['end_date'] ?? null)) {
            return response()->json(['errors' => ['methods_tools_id' => [__('general_content.tool_already_booked_trans_key')]]], 422);
        }

        $service = MethodsServices::find($validated['methods_services_id']);

        $taskData = array_merge($validated, [
            'code'      => $service?->code,
            'status_id' => Status::orderBy('order')->value('id'),
            'qty_init'  => $validated['qty'] ?? null,
            'origin'    => '0',
        ]);

        // Generic tasks have no parent (no FK). All other types attach via $idType => $idLine.
        if ($idType !== 'generic') {
            $taskData[$idType] = $idLine;
        }

        if ($idType === 'nomenclature_lines_id') {
            $taskData['methods_nomenclature_standard_id'] = $idLine;
            unset($taskData[$idType]);
            \App\Models\Methods\MethodsStandardTask::create($taskData);
            return response()->json(['message' => 'Task created'], 201);
        }

        $task = Task::create($taskData);

        $this->promoteOrderLineTaskStatus($idType, $idLine);

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $task->load(['service', 'component', 'MethodsTools', 'status']);

        return response()->json(['task' => $this->formatTask($task, $currency)], 201);
    }

    // -------------------------------------------------------------------------
    // PUT — update task
    // -------------------------------------------------------------------------

    public function updateTaskJson(string $idType, string $idPage, int $id, Request $request)
    {
        abort_unless(auth()->check(), 403);

        $task = Task::findOrFail($id);
        $this->abortUnlessCanEditTask($task);

        $validated = $request->validate([
            'label'               => 'required|string|max:255',
            'ordre'               => 'required|numeric|gt:0',
            'methods_services_id' => 'required|exists:methods_services,id',
            'type'                => 'required|integer',
            'component_id'        => 'nullable|exists:products,id',
            'component_code'      => 'nullable|string|max:50',
            'methods_tools_id'    => 'nullable|exists:methods_tools,id',
            'seting_time'         => 'nullable|numeric|min:0',
            'unit_time'           => 'nullable|numeric|min:0',
            'qty'                 => 'nullable|numeric|min:0',
            'planned_qty'         => 'nullable|numeric|min:0',
            'unit_cost'           => 'required|numeric|gt:0',
            'unit_price'          => 'required|numeric|gt:0',
            'methods_units_id'    => 'nullable|exists:methods_units,id',
            'start_date'          => 'nullable|date',
            'end_date'            => 'nullable|date|after_or_equal:start_date',
            // Soudage : absent de la requête = inchangé
            'welding_procedure_id' => 'sometimes|nullable|exists:welding_procedures,id',
        ]);

        if ($this->toolIsAlreadyBooked($validated['methods_tools_id'] ?? null, $validated['start_date'] ?? null, $validated['end_date'] ?? null, $id)) {
            return response()->json(['errors' => ['methods_tools_id' => [__('general_content.tool_already_booked_trans_key')]]], 422);
        }

        $service = MethodsServices::find($validated['methods_services_id']);

        $task->update(array_merge($validated, [
            'code'     => $service?->code,
            'qty_init' => $validated['qty'] ?? $task->qty_init,
        ]));

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $task->load(['service', 'component', 'MethodsTools', 'status']);

        return response()->json(['task' => $this->formatTask($task, $currency)]);
    }

    // -------------------------------------------------------------------------
    // DELETE — destroy task
    // -------------------------------------------------------------------------

    public function destroyTaskJson(string $idType, string $idPage, int $id)
    {
        abort_unless(auth()->check(), 403);

        $task = Task::findOrFail($id);
        $this->abortUnlessCanEditTask($task);
        $orderLineId = $task->order_lines_id;
        $task->delete();

        if ($orderLineId) {
            CheckOrderLineTaskStatus::syncOrderLine((int) $orderLineId);
        }

        return response()->json(['message' => 'Deleted']);
    }

    // -------------------------------------------------------------------------
    // POST — duplicate task
    // -------------------------------------------------------------------------

    public function duplicateTaskJson(string $idType, string $idPage, int $id)
    {
        abort_unless(auth()->check(), 403);

        $task = Task::findOrFail($id);
        $this->abortUnlessCanEditTask($task);

        // Copie et liens ensemble : pas de double à moitié lié si un lien échoue.
        $new = DB::transaction(function () use ($task) {
            $new  = $task->replicate();
            $new->ordre  = $task->ordre + 1;
            $new->label  = $task->label . ' #copy';
            $new->origin = '5';
            $new->save();

            // Le double démarre dans les mêmes conditions que l'original (le second
            // tour d'un lot partagé) : ses liens entrants saisis sont recopiés, pas
            // les sortants.
            foreach (TaskDependency::where('task_id', $task->id)->get() as $link) {
                TaskDependency::create([
                    'task_id'             => $new->id,
                    'predecessor_task_id' => $link->predecessor_task_id,
                    'type'                => $link->type,
                    'lag_value'           => $link->lag_value,
                    'lag_unit'            => $link->lag_unit,
                ]);
            }

            return $new;
        });

        if ($new->order_lines_id) {
            $this->promoteOrderLineTaskStatus('order_lines_id', (string) $new->order_lines_id);
        }

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $new->load(['service', 'component', 'MethodsTools', 'status']);

        return response()->json(['task' => $this->formatTask($new, $currency)], 201);
    }

    // -------------------------------------------------------------------------
    // PATCH — quantité traitée par une opération
    // -------------------------------------------------------------------------

    /**
     * Quantité de l'opération quand un lot est partagé entre deux machines ;
     * vide = quantité de la ligne. Aucun contrôle de la somme : c'est un choix
     * d'atelier. Temps, coût et prix de l'opération suivent (Task::operationQty()) ;
     * le coût unitaire saisi n'est pas recalculé ici.
     */
    public function updatePlannedQtyJson(string $idType, string $idPage, int $id, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $this->abortIfDocumentLocked($idType, $idPage);

        $validated = $request->validate([
            'planned_qty' => 'nullable|numeric|min:0',
        ]);

        $task = Task::findOrFail($id);
        $this->abortUnlessCanEditTask($task);

        if (! in_array((int) $task->type, [1, 7], true)) {
            return response()->json(['errors' => ['planned_qty' => [__('planning.dependency_not_schedulable')]]], 422);
        }

        $task->update(['planned_qty' => $validated['planned_qty'] ?? null]);

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $task->load(['service', 'component', 'MethodsTools', 'status']);

        return response()->json(['task' => $this->formatTask($task, $currency)]);
    }

    // -------------------------------------------------------------------------
    // GET / PUT — liens entre opérations (task_dependencies)
    // -------------------------------------------------------------------------

    /**
     * Liens entrants d'une opération et liens de toute sa gamme. Une opération
     * sans lien saisi suit la précédente (fin-début implicite).
     */
    public function dependenciesJson(string $idType, string $idPage, int $id)
    {
        abort_unless(auth()->check(), 403);

        $task = Task::findOrFail($id);

        return response()->json($this->formatDependencies($task, DependencyGraph::fromTasks($this->routingTasks($task))));
    }

    /**
     * Remplace l'ensemble des liens entrants d'une opération. Accepte une liste
     * `links` ou la notation courte `notation` (« 20FD;30DD+2h »), vide pour
     * revenir à l'enchaînement sur l'opération précédente.
     *
     * Refusé si : autre gamme, opération d'achat, décalage en pièces sur un
     * fin-début, doublon, ou boucle dans le graphe effectif (liens implicites
     * compris).
     */
    public function updateDependenciesJson(string $idType, string $idPage, int $id, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $this->abortIfDocumentLocked($idType, $idPage);

        $validated = $request->validate([
            'notation'                    => 'nullable|string|max:500',
            'links'                       => 'nullable|array',
            'links.*.predecessor_task_id' => 'required|integer',
            'links.*.type'                => ['required', Rule::enum(TaskDependencyType::class)],
            'links.*.lag_value'           => 'nullable|numeric|min:0',
            'links.*.lag_unit'            => ['nullable', Rule::enum(TaskDependencyLagUnit::class)],
        ]);

        $task    = Task::findOrFail($id);
        $this->abortUnlessCanEditTask($task);
        $routing = $this->routingTasks($task)->keyBy('id');

        try {
            $links = $request->has('notation')
                ? DependencyNotation::parse((string) ($validated['notation'] ?? ''), $this->taskIdByOrdre($routing))
                : array_map(fn (array $link) => [
                    'predecessor_task_id' => (int) $link['predecessor_task_id'],
                    'type'                => TaskDependencyType::from($link['type']),
                    'lag_value'           => (float) ($link['lag_value'] ?? 0),
                    'lag_unit'            => TaskDependencyLagUnit::from($link['lag_unit'] ?? TaskDependencyLagUnit::Hour->value),
                ], $validated['links'] ?? []);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['errors' => ['links' => [$e->getMessage()]]], 422);
        }

        $errors = $this->dependencyErrors($task, $links, $routing);
        if ($errors !== []) {
            return response()->json(['errors' => ['links' => $errors]], 422);
        }

        DB::transaction(function () use ($task, $links) {
            TaskDependency::where('task_id', $task->id)->delete();

            foreach ($links as $link) {
                TaskDependency::create(['task_id' => $task->id] + $link);
            }
        });

        return response()->json($this->formatDependencies($task, DependencyGraph::fromTasks($this->routingTasks($task))));
    }

    /**
     * Opérations planifiables (fabrication, sous-traitance) de la même gamme :
     * même porteur (ligne de devis, ligne de commande ou article) et même
     * sous-ensemble.
     */
    private function routingTasks(Task $task): EloquentCollection
    {
        $query = Task::with('predecessorLinks')
            ->whereIn('type', [1, 7])
            ->orderBy('ordre')
            ->orderBy('id');

        $carrier = collect(BillOfMaterialsCopier::KEYS)->first(fn (string $key) => ! empty($task->{$key}));

        if ($carrier === null && empty($task->sub_assembly_id)) {
            return $query->whereKey($task->id)->get();
        }

        if ($carrier !== null) {
            $query->where($carrier, $task->{$carrier});
        }

        return empty($task->sub_assembly_id)
            ? $query->whereNull('sub_assembly_id')->get()
            : $query->where('sub_assembly_id', $task->sub_assembly_id)->get();
    }

    /** Numéro d'opération → id ; à numéro égal, la première opération de la gamme. */
    private function taskIdByOrdre($routing): array
    {
        $map = [];
        foreach ($routing as $task) {
            $map[(string) $task->ordre] ??= (int) $task->id;
        }

        return $map;
    }

    /**
     * @param  array<int, array{predecessor_task_id: int, type: TaskDependencyType, lag_value: float, lag_unit: TaskDependencyLagUnit}>  $links
     * @return string[]
     */
    private function dependencyErrors(Task $task, array $links, $routing): array
    {
        if (! in_array((int) $task->type, [1, 7], true)) {
            return [__('planning.dependency_not_schedulable')];
        }

        $errors = [];
        $seen   = [];

        foreach ($links as $link) {
            $predecessorId = $link['predecessor_task_id'];

            if ($predecessorId === (int) $task->id) {
                $errors[] = __('planning.dependency_self');
                continue;
            }

            if (! $routing->has($predecessorId)) {
                $other = Task::find($predecessorId);
                $errors[] = $other && ! in_array((int) $other->type, [1, 7], true)
                    ? __('planning.dependency_not_schedulable')
                    : __('planning.dependency_other_routing', ['ordre' => $other->ordre ?? ('#' . $predecessorId)]);
                continue;
            }

            if ($link['lag_unit'] === TaskDependencyLagUnit::Piece && ! $link['type']->acceptsPieceLag()) {
                $errors[] = __('planning.dependency_piece_lag');
            }

            // Saisie en liste comme en notation : au-delà, la colonne refuse l'écriture.
            if ($link['lag_value'] > TaskDependency::MAX_LAG) {
                $errors[] = __('planning.dependency_lag_too_large', ['max' => TaskDependency::MAX_LAG]);
            }

            $key = $predecessorId . $link['type']->value;
            if (isset($seen[$key])) {
                $errors[] = __('planning.dependency_duplicate', ['link' => $routing[$predecessorId]->ordre . $link['type']->shortLabel()]);
            }
            $seen[$key] = true;
        }

        if ($errors !== []) {
            return $errors;
        }

        // Graphe effectif une fois les liens remplacés : une boucle peut passer
        // par un lien implicite (« 10 après 20 » quand 20 suit encore 10).
        $candidate = $routing->values()->map(function (Task $other) use ($task, $links) {
            if ((int) $other->id !== (int) $task->id) {
                return $other;
            }

            $copy = clone $other;
            $copy->setRelation('predecessorLinks', new EloquentCollection(array_map(
                fn (array $link) => new TaskDependency(['task_id' => $task->id] + $link),
                $links
            )));

            return $copy;
        });

        $graph = DependencyGraph::fromTasks($candidate);

        return $graph->hasCycle()
            ? [__('planning.dependency_cycle', ['cycle' => $graph->describeCycle()])]
            : [];
    }

    /**
     * Liens de chaque opération de la gamme, par id : implicite ou non, notation
     * saisie, texte affiché (« après 20 » ou la notation) et détail des liens.
     *
     * @return array<int, array{implicit: bool, notation: string, display: string, links: array}>
     */
    private function routingLinks(DependencyGraph $graph): array
    {
        $ordre = array_map(fn (Task $t) => $t->ordre, $graph->tasks());
        $out   = [];

        foreach ($graph->tasks() as $id => $t) {
            $incoming = $graph->incoming($id);
            $implicit = $incoming !== [] && $incoming[0]->implicit;
            $notation = $implicit ? '' : DependencyNotation::format($incoming, $ordre);

            $out[$id] = [
                'implicit' => $implicit,
                'notation' => $notation,
                'display'  => $implicit
                    ? __('planning.dependency_implicit', ['ordre' => $ordre[$incoming[0]->from] ?? ''])
                    : $notation,
                'links'    => array_map(fn (DependencyEdge $edge) => [
                    'predecessor_task_id' => $edge->from,
                    'predecessor_ordre'   => $ordre[$edge->from] ?? null,
                    'type'                => $edge->type->value,
                    'type_label'          => $edge->type->shortLabel(),
                    'lag_value'           => $edge->lagValue,
                    'lag_unit'            => $edge->lagUnit->value,
                    'implicit'            => $edge->implicit,
                ], $incoming),
            ];
        }

        return $out;
    }

    private function formatDependencies(Task $task, DependencyGraph $graph): array
    {
        $links = $this->routingLinks($graph);

        return [
            'task_id' => $task->id,
            'cycle'   => $graph->hasCycle() ? $graph->describeCycle() : null,
            'task'    => $links[$task->id] ?? ['implicit' => false, 'notation' => '', 'display' => '', 'links' => []],
            'routing' => array_values(array_map(fn (Task $t) => [
                'id'    => $t->id,
                'ordre' => $t->ordre,
                'label' => $t->label,
            ] + $links[$t->id], $graph->tasks())),
        ];
    }

    // -------------------------------------------------------------------------
    // POST — store sub-assembly
    // -------------------------------------------------------------------------

    public function storeSubAssemblyJson(string $idType, string $idPage, string $idLine, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $this->abortUnlessCanEditContext($idType, $idLine);
        $this->abortIfDocumentLocked($idType, $idPage);

        // Deux modes acceptés :
        //   - article catalogue : `child_id` renseigné (comportement historique) ;
        //   - ad hoc : `child_id` null, `label` obligatoire (import Radquote / Nest4Quote,
        //     saisie manuelle d'un sous-ensemble propre à la commande).
        $validated = $request->validate(array_merge([
            'ordre'         => 'required|numeric|gt:0',
            'child_id'      => 'nullable|exists:products,id',
            'code'          => 'nullable|string|max:50',
            'label'         => 'nullable|string|max:255|required_without:child_id',
            'ind'           => 'nullable|string|max:50',
            'equipment_tag' => 'nullable',
            'qty'           => 'required|numeric|min:0',
            'unit_cost'     => 'nullable|numeric|min:0',
            'unit_price'    => 'required|numeric|min:0',
            'origin'        => 'nullable|string|max:2',
        ], $this->subAssemblyDetailRules()));

        // Convention héritée : seule la racine porte la clé document, les enfants
        // ne portent que sub_assembly_id. array_merge([idType => idLine]) applique
        // naturellement les deux cas (quote_lines_id / order_lines_id / products_id
        // pour une racine, sub_assembly_id pour un enfant).
        $detailData = $validated['detail'] ?? null;
        unset($validated['detail']);
        $saData = $idType === 'generic' ? $validated : array_merge($validated, [$idType => $idLine]);
        $saData['origin'] = $saData['origin'] ?? '0';

        // Garde-fou profondeur : création sous un parent sous-ensemble.
        if ($idType === 'sub_assembly_id') {
            $parent = SubAssembly::findOrFail($idLine);
            if ($this->tree->depthOf($parent) + 1 > SubAssemblyTree::MAX_DEPTH) {
                return response()->json(['errors' => ['sub_assembly_id' => [
                    sprintf('Profondeur maximale atteinte (%d niveaux).', SubAssemblyTree::MAX_DEPTH),
                ]]], 422);
            }
        }

        $sa = SubAssembly::create($saData);
        $this->syncSubAssemblyDetail($sa, $detailData);
        $sa->load(['Child', 'Detail']);

        return response()->json(['sub_assembly' => $this->formatSubAssembly($sa)], 201);
    }

    // -------------------------------------------------------------------------
    // PUT — update sub-assembly
    // -------------------------------------------------------------------------

    public function updateSubAssemblyJson(string $idType, string $idPage, int $id, Request $request)
    {
        abort_unless(auth()->check(), 403);

        $sa = SubAssembly::findOrFail($id);
        $this->abortUnlessCanEditSubAssembly($sa);

        $validated = $request->validate(array_merge([
            'ordre'         => 'required|numeric|gt:0',
            'child_id'      => 'nullable|exists:products,id',
            'code'          => 'nullable|string|max:50',
            'label'         => 'nullable|string|max:255|required_without:child_id',
            'ind'           => 'nullable|string|max:50',
            'equipment_tag' => 'nullable',
            'qty'           => 'required|numeric|min:0',
            'unit_cost'     => 'nullable|numeric|min:0',
            'unit_price'    => 'required|numeric|min:0',
            // `origin` et le parent (sub_assembly_id / clé document) ne se changent pas
            // par cet endpoint : respecte l'invariant « origine figée », évite un
            // reparentage sauvage qui exigerait un contrôle anti-cycle.
        ], $this->subAssemblyDetailRules()));

        $detailData = $validated['detail'] ?? null;
        unset($validated['detail']);

        $sa->update($validated);
        $this->syncSubAssemblyDetail($sa, $detailData);
        $sa->load(['Child', 'Detail']);

        return response()->json(['sub_assembly' => $this->formatSubAssembly($sa)]);
    }

    // -------------------------------------------------------------------------
    // DELETE — destroy sub-assembly
    // -------------------------------------------------------------------------

    public function destroySubAssemblyJson(string $idType, string $idPage, int $id)
    {
        abort_unless(auth()->check(), 403);

        $sa = SubAssembly::findOrFail($id);
        $this->abortUnlessCanEditSubAssembly($sa);
        $sa->delete();

        return response()->json(['message' => 'Deleted']);
    }

    // -------------------------------------------------------------------------
    // POST — duplicate sub-assembly
    // -------------------------------------------------------------------------

    public function duplicateSubAssemblyJson(string $idType, string $idPage, int $id)
    {
        abort_unless(auth()->check(), 403);

        $sa  = SubAssembly::findOrFail($id);
        $this->abortUnlessCanEditSubAssembly($sa);

        // Phase 11 : duplication récursive. L'ancienne version ne faisait qu'un
        // replicate() de la ligne sub_assemblies, laissant la copie sans aucune
        // opération ni sous-sous-ensemble ni fiche technique — inutilisable sur
        // une nomenclature multi-niveau. On recrée tout l'arbre, on reporte le
        // Detail de chaque niveau, puis on recrée entre les copies les liens
        // TaskDependency dont les deux bouts ont été copiés (même règle que
        // BillOfMaterialsCopier et duplicateTaskJson).
        $new = DB::transaction(function () use ($sa) {
            $taskMap = [];
            $root = $this->duplicateSubAssemblyRecursive($sa, [
                'ordre' => $sa->ordre + 1,
            ], $taskMap);

            if (! empty($taskMap)) {
                $ids = array_keys($taskMap);
                TaskDependency::query()
                    ->whereIn('task_id', $ids)
                    ->whereIn('predecessor_task_id', $ids)
                    ->get()
                    ->each(fn (TaskDependency $link) => TaskDependency::create([
                        'task_id'             => $taskMap[$link->task_id],
                        'predecessor_task_id' => $taskMap[$link->predecessor_task_id],
                        'type'                => $link->type,
                        'lag_value'           => $link->lag_value,
                        'lag_unit'            => $link->lag_unit,
                    ]));
            }

            return $root;
        });

        $new->load('Child');

        return response()->json(['sub_assembly' => $this->formatSubAssembly($new)], 201);
    }

    /**
     * Copie récursive d'un sous-ensemble (et de tout ce qu'il contient) à la
     * même place dans la nomenclature (mêmes clés document / parent). Remplit
     * `$taskMap` au passage pour que l'appelant recrée les TaskDependency.
     *
     * @param array<string, mixed> $overrides   attributs forcés sur la copie racine
     * @param array<int, int>      $taskMap     id d'origine → id de la copie
     */
    private function duplicateSubAssemblyRecursive(SubAssembly $sa, array $overrides, array &$taskMap): SubAssembly
    {
        $new = $sa->replicate();
        foreach ($overrides as $k => $v) {
            $new->{$k} = $v;
        }
        $new->save();

        $detail = SubAssemblyDetail::where('sub_assemblies_id', $sa->id)->first();
        if ($detail !== null) {
            $newDetail = $detail->replicate();
            $newDetail->sub_assemblies_id = $new->id;
            $newDetail->save();
        }

        foreach (Task::where('sub_assembly_id', $sa->id)->get() as $task) {
            $newTask = $task->replicate();
            $newTask->sub_assembly_id = $new->id;
            // Une opération rangée sous un sous-ensemble ne porte PAS la clé du
            // document (convention héritée) : rien à réécrire côté quote / order / product.
            $newTask->save();
            $taskMap[$task->id] = $newTask->id;

            $resources = $task->resources->mapWithKeys(fn ($resource) => [
                $resource->id => [
                    'role'        => $resource->pivot->role,
                    'source'      => $resource->pivot->source,
                    'load_factor' => $resource->pivot->load_factor,
                ],
            ])->all();
            if (! empty($resources)) {
                $newTask->resources()->attach($resources);
            }
        }

        foreach (SubAssembly::where('sub_assembly_id', $sa->id)->orderBy('ordre')->get() as $child) {
            $this->duplicateSubAssemblyRecursive($child, [
                'sub_assembly_id' => $new->id,
            ], $taskMap);
        }

        return $new;
    }

    // -------------------------------------------------------------------------
    // POST — import BOM CSV
    // -------------------------------------------------------------------------

    public function importCsvJson(string $idType, string $idPage, string $idLine, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $this->abortUnlessCanEditContext($idType, $idLine);

        $request->validate(['csv_file' => 'required|file|mimes:csv,txt,xlsx,xls']);

        $file = $request->file('csv_file');
        try {
            $rows = app(SpreadsheetReader::class)->read($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => __('imports.unreadable', ['message' => $e->getMessage()])], 422);
        }

        // En-tête : première ligne non vide, noms de colonne sans casse ni espaces.
        $headerIndex = null;
        foreach ($rows as $i => $candidate) {
            if ($candidate !== []) {
                $headerIndex = $i;
                break;
            }
        }
        $header = $headerIndex === null ? [] : array_map(fn ($name) => strtolower(trim((string) $name)), $rows[$headerIndex]);

        $successCount  = 0;
        $errorMessages = [];
        $statusId      = Status::orderBy('order')->value('id');
        // Colonnes du fichier reprises telles quelles sur la tâche (les codes sont résolus à part).
        $taskColumns   = array_flip(array_diff((new Task())->getFillable(), [
            'quote_lines_id', 'order_lines_id', 'products_id', 'sub_assembly_id', 'methods_nomenclature_standard_id',
        ]));

        foreach ($rows as $index => $row) {
            if ($headerIndex === null || $index <= $headerIndex || $row === []) {
                continue;
            }
            $lineNumber = $index + 1;
            // Cellules vides au-delà de l'en-tête (Excel) : sans effet sur le nombre de colonnes.
            while (count($row) > count($header) && trim((string) end($row)) === '') {
                array_pop($row);
            }
            if (count($row) !== count($header)) {
                $errorMessages[] = __('imports.reject.line', ['line' => $lineNumber, 'reason' => __('imports.reject.columns', ['found' => count($row), 'expected' => count($header)])]);
                continue;
            }
            $cells   = array_map(fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v), array_combine($header, $row));
            $rowData = array_intersect_key($cells, $taskColumns);

            $reason = null;
            $service = MethodsServices::where('code', $cells['service_code'] ?? '')->first();
            $product = null;
            $unit    = null;
            if (!$service) {
                $reason = __('imports.reject.service_unknown', ['code' => $cells['service_code'] ?? '']);
            } elseif (($cells['component_code'] ?? null) !== null && !($product = Products::where('code', $cells['component_code'])->first())) {
                $reason = __('imports.reject.product_unknown', ['code' => $cells['component_code']]);
            } elseif (($cells['unit_code'] ?? null) !== null && !($unit = MethodsUnits::where('code', $cells['unit_code'])->first())) {
                $reason = __('imports.reject.unit_unknown', ['code' => $cells['unit_code']]);
            }
            if ($reason !== null) {
                $errorMessages[] = __('imports.reject.line', ['line' => $lineNumber, 'reason' => $reason]);
                continue;
            }

            foreach (['qty', 'unit_cost', 'unit_price', 'seting_time', 'unit_time'] as $numeric) {
                if (isset($rowData[$numeric])) {
                    $rowData[$numeric] = str_replace(',', '.', $rowData[$numeric]);
                }
            }

            $rowData['methods_services_id'] = $service->id;
            $rowData['type']                = $service->type;
            $rowData['code']                = $service->code;
            $rowData['component_id']        = $product?->id;
            $rowData['methods_units_id']    = $unit?->id;
            $rowData['qty']                 = $rowData['qty'] ?? 1;
            $rowData['unit_cost']           = $rowData['unit_cost'] ?? 0;
            $rowData['unit_price']          = $rowData['unit_price'] ?? 0;
            $rowData['status_id']           = $rowData['status_id'] ?? $statusId;
            $rowData[$idType]               = $idLine;

            $v = Validator::make($rowData, [
                'ordre'               => 'required|integer',
                'methods_services_id' => 'required|exists:methods_services,id',
                'label'               => 'required|string|max:255',
                'component_id'        => 'nullable|exists:products,id',
                'methods_units_id'    => 'nullable|exists:methods_units,id',
                'qty'                 => 'required|numeric|min:1',
                'unit_cost'           => 'required|numeric',
                'unit_price'          => 'required|numeric',
                'seting_time'         => 'nullable|numeric|min:0',
                'unit_time'           => 'nullable|numeric|min:0',
            ]);

            if ($v->fails()) {
                $errorMessages[] = __('imports.reject.line', ['line' => $lineNumber, 'reason' => $v->errors()->first()]);
                continue;
            }

            Task::create($rowData);
            $successCount++;
        }

        if ($successCount > 0) {
            $this->promoteOrderLineTaskStatus($idType, $idLine);
        }

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $fk       = $idType;
        $bomTasks = Task::with(['service', 'Component', 'MethodsTools', 'status'])
            ->where($fk, $idLine)
            ->whereIn('type', [2, 3, 4, 5, 6, 8])
            ->orderBy('ordre')
            ->get()
            ->tap(fn ($tasks) => Task::preloadLineQuantities($tasks))
            ->map(fn($t) => $this->formatTask($t, $currency))
            ->values();

        $techCut = Task::with(['service', 'Component', 'MethodsTools', 'status'])
            ->where($fk, $idLine)
            ->whereIn('type', [1, 7])
            ->orderBy('ordre')
            ->get()
            ->tap(fn ($tasks) => Task::preloadLineQuantities($tasks))
            ->map(fn($t) => $this->formatTask($t, $currency))
            ->values();

        return response()->json([
            'success_count' => $successCount,
            'errors'        => $errorMessages,
            'bom'           => $bomTasks,
            'technical_cut' => $techCut,
        ]);
    }

    // -------------------------------------------------------------------------
    // POST — apply standard nomenclature template
    // -------------------------------------------------------------------------

    public function applyNomenclatureJson(string $idType, string $idPage, string $idLine, int $nomenclatureId)
    {
        abort_unless(auth()->check(), 403);
        $this->abortUnlessCanEditContext($idType, $idLine);

        $standardTasks = MethodsStandardTask::with('service:id,code')
            ->where('methods_nomenclature_standard_id', $nomenclatureId)
            ->get();

        foreach ($standardTasks as $std) {
            $taskData = $std->only([
                'label', 'ordre', 'methods_services_id', 'component_id',
                'seting_time', 'unit_time', 'remaining_time',
                'type', 'qty', 'qty_init', 'unit_cost', 'unit_price',
                'methods_units_id', 'x_size', 'y_size', 'z_size',
                'x_oversize', 'y_oversize', 'z_oversize',
                'diameter', 'diameter_oversize', 'to_schedule',
                'material', 'thickness', 'weight', 'methods_tools_id',
            ]);
            $taskData['code']      = $std->service?->code;
            $taskData['status_id'] = Status::orderBy('order')->value('id');
            $taskData['origin']    = '1';
            $taskData[$idType]     = $idLine;
            Task::create($taskData);
        }

        if ($standardTasks->isNotEmpty()) {
            $this->promoteOrderLineTaskStatus($idType, $idLine);
        }

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $fk       = $idType;

        $techCut = Task::with(['service', 'Component', 'MethodsTools', 'status'])
            ->where($fk, $idLine)->whereIn('type', [1, 7])->orderBy('ordre')->get()
            ->tap(fn ($tasks) => Task::preloadLineQuantities($tasks))
            ->map(fn($t) => $this->formatTask($t, $currency))->values();
        $bom = Task::with(['service', 'Component', 'MethodsTools', 'status'])
            ->where($fk, $idLine)->whereIn('type', [2, 3, 4, 5, 6, 8])->orderBy('ordre')->get()
            ->tap(fn ($tasks) => Task::preloadLineQuantities($tasks))
            ->map(fn($t) => $this->formatTask($t, $currency))->values();

        return response()->json([
            'technical_cut' => $techCut,
            'bom'           => $bom,
        ]);
    }

    // -------------------------------------------------------------------------
    // Private: abort if parent document is not open (statu != 1)
    // -------------------------------------------------------------------------

    private function promoteOrderLineTaskStatus(string $idType, string $idLine): void
    {
        if ($idType !== 'order_lines_id') {
            return;
        }

        CheckOrderLineTaskStatus::syncOrderLine((int) $idLine);
    }

    /**
     * Gamme et nomenclature d'un article : écriture réservée à products-edit.
     * Les lignes de devis / commande ne sont pas concernées (ProductCatalogAccess).
     */
    private function abortUnlessCanEditContext(string $idType, string $idLine): void
    {
        abort_if(ProductCatalogAccess::contextIsProduct($idType, $idLine)
            && ! ProductCatalogAccess::canEdit(auth()->user()), 403);
    }

    private function abortUnlessCanEditTask(Task $task): void
    {
        abort_if(ProductCatalogAccess::taskIsProduct($task)
            && ! ProductCatalogAccess::canEdit(auth()->user()), 403);
    }

    private function abortUnlessCanEditSubAssembly(SubAssembly $subAssembly): void
    {
        abort_if(ProductCatalogAccess::subAssemblyIsProduct($subAssembly)
            && ! ProductCatalogAccess::canEdit(auth()->user()), 403);
    }

    private function abortIfDocumentLocked(string $idType, string $idPage): void
    {
        $statu = match ($idType) {
            'quote_lines_id'  => \App\Models\Workflow\Quotes::whereKey($idPage)->value('statu'),
            'order_lines_id'  => \App\Models\Workflow\Orders::whereKey($idPage)->value('statu'),
            'products_id', 'sub_assembly_id' => 1, // products are always editable
            default           => 1,
        };

        abort_if($statu != 1, 403, 'Document is locked.');
    }

    /**
     * Fil d'ariane pour le drill-down multi-niveau.
     *
     * Vide pour les contextes où un fil d'ariane n'a pas de sens (nomenclature
     * standard, generic). Sinon : liste ordonnée document racine → ligne →
     * ancêtres → courant. Depuis une racine (quote_lines_id / order_lines_id /
     * products_id), on renvoie au moins une entrée : le lien vers le document
     * parent (devis / commande / article), que l'écran ne proposait nulle
     * part ailleurs.
     *
     * `page_id` est omis sur les entrées `sub_assembly_id` : constant pour
     * toute la page, remplacé côté React par `context.idPage` via le template
     * d'URL. Les entrées documentaires (type racine) portent leur URL en dur.
     */
    private function buildBreadcrumb(string $idType, string|int $idPage, string|int $idLine): array
    {
        if (!in_array($idType, ['quote_lines_id', 'order_lines_id', 'products_id', 'sub_assembly_id'], true)) {
            return [];
        }

        // Type réel du document racine : pour une ligne directe c'est $idType ;
        // pour un sous-ensemble c'est la clé portée par la racine du SA (devis,
        // commande ou article). Sans ça, le breadcrumb d'un SA renvoyait vers
        // `quotes.show($idPage)` quelle que soit la réalité : une commande
        // convertie depuis un devis affichait donc « Retour au devis » alors
        // que les tâches ont bien été rebranchées sur la commande.
        $rootDocType = $idType;
        $rootDocId   = (int) $idPage;

        // 1. Remontée de la chaîne sub_assembly_id → ancêtres sous-ensembles, puis racine documentaire.
        $chain = [];
        if ($idType === 'sub_assembly_id') {
            $current = SubAssembly::find($idLine);
            $depth = 0;
            while ($current !== null && $depth++ < SubAssemblyTree::MAX_DEPTH + 1) {
                $chain[] = [
                    'type'       => 'sub_assembly_id',
                    'line_id'    => (int) $current->id,
                    'label'      => $current->label ?? $current->Child?->label ?? ('#' . $current->id),
                    'code'       => $current->code ?? $current->Child?->code,
                    'is_current' => (int) $current->id === (int) $idLine,
                ];
                if ($current->quote_lines_id || $current->order_lines_id || $current->products_id) {
                    $rootType = $current->quote_lines_id !== null ? 'quote_lines_id'
                        : ($current->order_lines_id !== null ? 'order_lines_id' : 'products_id');
                    $rootLineId = (int) ($current->quote_lines_id ?? $current->order_lines_id ?? $current->products_id);
                    $chain[] = $this->rootLineBreadcrumbStep($rootType, $rootLineId, false);
                    // Remplace l'id de document implicite par celui déduit de la racine.
                    $rootDocType = $rootType;
                    $rootDocId   = match ($rootType) {
                        'quote_lines_id' => (int) (QuoteLines::find($rootLineId)?->quotes_id ?? $idPage),
                        'order_lines_id' => (int) (OrderLines::find($rootLineId)?->orders_id ?? $idPage),
                        'products_id'    => $rootLineId,
                        default          => (int) $idPage,
                    };
                    break;
                }
                $current = $current->sub_assembly_id ? SubAssembly::find($current->sub_assembly_id) : null;
            }
        } else {
            // Contexte racine direct : la ligne elle-même est l'étape courante.
            $chain[] = $this->rootLineBreadcrumbStep($idType, (int) $idLine, true);
        }

        // 2. Ajouter en tête l'entrée du document parent (devis / commande / article) :
        //    sans elle, aucun lien de retour dans le breadcrumb.
        $chain[] = $this->documentRootBreadcrumbStep($rootDocType, $rootDocId);

        return array_reverse(array_filter($chain));
    }

    /** Entrée breadcrumb pour une ligne (QuoteLines / OrderLines / Products). */
    private function rootLineBreadcrumbStep(string $rootType, int $rootLineId, bool $isCurrent): ?array
    {
        $model = match ($rootType) {
            'quote_lines_id' => QuoteLines::find($rootLineId),
            'order_lines_id' => OrderLines::find($rootLineId),
            'products_id'    => Products::find($rootLineId),
            default          => null,
        };
        if ($model === null) {
            return null;
        }
        return [
            'type'       => $rootType,
            'line_id'    => $rootLineId,
            'label'      => $model->label ?? $model->code ?? ('#' . $rootLineId),
            'code'       => $model->code ?? null,
            'is_current' => $isCurrent,
        ];
    }

    /**
     * Entrée breadcrumb pour le document parent (devis / commande / article) :
     * porte son URL finale en dur, le front n'a rien à substituer puisque ce
     * n'est pas un écran task.manage.
     */
    private function documentRootBreadcrumbStep(string $idType, string|int $idPage): ?array
    {
        // Appelé avec le rootType résolu depuis la chaîne SA par buildBreadcrumb :
        // ne doit plus voir `sub_assembly_id` (voir rootDocType dans la méthode
        // amont). Si ça arrive quand même, on ne tente plus de deviner avec
        // $idPage : c'est toujours ambigu et ça renvoyait l'utilisateur sur le
        // mauvais document (symptôme : « retour au devis » après conversion).
        [$routeName, $model] = match ($idType) {
            'quote_lines_id' => ['quotes.show', \App\Models\Workflow\Quotes::find($idPage)],
            'order_lines_id' => ['orders.show', \App\Models\Workflow\Orders::find($idPage)],
            'products_id'    => ['products.show', Products::find($idPage)],
            default          => [null, null],
        };
        if ($routeName === null || $model === null) {
            return null;
        }
        return [
            'type'       => 'document',
            'url'        => route($routeName, ['id' => $model->id]) . ($routeName === 'products.show' ? '' : '#Lines'),
            'label'      => $model->code ?? ('#' . $model->id),
            'code'       => null,
            'is_current' => false,
        ];
    }
}

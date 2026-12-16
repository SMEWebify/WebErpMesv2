<?php

namespace App\Http\Controllers\Planning;

use App\Enums\EquipmentKind;
use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\SubAssemblyDetail;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Services\Files\FileKindResolver;
use App\Services\Integrations\NestEngine\NestEngineClient;
use App\Services\Planning\SubAssemblyTree;
use App\Services\Products\MaterialKey;
use App\Services\Stock\NestingRemnantStock;
use App\Services\Stock\SheetRemnants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NestingController extends Controller
{
    /** Stock move types counted as entries / exits (cf. StockReservationService). */
    private const STOCK_ENTRY_TYPES   = [1, 3, 5, 12, 14];
    private const STOCK_SORTING_TYPES = [2, 4, 6, 9, 15];

    /** Stock id of the full sheet in a v2 job; remnants are R1, R2… (NestingRemnantStock). */
    public const FULL_SHEET_STOCK_ID = 'sheet';

    /** « Chutes d'abord » : pièces de la 1re passe gardées pour lancer le reliquat sur tôle standard. */
    private const FOLLOW_UP_TTL_HOURS = 24;

    private static function followUpKey(string $jobId): string
    {
        return 'nesting:follow-up:'.$jobId;
    }

    /** Postes de débit qui coupent des barres / tubes à longueur (methods_services.equipment_kind). */
    private const BAR_EQUIPMENT_KINDS = [EquipmentKind::LaserTube->value, EquipmentKind::Saw->value];

    /** One colour per order on the NestEngine previews (same palette as NestingPage.jsx). */
    private const ORDER_COLORS = [
        '#4e79a7', '#f28e2b', '#e15759', '#76b7b2', '#59a14f',
        '#edc948', '#b07aa1', '#ff9da7', '#9c755f', '#bab0ac',
    ];

    public function index()
    {
        return view('planning.nesting-index');
    }

    /**
     * Compute the material requirement from a fleet of open/launched orders.
     *
     * POST /nesting/compute
     * Body: { include_open: bool, service_ids: int[], delivery_from?: date, delivery_to?: date }
     *
     * Returns lines grouped by nesting service > (material, thickness), plus
     * two anomaly buckets (missing geometry / missing material-thickness).
     */
    /**
     * List of cutting services (methods_services.is_nesting = true) available
     * for filtering on the front-end.
     *
     * GET /nesting/services
     */
    public function services()
    {
        return response()->json(
            MethodsServices::where('is_nesting', true)
                ->orderBy('label')
                ->get(['id', 'label', 'color'])
        );
    }

    /**
     * Purchasable sheet-metal raw material products (family bound to a service
     * of type 3 = "Raw material (Sheet)") with their current on-hand stock.
     *
     * Used by the nesting page to reconcile the computed requirement against
     * what is already in stock.
     *
     * GET /nesting/sheet-stock
     */
    public function sheetStock()
    {
        $products = Products::query()
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->join('methods_services', 'methods_services.id', '=', 'methods_families.methods_services_id')
            ->where('methods_services.type', 3)
            ->where('methods_families.nest_type', 'sheet')
            ->where('products.x_size', '>', 0)
            ->where('products.y_size', '>', 0)
            ->select(
                'products.id',
                'products.code',
                'products.label',
                'products.material',
                'products.thickness',
                'products.x_size',
                'products.y_size',
            )
            ->orderBy('products.material')
            ->orderBy('products.thickness')
            ->get();

        // Les chutes en stock ne sont pas des tôles entières : comptées à part.
        $remnants = app(SheetRemnants::class)->remnantQtyByProduct($products->pluck('id')->all());

        return response()->json(collect($this->augmentWithStock($products, fn ($p) => [
            'id'        => $p->id,
            'code'      => $p->code,
            'label'     => $p->label,
            'material'  => trim((string) $p->material),
            'material_key' => MaterialKey::of($p->material),
            'thickness' => (float) $p->thickness,
            'x_size'    => (float) $p->x_size,
            'y_size'    => (float) $p->y_size,
        ]))->map(fn ($row) => array_merge($row, [
            'stock_qty'   => max(0, $row['stock_qty'] - ($remnants[$row['id']] ?? 0)),
            'remnant_qty' => (float) ($remnants[$row['id']] ?? 0),
        ]))->values());
    }

    /**
     * Purchasable bar / tube raw material products (methods_families.nest_type = 'bar').
     * Returns each stock item with its profile (y_size × z_size), standard length
     * (x_size), and on-hand + incoming quantities.
     *
     * GET /nesting/bar-stock
     */
    public function barStock()
    {
        $products = Products::query()
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->where('methods_families.nest_type', 'bar')
            ->where('products.x_size', '>', 0)
            ->select(
                'products.id',
                'products.code',
                'products.label',
                'products.material',
                'products.thickness',
                'products.x_size',
                'products.y_size',
                'products.z_size',
                'products.diameter',
            )
            ->orderBy('products.material')
            ->orderBy('products.y_size')
            ->orderBy('products.z_size')
            ->get();

        return response()->json($this->augmentWithStock($products, function ($p) {
            [$y, $z] = self::barProfile($p->diameter, $p->y_size, $p->z_size);

            return [
                'id'        => $p->id,
                'code'      => $p->code,
                'label'     => $p->label,
                'material'  => trim((string) $p->material),
                'material_key' => MaterialKey::of($p->material),
                'thickness' => (float) $p->thickness,
                'x_size'    => (float) $p->x_size,   // bar standard length
                'y_size'    => $y,                   // profile width / diameter
                'z_size'    => $z,                   // profile height (0 for round)
            ];
        }));
    }

    /**
     * Profil d'une barre / d'un tube : [y, z]. Une pièce ronde (« Spécifications
     * circulaires » renseignées) a pour profil son diamètre, sans z (Ø à l'écran).
     * Détail de ligne d'abord, puis composant matière ; sans diamètre, lecture d'avant.
     *
     * @return array{0: float, 1: float}
     */
    private static function barProfile($diameter, $y, $z, $fallbackDiameter = null, $fallbackY = null, $fallbackZ = null): array
    {
        if ((float) $diameter > 0) {
            return [(float) $diameter, 0.0];
        }
        if ((float) $y <= 0 && (float) $fallbackDiameter > 0) {
            return [(float) $fallbackDiameter, 0.0];
        }

        return [(float) ($y ?? $fallbackY ?? 0), (float) ($z ?? $fallbackZ ?? 0)];
    }

    /**
     * Phase 13 : indexe les SAs chargés pour l'estimation du besoin matière.
     * Pour chaque id de SA, remonte la chaîne pour obtenir :
     *   - l'id de la ligne de commande racine ;
     *   - le produit des `qty` traversées entre le SA et la ligne (facteur
     *     multiplicatif à appliquer à la quantité de la ligne).
     * Renvoie aussi une map ligne → ids des SAs qui y descendent (tous niveaux).
     *
     * Tout en PHP sur les SAs déjà chargés : aucun accès base.
     *
     * @param  \Illuminate\Support\Collection<int, SubAssembly>  $saById
     * @return array{0: array<int,int>, 1: array<int,float>, 2: array<int, array<int>>}
     */
    private function buildSubAssemblyIndex($saById, string $rootKey = 'order_lines_id'): array
    {
        $rootLine = [];
        $cumQty   = [];
        foreach ($saById as $sa) {
            $current = $sa;
            $q = 1.0;
            $depth = 0;
            while ($current !== null && $depth++ < 50) {
                $q *= (float) ($current->qty ?? 1);
                if ($current->{$rootKey}) {
                    $rootLine[(int) $sa->id] = (int) $current->{$rootKey};
                    break;
                }
                $current = $saById->get((int) $current->sub_assembly_id);
            }
            $cumQty[(int) $sa->id] = $q;
        }

        $parentByLine = [];
        foreach ($rootLine as $saId => $lineId) {
            $parentByLine[$lineId][] = $saId;
        }

        return [$rootLine, $cumQty, $parentByLine];
    }

    /**
     * Attach stock_qty + incoming_qty to a Products collection using a single
     * aggregate query on stock_moves / purchase_lines. Shared by sheetStock()
     * and barStock() — both need the same "on-hand + pending PO" reconciliation.
     */
    private function augmentWithStock($products, callable $mapper)
    {
        $productIds = $products->pluck('id');
        if ($productIds->isEmpty()) return [];

        $incoming = \DB::table('purchase_lines')
            ->whereIn('product_id', $productIds->map(fn ($id) => (string) $id))
            ->whereColumn('receipt_qty', '<', 'qty')
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(qty - receipt_qty) as pending_qty')
            ->pluck('pending_qty', 'product_id');

        $entryList   = implode(',', self::STOCK_ENTRY_TYPES);
        $sortingList = implode(',', self::STOCK_SORTING_TYPES);

        $onHand = \DB::table('stock_moves')
            ->join('stock_location_products', 'stock_moves.stock_location_products_id', '=', 'stock_location_products.id')
            ->whereIn('stock_location_products.products_id', $productIds)
            ->groupBy('stock_location_products.products_id')
            ->selectRaw("
                stock_location_products.products_id,
                COALESCE(SUM(CASE
                    WHEN stock_moves.typ_move IN ($entryList)   THEN stock_moves.qty
                    WHEN stock_moves.typ_move IN ($sortingList) THEN -stock_moves.qty
                    ELSE 0
                END), 0) AS stock_qty
            ")
            ->pluck('stock_qty', 'products_id');

        return $products->map(fn ($p) => $mapper($p) + [
            'stock_qty'    => (float) ($onHand[$p->id] ?? 0),
            'incoming_qty' => (float) ($incoming[$p->id] ?? 0),
        ]);
    }

    public function compute(Request $request)
    {
        $request->validate([
            'include_open' => 'sometimes|boolean',
            'service_ids'  => 'sometimes|array',
            'service_ids.*' => 'integer',
            'delivery_from' => 'nullable|date',
            'delivery_to'   => 'nullable|date|after_or_equal:delivery_from',
            'remnants_first' => 'sometimes|boolean',
            // Écart entre pièces, aussi marge au bord de la tôle pour NestEngine.
            'spacing'        => 'nullable|numeric|min:0|max:50',
        ]);

        // L'imbrication repose entièrement sur NestEngine : sans lui (version
        // open source) il n'y a pas de calcul, l'écran présente l'offre commerciale.
        if (!config('services.nestengine.enabled')) {
            return response()->json(['message' => __('commercial.nesting.lead')], 403);
        }

        try {
            $client = NestEngineClient::fromConfig();
            $reachable = $client->isReachable();
        } catch (\Throwable $e) {
            Log::warning('NestEngine — configuration invalide', ['error' => $e->getMessage()]);
            $reachable = false;
        }
        if (!$reachable) {
            Log::warning('NestEngine injoignable', ['url' => config('services.nestengine.url')]);
            return response()->json([
                'message' => 'Le moteur d\'imbrication est injoignable. Réessayez dans un instant ou prévenez votre administrateur.',
            ], 503);
        }

        $includeOpen   = filter_var($request->input('include_open', false), FILTER_VALIDATE_BOOL);
        $allowedStatus = $includeOpen ? [1, 2] : [2];
        $serviceIds    = collect($request->input('service_ids', []))->map(fn ($v) => (int) $v)->filter()->values();

        // Plage facultative sur la date de livraison de la ligne (dernière date
        // saisie) : écarte les commandes de marché ou à produire dans des mois.
        // Dès qu'une borne est posée, une ligne sans date est écartée et comptée.
        $deliveryFrom = $request->filled('delivery_from') ? $request->date('delivery_from')->toDateString() : null;
        $deliveryTo   = $request->filled('delivery_to') ? $request->date('delivery_to')->toDateString() : null;
        $dateFiltered = $deliveryFrom !== null || $deliveryTo !== null;

        $scope = OrderLines::query()
            ->articles()
            ->whereHas('order', fn ($q) => $q->whereIn('statu', $allowedStatus));

        $linesWithoutDate = $dateFiltered ? (clone $scope)->whereNull('delivery_date')->count() : 0;

        $lines = $scope
            ->when($deliveryFrom, fn ($q) => $q->whereDate('delivery_date', '>=', $deliveryFrom))
            ->when($deliveryTo, fn ($q) => $q->whereDate('delivery_date', '<=', $deliveryTo))
            ->with([
                'Product:id,code,label,material,thickness',
                'order:id,code,statu',
                'OrderLineDetails',
            ])
            ->get(['id', 'orders_id', 'product_id', 'label', 'qty']);

        $lineIds    = $lines->pluck('id');
        $productIds = $lines->pluck('product_id')->filter()->unique()->values();

        // First is_nesting service task still to do on each line. A line whose
        // cutting tasks are all finished is already cut: it leaves the
        // requirement instead of being reported as missing a service.
        $finishedStatusId = Status::where('title', 'Finished')->value('id');
        $allNestingTasks = Task::query()
            ->whereIn('tasks.order_lines_id', $lineIds)
            ->join('methods_services', 'tasks.methods_services_id', '=', 'methods_services.id')
            ->where('methods_services.is_nesting', true)
            ->when($serviceIds->isNotEmpty(), fn ($q) => $q->whereIn('methods_services.id', $serviceIds))
            ->select(
                'tasks.order_lines_id',
                'tasks.methods_services_id',
                'tasks.status_id',
                'methods_services.label as service_label',
                'methods_services.color as service_color',
                'methods_services.equipment_kind as service_equipment_kind',
            )
            ->orderBy('tasks.ordre')
            ->get();
        $linesWithNestingTask = $allNestingTasks->pluck('order_lines_id')->flip();
        $nestingTasks = $allNestingTasks
            ->reject(fn ($t) => $finishedStatusId && (int) $t->status_id === (int) $finishedStatusId)
            ->groupBy('order_lines_id')
            ->map->first();

        // Material component task (nest_type = sheet or bar) — carries material,
        // thickness, and the profile section (y/z) for bars.
        $materialTasks = Task::query()
            ->whereIn('tasks.order_lines_id', $lineIds)
            ->where('tasks.component_id', '>', 0)
            ->join('products', 'products.id', '=', 'tasks.component_id')
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->whereIn('methods_families.nest_type', ['sheet', 'bar'])
            ->select(
                'tasks.order_lines_id',
                'methods_families.nest_type as nest_type',
                'products.material as mat_material',
                'products.thickness as mat_thickness',
                'products.y_size as mat_y_size',
                'products.z_size as mat_z_size',
                'products.diameter as mat_diameter',
            )
            ->get()
            ->groupBy('order_lines_id')
            ->map->first();

        // Phase 13 : pièces des sous-ensembles. Pour chaque ligne, un SA
        // descendant peut porter sa propre tâche « nesting » + tâche matière :
        // on les charge en 3 requêtes constantes (CTE descendants + nesting
        // tasks + material tasks + details SA), puis on les émet comme des
        // pièces supplémentaires dans la boucle principale.
        $saDescendantIds = $lineIds->isEmpty()
            ? []
            : app(SubAssemblyTree::class)->descendantIds('order_lines_id', $lineIds->all());

        $saNestingTasks = empty($saDescendantIds) ? collect() : Task::query()
            ->whereIn('tasks.sub_assembly_id', $saDescendantIds)
            ->join('methods_services', 'tasks.methods_services_id', '=', 'methods_services.id')
            ->where('methods_services.is_nesting', true)
            ->when($serviceIds->isNotEmpty(), fn ($q) => $q->whereIn('methods_services.id', $serviceIds))
            ->select(
                'tasks.sub_assembly_id',
                'tasks.methods_services_id',
                'tasks.status_id',
                'methods_services.label as service_label',
                'methods_services.color as service_color',
                'methods_services.equipment_kind as service_equipment_kind',
            )
            ->orderBy('tasks.ordre')
            ->get()
            ->reject(fn ($t) => $finishedStatusId && (int) $t->status_id === (int) $finishedStatusId)
            ->groupBy('sub_assembly_id')
            ->map->first();

        $saMaterialTasks = empty($saDescendantIds) ? collect() : Task::query()
            ->whereIn('tasks.sub_assembly_id', $saDescendantIds)
            ->where('tasks.component_id', '>', 0)
            ->join('products', 'products.id', '=', 'tasks.component_id')
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->whereIn('methods_families.nest_type', ['sheet', 'bar'])
            ->select(
                'tasks.sub_assembly_id',
                'methods_families.nest_type as nest_type',
                'products.material as mat_material',
                'products.thickness as mat_thickness',
                'products.y_size as mat_y_size',
                'products.z_size as mat_z_size',
                'products.diameter as mat_diameter',
            )
            ->get()
            ->groupBy('sub_assembly_id')
            ->map->first();

        $saById = empty($saDescendantIds) ? collect() : SubAssembly::whereIn('id', $saDescendantIds)
            ->get(['id', 'sub_assembly_id', 'order_lines_id', 'ordre', 'code', 'label', 'qty'])
            ->keyBy('id');
        $saDetails = empty($saDescendantIds) ? collect() : SubAssemblyDetail::whereIn('sub_assemblies_id', $saDescendantIds)
            ->get()
            ->keyBy('sub_assemblies_id');

        // Fichiers CAO attachés aux sous-ensembles (alias « sub-assembly »).
        $saFiles = empty($saDescendantIds) ? collect() : File::query()
            ->join('fileables', 'fileables.file_id', '=', 'files.id')
            ->whereIn('fileables.fileable_id', $saDescendantIds)
            ->where('fileables.fileable_type', SubAssembly::class)
            ->whereIn('files.kind', [FileKindResolver::KIND_CAD2D, FileKindResolver::KIND_VECTOR])
            ->orderByRaw("CASE WHEN files.kind = '" . FileKindResolver::KIND_VECTOR . "' THEN 1 ELSE 2 END")
            ->orderBy('files.id')
            ->select('files.*', 'fileables.fileable_id as _entity_id')
            ->get()
            ->groupBy('_entity_id');

        // Groupement SA → ligne racine et quantité cumulée (produit des qty
        // le long de la chaîne), pour chaque SA touché par une tâche nesting.
        [$saRootLine, $saCumQty, $saParentByLine] = $this->buildSubAssemblyIndex($saById);

        // DXF/SVG files attached to products or order lines. The DXF is sent to
        // NestEngine, the SVG only when there is no DXF and the engine reads SVG
        // (cutFileFor); otherwise the piece is reported in `excluded_pieces`.
        $cadKinds = [FileKindResolver::KIND_CAD2D, FileKindResolver::KIND_VECTOR];
        $kindOrder = "CASE WHEN files.kind = '" . FileKindResolver::KIND_VECTOR . "' THEN 1 ELSE 2 END";

        $productFiles = $productIds->isEmpty() ? collect() : File::query()
            ->join('fileables', 'fileables.file_id', '=', 'files.id')
            ->whereIn('fileables.fileable_id', $productIds)
            ->where('fileables.fileable_type', Products::class)
            ->whereIn('files.kind', $cadKinds)
            ->orderByRaw($kindOrder)
            ->orderBy('files.id')
            ->select('files.*', 'fileables.fileable_id as _entity_id')
            ->get()
            ->groupBy('_entity_id');

        $lineFiles = $lineIds->isEmpty() ? collect() : File::query()
            ->join('fileables', 'fileables.file_id', '=', 'files.id')
            ->whereIn('fileables.fileable_id', $lineIds)
            ->where('fileables.fileable_type', OrderLines::class)
            ->whereIn('files.kind', $cadKinds)
            ->orderByRaw($kindOrder)
            ->orderBy('files.id')
            ->select('files.*', 'fileables.fileable_id as _entity_id')
            ->get()
            ->groupBy('_entity_id');

        $servicesMap     = [];
        $missingGeometry = [];
        $missingMaterial = [];
        $missingService  = [];

        foreach ($lines as $line) {
            $baseEntry = [
                'line_id'      => $line->id,
                'order_id'     => $line->orders_id,
                'order_code'   => $line->order?->code,
                'product_id'   => $line->product_id,
                'product_code' => $line->Product?->code,
                'label'        => $line->label ?: $line->Product?->label,
                'qty'          => (int) ($line->qty ?? 1),
                // Line detail screen: material, thickness, dimensions and the
                // line's own files (read before the product's) — where a piece
                // in error gets fixed.
                'detail_url'   => route('orders.lines.detail.edit', ['idOrder' => $line->orders_id, 'id' => $line->id]),
            ];

            $nestingTask = $nestingTasks[$line->id] ?? null;
            if (!$nestingTask) {
                if (isset($linesWithNestingTask[$line->id])) continue; // already cut
                $missingService[] = $baseEntry;
                continue;
            }

            $entry = $baseEntry + [
                'service_id'    => $nestingTask->methods_services_id,
                'service_label' => $nestingTask->service_label,
            ];

            $details      = $line->OrderLineDetails;
            $matTask      = $materialTasks[$line->id] ?? null;
            // Sans composant matière (tôle ou barre), le poste de débit décide :
            // un laser tube ou une scie coupe des longueurs, pas des contours.
            $nestType     = $matTask?->nest_type
                ?? (in_array($nestingTask->service_equipment_kind, self::BAR_EQUIPMENT_KINDS, true) ? 'bar' : 'sheet');

            // Line details override the material task (the "detail-edit" screen
            // is the source of truth for the piece as fabricated).
            $matDetails   = trim((string) ($details?->material ?? ''));
            $thickDetails = (float) ($details?->thickness ?? 0);
            $material     = $matDetails !== '' ? $matDetails : trim((string) ($matTask?->mat_material ?? ''));
            $thickness    = $thickDetails > 0 ? $thickDetails : (float) ($matTask?->mat_thickness ?? 0);

            $sid = $nestingTask->methods_services_id;
            if (!isset($servicesMap[$sid])) {
                $servicesMap[$sid] = [
                    'service_id'    => $sid,
                    'service_label' => $nestingTask->service_label,
                    'service_color' => $nestingTask->service_color,
                    'groups'        => [],
                ];
            }

            if ($nestType === 'bar') {
                // Bar / tube — 1D packing. Length to cut = x_size on the details;
                // profile section (y/z) identifies which raw stock to consume.
                $length = (float) ($details?->x_size ?? 0);
                [$yProf, $zProf] = self::barProfile(
                    $details?->diameter, $details?->y_size, $details?->z_size,
                    $matTask?->mat_diameter, $matTask?->mat_y_size, $matTask?->mat_z_size,
                );

                // Profil inconnu admis sans composant matière : la longueur suffit
                // au débit, seul le rapprochement avec le stock de barres manque.
                if ($material === '' || ($yProf <= 0 && $matTask !== null)) {
                    $missingMaterial[] = $entry;
                    continue;
                }
                if ($length <= 0) {
                    $missingGeometry[] = $entry + [
                        'material'  => $material,
                        'thickness' => $thickness,
                    ];
                    continue;
                }

                $gkey = 'bar|' . MaterialKey::of($material) . '|' . $yProf . '|' . $zProf;
                if (!isset($servicesMap[$sid]['groups'][$gkey])) {
                    $servicesMap[$sid]['groups'][$gkey] = [
                        'nest_type' => 'bar',
                        'material'  => $material,
                        'material_key' => MaterialKey::of($material),
                        'y_size'    => $yProf,
                        'z_size'    => $zProf,
                        'thickness' => $thickness,
                        'pieces'    => [],
                    ];
                }
                $servicesMap[$sid]['groups'][$gkey]['pieces'][] = $entry + [
                    'length' => $length,
                ];
                continue;
            }

            // Sheet — 2D bin packing, needs a bounding box (line dims or DXF).
            if ($material === '' || $thickness <= 0) {
                $missingMaterial[] = $entry;
                continue;
            }

            $files = $lineFiles[$line->id] ?? $productFiles[$line->product_id] ?? collect();
            $xLine = (float) ($details?->x_size ?? 0);
            $yLine = (float) ($details?->y_size ?? 0);
            $hasLineDims = $xLine > 0 && $yLine > 0;

            if (!$hasLineDims && $files->isEmpty()) {
                $missingGeometry[] = $entry + [
                    'material'  => $material,
                    'thickness' => $thickness,
                ];
                continue;
            }

            $gkey = 'sheet|' . MaterialKey::of($material) . '|' . $thickness;
            if (!isset($servicesMap[$sid]['groups'][$gkey])) {
                $servicesMap[$sid]['groups'][$gkey] = [
                    'nest_type' => 'sheet',
                    'material'  => $material,
                    'material_key' => MaterialKey::of($material),
                    'thickness' => $thickness,
                    'pieces'    => [],
                ];
            }

            $servicesMap[$sid]['groups'][$gkey]['pieces'][] = $entry + [
                'x_line' => $xLine,
                'y_line' => $yLine,
                'files'  => $files->map(fn ($f) => [
                    'file_id'   => $f->id,
                    'file_ext'  => $f->extension,
                    'file_kind' => $f->kind,
                    'file_url'  => route('files.raw', ['file' => $f->id]),
                ])->values(),
            ];
        }

        // Phase 13 : pièces des sous-ensembles descendants des lignes retenues.
        // Chaque SA avec une tâche nesting active devient une pièce supplémentaire
        // du même groupe (matière + épaisseur), avec sa quantité cumulée et ses
        // dimensions/fichiers propres.
        foreach ($lines as $line) {
            foreach ($saParentByLine[$line->id] ?? [] as $saId) {
                $saNest = $saNestingTasks->get($saId);
                if (!$saNest) {
                    continue;
                }
                $sa = $saById->get($saId);
                if (!$sa) {
                    continue;
                }
                $detail = $saDetails->get($saId);
                $matTaskSa = $saMaterialTasks->get($saId);
                $nestType = $matTaskSa?->nest_type
                    ?? (in_array($saNest->service_equipment_kind, self::BAR_EQUIPMENT_KINDS, true) ? 'bar' : 'sheet');

                $material = trim((string) ($detail?->material ?? '')) !== ''
                    ? trim((string) $detail->material)
                    : trim((string) ($matTaskSa?->mat_material ?? ''));
                $thickness = (float) ($detail?->thickness ?? 0) > 0
                    ? (float) $detail->thickness
                    : (float) ($matTaskSa?->mat_thickness ?? 0);
                $qty = (int) round(($line->qty ?? 1) * ($saCumQty[$saId] ?? 1));

                $baseSaEntry = [
                    'line_id'          => $line->id,
                    'sub_assembly_id'  => $saId,
                    'order_id'         => $line->orders_id,
                    'order_code'       => $line->order?->code,
                    'product_id'       => null,
                    'product_code'     => $sa->code,
                    'label'            => $sa->label ?: ('SA #' . $saId),
                    'qty'              => max(1, $qty),
                    'detail_url'       => route('task.manage', [
                        'id_type' => 'order_lines_id',
                        'id_page' => $line->id,
                        'id_line' => $line->id,
                    ]) . '?tree=1',
                    'service_id'       => $saNest->methods_services_id,
                    'service_label'    => $saNest->service_label,
                ];

                $sid = $saNest->methods_services_id;
                if (!isset($servicesMap[$sid])) {
                    $servicesMap[$sid] = [
                        'service_id'    => $sid,
                        'service_label' => $saNest->service_label,
                        'service_color' => $saNest->service_color,
                        'groups'        => [],
                    ];
                }

                if ($nestType === 'bar') {
                    $length = (float) ($detail?->x_size ?? 0);
                    [$yProf, $zProf] = self::barProfile(
                        $detail?->diameter, $detail?->y_size, $detail?->z_size,
                        $matTaskSa?->mat_diameter, $matTaskSa?->mat_y_size, $matTaskSa?->mat_z_size,
                    );
                    if ($material === '' || ($yProf <= 0 && $matTaskSa !== null)) {
                        $missingMaterial[] = $baseSaEntry;
                        continue;
                    }
                    if ($length <= 0) {
                        $missingGeometry[] = $baseSaEntry + ['material' => $material, 'thickness' => $thickness];
                        continue;
                    }
                    $gkey = 'bar|' . MaterialKey::of($material) . '|' . $yProf . '|' . $zProf;
                    if (!isset($servicesMap[$sid]['groups'][$gkey])) {
                        $servicesMap[$sid]['groups'][$gkey] = [
                            'nest_type' => 'bar',
                            'material'  => $material,
                            'material_key' => MaterialKey::of($material),
                            'y_size'    => $yProf,
                            'z_size'    => $zProf,
                            'pieces'    => [],
                        ];
                    }
                    $servicesMap[$sid]['groups'][$gkey]['pieces'][] = $baseSaEntry + [
                        'length'    => $length,
                        'thickness' => $thickness,
                    ];
                    continue;
                }

                // Sheet
                if ($material === '' || $thickness <= 0) {
                    $missingMaterial[] = $baseSaEntry;
                    continue;
                }
                $filesSa = $saFiles->get($saId, collect());
                $xSa = (float) ($detail?->x_size ?? 0);
                $ySa = (float) ($detail?->y_size ?? 0);
                $hasSaDims = $xSa > 0 && $ySa > 0;
                if (!$hasSaDims && $filesSa->isEmpty()) {
                    $missingGeometry[] = $baseSaEntry + ['material' => $material, 'thickness' => $thickness];
                    continue;
                }
                $gkey = 'sheet|' . MaterialKey::of($material) . '|' . $thickness;
                if (!isset($servicesMap[$sid]['groups'][$gkey])) {
                    $servicesMap[$sid]['groups'][$gkey] = [
                        'nest_type' => 'sheet',
                        'material'  => $material,
                        'material_key' => MaterialKey::of($material),
                        'thickness' => $thickness,
                        'pieces'    => [],
                    ];
                }
                $servicesMap[$sid]['groups'][$gkey]['pieces'][] = $baseSaEntry + [
                    'x_line' => $xSa,
                    'y_line' => $ySa,
                    'files'  => $filesSa->map(fn ($f) => [
                        'file_id'   => $f->id,
                        'file_ext'  => $f->extension,
                        'file_kind' => $f->kind,
                        'file_url'  => route('files.raw', ['file' => $f->id]),
                    ])->values(),
                ];
            }
        }

        // Flatten group maps into indexed arrays for JSON stability
        $services = array_values(array_map(function ($svc) {
            $svc['groups'] = array_values($svc['groups']);
            return $svc;
        }, $servicesMap));

        // One NestEngine job per sheet group. Each group carries back its
        // `job_id` and the sheet size used (the front polls the jobs and shows
        // the SVG previews), or `engine_skipped` when it could not be sent.
        $this->dispatchNestEngineJobs(
            $client,
            $services,
            filter_var($request->input('remnants_first', false), FILTER_VALIDATE_BOOL),
            $request->filled('spacing') ? (float) $request->input('spacing') : null,
        );

        return response()->json([
            'engine'           => 'nestengine',
            'services'         => $services,
            'missing_geometry' => $missingGeometry,
            'missing_material' => $missingMaterial,
            'missing_service'  => $missingService,
            'stats'            => [
                'lines_scanned'   => $lines->count(),
                'orders_included' => $lines->pluck('orders_id')->unique()->count(),
                'include_open'    => $includeOpen,
                'delivery_from'   => $deliveryFrom,
                'delivery_to'     => $deliveryTo,
                'lines_without_date' => $linesWithoutDate,
            ],
        ]);
    }

    /**
     * For each sheet group, copy the DXF files of every piece into a shared
     * inputs directory and POST a NestEngine v1 job. Enriches each group with
     * `job_id`, `sheet_format`, `parts_prepared` and `order_colors`, or with
     * `engine_skipped` (no_cad_file | no_dxf_file | files_unreadable |
     * job_failed) when the group could not be sent — there is no local
     * fallback, the front shows the reason instead. Pieces left out of a job
     * (no file, SVG only, unreadable file) are listed in `excluded_pieces`:
     * NestEngine reads DXF only, and one bad file fails the whole job.
     */
    private function dispatchNestEngineJobs(NestEngineClient $client, array &$services, bool $remnantsFirst = false, ?float $spacing = null): void
    {
        $inputsRoot = $this->nestEngineInputsRoot();
        $inputsReady = is_dir($inputsRoot) || mkdir($inputsRoot, 0775, true) || is_dir($inputsRoot);
        if (!$inputsReady) {
            Log::warning('NestEngine — impossible de créer inputs dir', ['path' => $inputsRoot]);
        }

        $rotations = (int) config('services.nestengine.rotations', 36);
        // Saisi dans l'écran, sinon NESTENGINE_SPACING. Le reliquat des
        // « chutes d'abord » reprend la config gardée en cache, donc le même écart.
        $spacing ??= (float) config('services.nestengine.spacing', 5);
        $maxSheets = (int) config('services.nestengine.max_sheets', 50);
        $svgAccepted = null; // asked to the engine once, on the first SVG-only piece

        // Chutes en stock proposées en plus de la tôle entière (option .env) :
        // job v2 multi-formats, seulement si le moteur le sait et qu'il y a au
        // moins une chute ; sinon job v1 sur le seul format, comme avant.
        $remnantStock = config('services.nestengine.use_remnants') ? app(NestingRemnantStock::class) : null;
        $stockJobs = null; // asked to the engine once, on the first group with remnants

        // An order keeps the same colour in every group, so its pieces are
        // recognisable from one sheet to the next.
        $orderColors = [];
        foreach ($services as $svc) {
            foreach ($svc['groups'] as $group) {
                foreach ($group['pieces'] ?? [] as $p) {
                    if (($group['nest_type'] ?? 'sheet') === 'sheet' && !isset($orderColors[$p['order_id']])) {
                        $orderColors[$p['order_id']] = self::ORDER_COLORS[count($orderColors) % count(self::ORDER_COLORS)];
                    }
                }
            }
        }

        foreach ($services as &$svc) {
            foreach ($svc['groups'] as &$group) {
                if (($group['nest_type'] ?? 'sheet') !== 'sheet') continue;

                $piecesWithFile = array_values(array_filter(
                    $group['pieces'] ?? [],
                    fn ($p) => !empty($p['files'])
                ));
                if (empty($piecesWithFile)) {
                    $group['engine_skipped'] = 'no_cad_file';
                    continue;
                }
                if (!$inputsReady) {
                    $group['engine_skipped'] = 'files_unreadable';
                    continue;
                }

                $excluded = [];
                foreach ($group['pieces'] as $piece) {
                    if (empty($piece['files'])) {
                        $excluded[] = $this->excludedPiece($piece, 'no_file');
                    }
                }

                $sheetFormat = $this->resolveSheetFormat($group['material'] ?? '', (float) ($group['thickness'] ?? 0));

                $jobFolder = Str::uuid()->toString();
                $jobInputs = $inputsRoot.DIRECTORY_SEPARATOR.$jobFolder;
                if (!mkdir($jobInputs, 0775, true) && !is_dir($jobInputs)) {
                    $group['engine_skipped'] = 'files_unreadable';
                    continue;
                }

                $parts = [];
                $jobOrders = [];
                foreach ($piecesWithFile as $piece) {
                    $sourceFile = $this->cutFileFor($piece);
                    $isSvg = ($sourceFile['file_kind'] ?? null) === FileKindResolver::KIND_VECTOR;
                    if ($isSvg) {
                        $svgAccepted ??= $client->supportsSvg();
                        if (!$svgAccepted) $sourceFile = null;
                    }
                    if (!$sourceFile) {
                        $excluded[] = $this->excludedPiece($piece, 'not_dxf');
                        continue;
                    }

                    $sourcePath = $this->resolveFilePath($sourceFile['file_id']);
                    if (!$sourcePath || !is_file($sourcePath)) {
                        $excluded[] = $this->excludedPiece($piece, 'file_missing');
                        continue;
                    }

                    $destName = sprintf('%d_%s.%s',
                        $piece['line_id'],
                        preg_replace('/[^A-Za-z0-9_-]/', '', substr((string) $piece['label'], 0, 40)),
                        $sourceFile['file_ext']
                    );
                    $destAbs = $jobInputs.DIRECTORY_SEPARATOR.$destName;
                    if (!@copy($sourcePath, $destAbs)) {
                        $excluded[] = $this->excludedPiece($piece, 'file_missing');
                        continue;
                    }

                    $color = $orderColors[$piece['order_id']];
                    $jobOrders[$piece['order_id']] = [
                        'order_id'   => $piece['order_id'],
                        'order_code' => $piece['order_code'],
                        'color'      => $color,
                    ];

                    $parts[] = [
                        'id'       => 'line-'.$piece['line_id'],
                        'name'     => (string) ($piece['label'] ?? $piece['line_id']),
                        'qty'      => max(1, (int) ($piece['qty'] ?? 1)),
                        'color'    => $color,
                        'gradeId'  => (string) ($group['material'] ?? ''),
                        ($isSvg ? 'svgFile' : 'dxfFile') => $jobFolder.'/'.$destName,
                    ];
                }

                $group['excluded_pieces'] = $excluded;
                $group['order_colors']    = array_values($jobOrders);

                if (empty($parts)) {
                    @rmdir($jobInputs);
                    $onlyNotDxf = collect($excluded)->every(fn ($e) => in_array($e['reason'], ['not_dxf', 'no_file'], true));
                    $group['engine_skipped'] = $onlyNotDxf ? 'no_dxf_file' : 'files_unreadable';
                    continue;
                }

                $remnants = $remnantStock?->forGroup((string) ($group['material'] ?? ''), (float) ($group['thickness'] ?? 0));
                $withRemnants = false;
                if ($remnants) {
                    $group['remnants_with_drawing'] = $remnants['with_drawing'];
                    $group['remnants_already_offered'] = $remnants['already_offered'];
                    $group['remnants_none'] = !$remnants['offered'] && !$remnants['already_offered'];
                    if ($remnants['offered']) {
                        $stockJobs ??= $client->supportsStockJobs();
                        $withRemnants = $stockJobs;
                        $group['remnants_unsupported'] = !$stockJobs;
                    }
                }

                $engineConfig = [
                    'spacing'      => $spacing,
                    'rotations'    => $rotations,
                    'generations'  => 20,
                    'svgFullColor' => true,
                ];

                try {
                    if ($withRemnants) {
                        // « Chutes d'abord » : 1re passe sur les chutes seules, la
                        // tôle standard ne reçoit que le reliquat (engineFollowUp).
                        // Sinon le moteur choisit le format tôle par tôle.
                        $stock = $remnantsFirst ? [] : [[
                            'id' => self::FULL_SHEET_STOCK_ID, 'type' => 'sheet',
                            'w' => $sheetFormat['x'], 'h' => $sheetFormat['y'], 'qty' => null,
                        ]];
                        foreach ($remnants['offered'] as $r) {
                            $stock[] = ['id' => $r['id'], 'type' => 'sheet', 'w' => $r['w'], 'h' => $r['h'], 'qty' => $r['qty']];
                        }
                        $jobId = $client->createStockJob($stock, $parts, $engineConfig, $maxSheets);
                        $group['engine_api'] = 'v2';
                        $group['remnants']   = $remnants['offered'];
                        if ($remnantsFirst) {
                            $group['remnants_first'] = true;
                            Cache::put(self::followUpKey($jobId), [
                                'user_id'      => auth()->id(),
                                'parts'        => $parts,
                                'sheet_format' => $sheetFormat,
                                'config'       => $engineConfig,
                                'max_sheets'   => $maxSheets,
                                'next_job_id'  => null,
                            ], now()->addHours(self::FOLLOW_UP_TTL_HOURS));
                        }
                    } else {
                        $jobId = $client->createJob(
                            binW: $sheetFormat['x'],
                            binH: $sheetFormat['y'],
                            parts: $parts,
                            config: $engineConfig,
                            maxSheets: $maxSheets,
                        );
                        $group['engine_api'] = 'v1';
                    }
                    $group['job_id']         = $jobId;
                    $group['sheet_format']   = $sheetFormat;
                    $group['parts_prepared'] = count($parts);
                } catch (\Throwable $e) {
                    $group['engine_skipped'] = 'job_failed';
                    Log::warning('NestEngine — createJob failed', [
                        'material'  => $group['material'] ?? null,
                        'thickness' => $group['thickness'] ?? null,
                        'error'     => $e->getMessage(),
                    ]);
                }
            }
        }
        unset($svc, $group);
    }

    /**
     * The file sent to NestEngine for a piece: its DXF, else its SVG. The DXF
     * wins because the engine re-emits its true arcs in the output DXF, where
     * an SVG only yields polylines. The caller drops the SVG when the engine
     * does not read SVG (supportsSvg): it would fail the whole job.
     */
    private function cutFileFor(array $piece): ?array
    {
        $files = $piece['files'] ?? [];
        foreach ([FileKindResolver::KIND_CAD2D, FileKindResolver::KIND_VECTOR] as $kind) {
            foreach ($files as $f) {
                if (($f['file_kind'] ?? null) === $kind) return $f;
            }
        }
        return null;
    }

    /** @return array{line_id: int, order_id: int, order_code: ?string, product_code: ?string, label: ?string, qty: int, detail_url: string, reason: string} */
    private function excludedPiece(array $piece, string $reason): array
    {
        return [
            'line_id'      => $piece['line_id'],
            'order_id'     => $piece['order_id'],
            'order_code'   => $piece['order_code'],
            'product_code' => $piece['product_code'],
            'label'        => $piece['label'],
            'qty'          => $piece['qty'],
            'detail_url'   => $piece['detail_url'],
            'reason'       => $reason,
        ];
    }

    private function resolveFilePath(int $fileId): ?string
    {
        $file = File::find($fileId);
        if (!$file) return null;
        try {
            return Storage::disk($file->disk ?: 'local')->path($file->path);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Pick a sheet size for a (material, thickness) group. Uses the first
     * matching stocked product; falls back to any stocked sheet of that
     * material; then to the largest stocked sheet overall; last resort
     * 3000×1500.
     *
     * @return array{x: float, y: float}|null
     */
    private function resolveSheetFormat(string $material, float $thickness): ?array
    {
        // Casse et espaces ignorés, code ou nom de la matière, comme le
        // rapprochement du stock à l'écran.
        $q = Products::query()
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->where('methods_families.nest_type', 'sheet')
            ->where('products.x_size', '>', 0)
            ->where('products.y_size', '>', 0);

        $exact = MaterialKey::constrain(clone $q, 'products.material', $material)
            ->where('products.thickness', $thickness)
            ->orderByDesc(\DB::raw('products.x_size * products.y_size'))
            ->first(['products.x_size', 'products.y_size']);
        if ($exact) return ['x' => (float) $exact->x_size, 'y' => (float) $exact->y_size];

        $sameMat = MaterialKey::constrain(clone $q, 'products.material', $material)
            ->orderByDesc(\DB::raw('products.x_size * products.y_size'))
            ->first(['products.x_size', 'products.y_size']);
        if ($sameMat) return ['x' => (float) $sameMat->x_size, 'y' => (float) $sameMat->y_size];

        $any = (clone $q)
            ->orderByDesc(\DB::raw('products.x_size * products.y_size'))
            ->first(['products.x_size', 'products.y_size']);
        if ($any) return ['x' => (float) $any->x_size, 'y' => (float) $any->y_size];

        return ['x' => 3000.0, 'y' => 1500.0];
    }

    private function nestEngineInputsRoot(): string
    {
        $path = (string) config('services.nestengine.inputs_dir', 'storage/app/nesting-inputs');
        return $this->isAbsolutePath($path) ? $path : base_path($path);
    }

    private function isAbsolutePath(string $path): bool
    {
        return $path !== '' && (
            $path[0] === '/' || $path[0] === '\\'
            || (strlen($path) > 1 && $path[1] === ':')
        );
    }

    /**
     * Proxy the NestEngine job status. Called by the front on a short interval
     * while any group is still `pending` or `running`.
     *
     * GET /nesting/engine/status/{jobId}
     */
    public function engineStatus(string $jobId)
    {
        $this->assertNestEngineEnabled();
        try {
            $meta = NestEngineClient::fromConfig()->getJob($jobId);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'error' => $e->getMessage()], 502);
        }

        // v2 (stock multi-formats) : un fichier par schéma de découpe, avec son
        // `repeat` et le `stockId` consommé (tôle entière ou chute R1, R2…). Le
        // nombre de pièces par tôle n'est que dans le résultat : recopié ici.
        $files = $meta['files'] ?? [];
        $placedPerPattern = collect($meta['result']['patterns'] ?? [])->pluck('placedPerSheet', 'patternId');
        if ($placedPerPattern->isNotEmpty()) {
            $files = array_map(fn ($f) => isset($f['patternId'])
                ? $f + ['placed' => $placedPerPattern[$f['patternId']] ?? null]
                : $f, $files);
        }

        // Slim payload — the front only needs status, progress hints, and file list.
        return response()->json([
            'jobId'       => $meta['jobId'] ?? $jobId,
            'status'      => $meta['status'] ?? 'unknown',
            'error'       => $meta['error'] ?? null,
            'apiVersion'  => $meta['apiVersion'] ?? 'v1',
            'files'       => $files,
            'stockConsumption' => $meta['result']['stockConsumption'] ?? null,
            'totalPlaced' => $meta['result']['totalPlaced'] ?? null,
            'totalParts'  => $meta['result']['totalParts'] ?? null,
            'unplaced'    => $meta['result']['unplaced'] ?? [],
            'durationMs'  => $meta['result']['durationMs'] ?? null,
        ]);
    }

    /**
     * « Chutes d'abord », 2e passe : une fois la passe sur chutes terminée, les
     * pièces qu'elle n'a pas placées partent sur la tôle standard (job v1). Un
     * seul job par 1re passe : un nouvel appel renvoie le même. `job_id` nul =
     * tout est sur chutes, rien à lancer.
     *
     * POST /nesting/engine/follow-up/{jobId}
     */
    public function engineFollowUp(string $jobId)
    {
        $this->assertNestEngineEnabled();

        $key = self::followUpKey($jobId);
        $plan = Cache::get($key);
        if (!$plan || (int) $plan['user_id'] !== (int) auth()->id()) {
            abort(404);
        }

        try {
            return Cache::lock($key.':lock', 30)->block(15, function () use ($key, $jobId) {
                $plan = Cache::get($key);
                if ($plan['next_job_id'] !== null) {
                    return $this->followUpResponse($plan);
                }

                $client = NestEngineClient::fromConfig();
                $meta = $client->getJob($jobId);
                if (($meta['status'] ?? null) !== 'done') {
                    return response()->json(['message' => 'La passe sur chutes n\'est pas terminée.'], 409);
                }

                // Instances non placées « line-12#3 » → reste par référence.
                $left = [];
                foreach ((array) ($meta['result']['unplaced'] ?? []) as $instance) {
                    $ref = explode('#', (string) $instance)[0];
                    $left[$ref] = ($left[$ref] ?? 0) + 1;
                }

                $parts = [];
                foreach ($plan['parts'] as $part) {
                    if (!empty($left[$part['id']])) {
                        $parts[] = ['qty' => $left[$part['id']]] + $part;
                    }
                }

                $plan['next_job_id'] = $parts === [] ? false : $client->createJob(
                    binW: $plan['sheet_format']['x'],
                    binH: $plan['sheet_format']['y'],
                    parts: $parts,
                    config: $plan['config'],
                    maxSheets: $plan['max_sheets'],
                );
                $plan['next_parts'] = array_sum(array_column($parts, 'qty'));
                Cache::put($key, $plan, now()->addHours(self::FOLLOW_UP_TTL_HOURS));

                return $this->followUpResponse($plan);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return response()->json(['message' => 'Calcul déjà en cours, réessayez.'], 409);
        } catch (\Throwable $e) {
            Log::warning('NestEngine — passe tôle standard non lancée', ['job' => $jobId, 'error' => $e->getMessage()]);
            return response()->json(['message' => 'Le moteur n\'a pas pu imbriquer le reliquat sur tôle standard.'], 502);
        }
    }

    private function followUpResponse(array $plan)
    {
        return response()->json([
            'job_id'       => $plan['next_job_id'] ?: null,
            'parts'        => $plan['next_parts'] ?? 0,
            'sheet_format' => $plan['sheet_format'],
        ]);
    }

    /**
     * Proxy the SVG preview of sheet N — served inline for the browser to embed.
     *
     * GET /nesting/engine/preview/{jobId}/{sheet}
     */
    public function enginePreview(string $jobId, int $sheet)
    {
        $this->assertNestEngineEnabled();
        try {
            $body = NestEngineClient::fromConfig()->fetchSvg($jobId, $sheet);
        } catch (\Throwable $e) {
            abort(502, $e->getMessage());
        }
        return response($body, 200, [
            'Content-Type'  => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Proxy the DXF of sheet N — served as attachment for download.
     *
     * GET /nesting/engine/download/{jobId}/{sheet}
     */
    public function engineDownload(string $jobId, int $sheet)
    {
        $this->assertNestEngineEnabled();
        try {
            $body = NestEngineClient::fromConfig()->fetchDxf($jobId, $sheet);
        } catch (\Throwable $e) {
            abort(502, $e->getMessage());
        }
        return response($body, 200, [
            'Content-Type'        => 'application/vnd.dxf',
            'Content-Disposition' => sprintf('attachment; filename="nest-%s-sheet_%02d.dxf"', $jobId, $sheet),
        ]);
    }

    private function assertNestEngineEnabled(): void
    {
        if (!config('services.nestengine.enabled')) {
            abort(404, 'NestEngine désactivé.');
        }
    }

    /**
     * Find a document by code (quote or order).
     * Returns nesting services present in the document, with their nest_types
     * inferred from the paired MATERIAL tasks (triangulation).
     *
     * GET /nesting/document?code=OR-1712
     */
    public function document(Request $request)
    {
        $request->validate(['code' => 'required|string']);

        $code = $request->input('code');
        $doc  = Quotes::where('code', $code)->first();
        $type = 'quote';

        if (!$doc) {
            $doc  = Orders::where('code', $code)->first();
            $type = 'order';
        }

        if (!$doc) {
            return response()->json(['error' => 'Document non trouvé'], 404);
        }

        $linesField   = $type === 'quote' ? 'quote_lines_id' : 'order_lines_id';
        $lineIds      = $type === 'quote'
            ? $doc->QuoteLines()->pluck('id')
            : $doc->OrderLines()->pluck('id');

        // Services with is_nesting = true that have tasks in this document
        $serviceIds = Task::whereIn($linesField, $lineIds)
            ->join('methods_services', 'tasks.methods_services_id', '=', 'methods_services.id')
            ->where('methods_services.is_nesting', true)
            ->pluck('tasks.methods_services_id')
            ->unique()
            ->values();

        $services = MethodsServices::whereIn('id', $serviceIds)
            ->get()
            ->map(function ($service) use ($lineIds, $linesField) {
                // Lines where this service has tasks
                $serviceLineIds = Task::whereIn($linesField, $lineIds)
                    ->where('methods_services_id', $service->id)
                    ->pluck($linesField)
                    ->unique();

                // Nest types from paired MATERIAL tasks (triangulation) — join au lieu de whereHas
                $nestTypes = Task::whereIn("tasks.{$linesField}", $serviceLineIds)
                    ->where('tasks.methods_services_id', '!=', $service->id)
                    ->where('tasks.component_id', '>', 0)
                    ->join('products', 'products.id', '=', 'tasks.component_id')
                    ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
                    ->whereNotNull('methods_families.nest_type')
                    ->select('tasks.*')
                    ->with('Component.family')
                    ->get()
                    ->pluck('Component.family.nest_type')
                    ->filter()
                    ->unique()
                    ->values();

                return [
                    'id'         => $service->id,
                    'label'      => $service->label,
                    'color'      => $service->color,
                    'nest_types' => $nestTypes,
                ];
            })
            ->filter(fn($s) => $s['nest_types']->isNotEmpty())
            ->values();

        return response()->json([
            'document' => [
                'id'    => $doc->id,
                'type'  => $type,
                'code'  => $doc->code,
                'label' => $doc->label,
            ],
            'services' => $services,
        ]);
    }

    /**
     * Return parts to nest for a given document + service.
     * Each group carries its own nest_type (sheet/bar) from the paired material task.
     *
     * GET /nesting/parts?type=quote&id=42&service_id=5
     */
    public function parts(Request $request)
    {
        $request->validate([
            'type'       => 'required|in:quote,order',
            'id'         => 'required|integer',
            'service_id' => 'required|integer',
        ]);

        $type         = $request->input('type');
        $docId        = (int) $request->input('id');
        $serviceId    = (int) $request->input('service_id');
        $linesField   = $type === 'quote' ? 'quote_lines_id' : 'order_lines_id';
        $lineRelation = $type === 'quote' ? 'QuoteLines'      : 'OrderLines';
        $parentField  = $type === 'quote' ? 'quotes_id'       : 'orders_id';
        $detailsClass = $type === 'quote'
            ? \App\Models\Workflow\QuoteLineDetails::class
            : \App\Models\Workflow\OrderLineDetails::class;

        // Nesting-service tasks — no x_size filter (dimensions come from LineDetails)
        $nestingTasks = Task::where('methods_services_id', $serviceId)
            ->whereHas($lineRelation, fn($q) => $q->where($parentField, $docId))
            ->with($lineRelation)
            ->get();

        // Phase 13 : ajoute les tâches nesting rangées sous un sous-ensemble
        // descendant du document. Elles deviennent leurs propres pièces à
        // imbriquer, avec leurs dimensions (SubAssemblyDetails ou task.x_size).
        $docLineIds = $type === 'quote'
            ? Quotes::findOrFail($docId)->QuoteLines()->pluck('id')->map(fn ($x) => (int) $x)->all()
            : Orders::findOrFail($docId)->OrderLines()->pluck('id')->map(fn ($x) => (int) $x)->all();
        $saDescendantIdsParts = empty($docLineIds)
            ? []
            : app(SubAssemblyTree::class)->descendantIds($linesField, $docLineIds);
        $saNestingTasksParts = empty($saDescendantIdsParts) ? collect() : Task::where('methods_services_id', $serviceId)
            ->whereIn('sub_assembly_id', $saDescendantIdsParts)
            ->get();
        $nestingTasks = $nestingTasks->concat($saNestingTasksParts);

        $lineIds = $nestingTasks->pluck($linesField)->unique();
        $saIdsParts = $nestingTasks->pluck('sub_assembly_id')->filter()->unique();

        // LineDetails for piece dimensions (keyed by line id)
        $lineDetails = $detailsClass::whereIn($linesField, $lineIds)
            ->get()
            ->keyBy($linesField);

        // Paired MATERIAL tasks on the same lines (component_id > 0 with nesting family)
        // Join instead of whereHas to avoid nested subqueries (indexes on component_id + methods_families_id)
        $materialByLine = Task::whereIn("tasks.{$linesField}", $lineIds)
            ->where('tasks.methods_services_id', '!=', $serviceId)
            ->where('tasks.component_id', '>', 0)
            ->join('products', 'products.id', '=', 'tasks.component_id')
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->whereNotNull('methods_families.nest_type')
            ->select('tasks.*')
            ->with('Component.family')
            ->get()
            ->groupBy($linesField);

        // Phase 13 : équivalent au niveau sous-ensemble — matière pairée sous le SA
        // qui porte la tâche nesting, + détails techniques du SA pour les cotes.
        $materialBySa = $saIdsParts->isEmpty() ? collect() : Task::whereIn('tasks.sub_assembly_id', $saIdsParts)
            ->where('tasks.methods_services_id', '!=', $serviceId)
            ->where('tasks.component_id', '>', 0)
            ->join('products', 'products.id', '=', 'tasks.component_id')
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->whereNotNull('methods_families.nest_type')
            ->select('tasks.*')
            ->with('Component.family')
            ->get()
            ->groupBy('sub_assembly_id');
        $detailsBySa = $saIdsParts->isEmpty() ? collect() : SubAssemblyDetail::whereIn('sub_assemblies_id', $saIdsParts)
            ->get()
            ->keyBy('sub_assemblies_id');
        $saModels = $saIdsParts->isEmpty() ? collect() : SubAssembly::whereIn('id', $saIdsParts)
            ->get(['id', 'sub_assembly_id', $linesField, 'ordre', 'code', 'label', 'qty'])
            ->keyBy('id');
        [$saRootParts, $saCumParts] = $this->buildSubAssemblyIndex($saModels, $linesField);

        // Formats de stock disponibles par nest_type — join au lieu de whereHas
        $availableSheets = \App\Models\Products\Products::join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->where('methods_families.nest_type', 'sheet')
            ->where('products.x_size', '>', 0)
            ->get(['products.id', 'products.label', 'products.x_size', 'products.y_size', 'products.thickness', 'products.material'])
            ->map(fn($p) => ['id' => $p->id, 'label' => $p->label, 'x' => (float)$p->x_size, 'y' => (float)$p->y_size, 'thickness' => (float)$p->thickness, 'material' => trim($p->material ?? '')]);

        $availableBars = \App\Models\Products\Products::join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->where('methods_families.nest_type', 'bar')
            ->where('products.x_size', '>', 0)
            ->get(['products.id', 'products.label', 'products.x_size', 'products.y_size', 'products.z_size', 'products.diameter', 'products.thickness', 'products.material'])
            ->map(function ($p) {
                [$y, $z] = self::barProfile($p->diameter, $p->y_size, $p->z_size);

                return ['id' => $p->id, 'label' => $p->label, 'x' => (float)$p->x_size, 'y' => $y, 'z' => $z, 'thickness' => (float)$p->thickness, 'material' => trim($p->material ?? '')];
            });

        $groups = [];

        foreach ($nestingTasks as $task) {
            // Phase 13 : une tâche peut venir d'une ligne (directement) OU d'un
            // sous-ensemble descendant. Dans ce dernier cas, matière, détails
            // techniques et quantité remontent le long de la chaîne SA.
            $saId    = $task->sub_assembly_id ? (int) $task->sub_assembly_id : null;
            $saModel = $saId ? $saModels->get($saId) : null;
            $lineId  = $task->$linesField ?? ($saId ? ($saRootParts[$saId] ?? null) : null);

            $matTask = $saId
                ? ($materialBySa[$saId]?->first() ?? null)
                : ($materialByLine[$lineId]?->first() ?? null);
            $nestType = $matTask?->Component?->family?->nest_type;
            if (!$nestType) continue;

            $details  = $saId
                ? ($detailsBySa[$saId] ?? null)
                : ($lineDetails[$lineId] ?? null);
            $xTask    = (float) ($task->x_size ?? 0);
            $yTask    = (float) ($task->y_size ?? 0);
            $xDetail  = (float) ($details?->x_size ?? 0);
            $yDetail  = (float) ($details?->y_size ?? 0);

            // Dimensions effectives : task en priorité, detail en fallback
            $x = $xTask ?: $xDetail;
            $y = $yTask ?: $yDetail;
            if (!$x) continue;

            // Nom de la pièce + quantité :
            //   - SA : code/label du SA, qty = qty ligne × produit des qty traversées
            //   - ligne : comportement historique
            $lineModel = $task->$lineRelation;
            $pieceName = $saModel
                ? ($saModel->label ?: ('SA #' . $saId))
                : ($lineModel?->label ?? $task->label);
            $qty = $saModel
                ? (int) max(1, round(($lineModel?->qty ?? 1) * ($saCumParts[$saId] ?? 1)))
                : (int) ($lineModel?->qty ?? $task->qty ?? 1);

            // Matière : champ material du composant (pas son label), fallback détail ligne
            $material = $task->material
                ?: ($matTask?->Component?->material
                ?: ($details?->material
                ?: ($matTask?->Component?->label ?? 'Non défini')));

            // Épaisseur de groupement : détail de ligne en priorité (épaisseur réelle de la pièce)
            $thickness = (float) ($details?->thickness ?: ($task->thickness ?: ($matTask?->Component?->thickness ?? 0)));

            // Warning épaisseur : composant vs détail ligne
            $compThickness    = (float) ($matTask?->Component?->thickness ?? 0);
            $detailThickness  = (float) ($details?->thickness ?? 0);
            $thicknessWarning = $compThickness > 0 && $detailThickness > 0
                && $compThickness !== $detailThickness;

            // Warning matière : composant vs détail ligne
            $compMaterial    = trim($matTask?->Component?->material ?? '');
            $detailMaterial  = trim($details?->material ?? '');
            $materialWarning = $compMaterial !== '' && $detailMaterial !== ''
                && $compMaterial !== $detailMaterial;

            if ($nestType === 'sheet') {
                $key = 'sheet|' . MaterialKey::of($material) . '|' . $thickness;
                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'nest_type'        => 'sheet',
                        'material'         => $material,
                        'thickness'        => $thickness,
                        'available_sheets' => $availableSheets->values(),
                        'pieces'           => [],
                    ];
                }
            } else {
                $z   = (float) ($task->z_size ?? $details?->z_size ?? 0);
                // Pièce ronde : le diamètre (tâche, détail, puis composant) fait le profil.
                $diameter = (float) ($task->diameter ?: $details?->diameter ?: $matTask?->Component?->diameter ?: 0);
                if ($diameter > 0) {
                    [$y, $z] = [$diameter, 0.0];
                }
                $key = 'bar|' . MaterialKey::of($material) . '|' . $y . '|' . $z;
                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'nest_type'        => 'bar',
                        'material'         => $material,
                        'y_size'           => $y,
                        'z_size'           => $z,
                        'available_sheets' => $availableBars->values(),
                        'pieces'           => [],
                    ];
                }
            }

            $groups[$key]['pieces'][] = [
                'task_id'          => $task->id,
                'label'            => $pieceName,
                'x'                => $x,
                'y'                => $y,
                'qty'              => $qty,
                'thickness_warn'   => $thicknessWarning,
                'thickness_comp'   => $compThickness ?: null,
                'thickness_detail' => $detailThickness ?: null,
                'material_warn'    => $materialWarning,
                'material_comp'    => $compMaterial ?: null,
                'material_detail'  => $detailMaterial ?: null,
            ];
        }

        return response()->json(['groups' => array_values($groups)]);
    }
}

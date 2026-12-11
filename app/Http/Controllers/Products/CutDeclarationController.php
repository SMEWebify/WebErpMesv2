<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Products\StockLocationProducts;
use App\Services\Stock\CutDeclaration;
use App\Services\Stock\CutReportReader;
use App\Services\Stock\SheetRemnants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/**
 * Écran « Déclarer une découpe », même composant au bureau et à l'atelier
 * (permission stock-cut-declare, posée sur les routes).
 *
 * Programme de la FAO (GED de la commande ou fichier déposé) ou saisie → pièce de
 * stock proposée → validation par CutDeclaration::record().
 */
class CutDeclarationController extends Controller
{
    public function __construct(
        private readonly CutDeclaration $cuts,
        private readonly SheetRemnants $remnants,
        private readonly CutReportReader $reports,
    ) {
    }

    public function index(Request $request)
    {
        return $this->page($request, false);
    }

    public function workshop(Request $request)
    {
        return $this->page($request, true);
    }

    private function page(Request $request, bool $workshop)
    {
        $task = $request->filled('task')
            ? Task::with('OrderLines')->whereKey((int) $request->query('task'))->whereNotNull('component_id')->first()
            : null;

        return view('products.cut-declaration', [
            'workshop' => $workshop,
            'reportReading' => $this->reports->isAvailable(),
            'initial'  => $task ? [
                'task_id'    => $task->id,
                'product_id' => (int) $task->component_id,
                'order_id'   => $task->OrderLines?->orders_id,
            ] : null,
        ]);
    }

    /** GET : programmes .bvc / .lxds de la GED des commandes en cours. */
    public function programs(): JsonResponse
    {
        return response()->json(['programs' => $this->cuts->programs()]);
    }

    /** GET : articles tôle / barre (saisie sans programme). */
    public function products(Request $request): JsonResponse
    {
        return response()->json(['products' => $this->cuts->sheetProducts(
            $request->query('material'),
            $request->filled('thickness') ? (float) $request->query('thickness') : null,
        )]);
    }

    /**
     * POST : imbrications d'un programme (fichier de la GED ou déposé). Rien n'est
     * écrit ; le fichier déposé n'est pas gardé.
     */
    public function read(Request $request): JsonResponse
    {
        $request->validate([
            'file_id' => 'nullable|integer|required_without:file',
            'file'    => 'nullable|file|max:' . (int) config('files.max_size') . '|required_without:file_id',
        ]);

        try {
            if ($request->filled('file_id')) {
                $file = File::findOrFail((int) $request->input('file_id'));
                Gate::authorize('view', $file);
                $nests = $this->cuts->readFile($file);
                $source = [
                    'key'      => 'file-' . $file->id,
                    'name'     => $file->original_file_name ?: $file->name,
                    'order_id' => $this->cuts->orderOf($file)?->id,
                ];
            } else {
                $upload = $request->file('file');
                $nests = $this->cuts->readPath($upload->getRealPath(), $upload->getClientOriginalExtension(), pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME));
                $source = [
                    'key'      => 'sha1-' . sha1_file($upload->getRealPath()),
                    'name'     => $upload->getClientOriginalName(),
                    'order_id' => null,
                ];
            }
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->nestsResponse($nests, $source);
    }

    /**
     * POST : rapport d'imbrication imprimé (PDF, scan, photo) lu par l'IA. Même
     * réponse qu'un programme ; rien n'est écrit, le document n'est pas gardé.
     */
    public function readReport(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:' . implode(',', CutReportReader::EXTENSIONS) . '|max:' . (int) config('files.max_size'),
        ]);

        $upload = $request->file('file');
        try {
            $nests = $this->reports->read($upload);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->nestsResponse($nests, [
            'key'      => 'sha1-' . sha1_file($upload->getRealPath()),
            'name'     => $upload->getClientOriginalName(),
            'order_id' => null,
            'ai'       => true,
        ]);
    }

    /**
     * Imbrications lues, complétées de leur déclaration éventuelle et des
     * articles tôle proposés ; le dessin reste côté serveur.
     *
     * @param  array<int, array<string, mixed>>  $nests
     * @param  array<string, mixed>  $source
     */
    private function nestsResponse(array $nests, array $source): JsonResponse
    {
        if ($nests === []) {
            return response()->json(['message' => __('cut_declaration.no_nest')], 422);
        }

        $canSeeNests = Auth::user()->can('stock-lot-serial-management');
        foreach ($nests as &$nest) {
            $done = $this->cuts->alreadyDeclared(CutDeclaration::externalId($source['key'], $nest['key']));
            $nest['declared'] = $done ? ['id' => $done->id, 'date' => $done->cut_at?->format('d/m/Y H:i'), 'url' => $canSeeNests ? route('products.nests.show', $done->id) : null] : null;
            if (! empty($nest['svg'])) {
                Cache::put(CutDeclaration::drawingCacheKey(Auth::id(), $source['key'], $nest['key']), $nest['svg'], now()->addHours(8));
            }
            $nest['products'] = $this->cuts->sheetProducts($nest['material'], $nest['thickness'] !== null ? (float) $nest['thickness'] : null);
        }
        unset($nest);

        return response()->json(['source' => $source, 'nests' => $nests]);
    }

    /**
     * POST : pièces en stock de l'article, pièce proposée, pièces rattachées aux
     * tâches. Lecture seule.
     */
    public function prepare(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id'      => 'required|integer|exists:products,id',
            'order_id'        => 'nullable|integer',
            'task_id'         => 'nullable|integer',
            'nest'            => 'nullable|array',
            'nest.sheet_x'    => 'nullable|numeric',
            'nest.sheet_y'    => 'nullable|numeric',
            'nest.sheet_qty'  => 'nullable|numeric|min:0',
            'nest.parts'      => 'nullable|array',
            'nest.parts.*.reference' => 'required|string|max:255',
            'nest.parts.*.qty'       => 'required|numeric|min:0',
        ]);

        return response()->json($this->cuts->prepare(
            Products::findOrFail($data['product_id']),
            $data['nest'] ?? null,
            $data['order_id'] ?? null,
            $data['task_id'] ?? null,
        ));
    }

    /** POST : validation de la découpe. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'stock_line_id'      => 'required|integer|exists:stock_location_products,id',
            'piece'              => 'required|string|max:255',
            'sheet_qty'          => 'required|numeric|min:0.001',
            'name'               => 'required|string|max:255',
            'usage_percent'      => 'nullable|numeric|min:0|max:100',
            'comment'            => 'nullable|string|max:2000',
            'source_key'         => 'nullable|string|max:120',
            'nest_key'           => 'nullable|string|max:120|required_with:source_key',
            'declare_good'       => 'boolean',
            'parts'              => 'nullable|array',
            'parts.*.task_id'    => 'nullable|integer',
            'parts.*.reference'  => 'nullable|string|max:255',
            'parts.*.qty'        => 'required|numeric|min:0',
            'remnants'           => 'nullable|array',
        ]);

        $slp = StockLocationProducts::with('Product.family')->findOrFail($data['stock_line_id']);

        try {
            $nest = $this->cuts->record(
                $slp,
                $data['piece'],
                (float) $data['sheet_qty'],
                array_map(fn ($p) => [
                    'task_id'  => ! empty($p['task_id']) ? (int) $p['task_id'] : null,
                    'qty'      => (float) $p['qty'],
                    'part_ref' => $p['reference'] ?? null,
                ], $data['parts'] ?? []),
                $this->remnants->normalize($request->input('remnants'), null, $slp->Product),
                [
                    'name'          => $data['name'],
                    'usage_percent' => $data['usage_percent'] ?? null,
                    'comment'       => $data['comment'] ?? null,
                    'external_id'   => ! empty($data['source_key'])
                        ? CutDeclaration::externalId($data['source_key'], $data['nest_key'])
                        : null,
                ],
                (bool) ($data['declare_good'] ?? false),
                Auth::user(),
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (! empty($data['source_key'])
            && ($svg = Cache::pull(CutDeclaration::drawingCacheKey(Auth::id(), $data['source_key'], $data['nest_key'])))) {
            $this->cuts->attachDrawing($nest, $svg);
        }

        return response()->json([
            'message' => __('cut_declaration.created', ['name' => $nest->name]),
            'nest_id' => $nest->id,
            // La fiche imbrication reste au droit des lots : un opérateur n'y a pas accès.
            'url'     => Auth::user()->can('stock-lot-serial-management') ? route('products.nests.show', $nest->id) : null,
        ], 201);
    }
}

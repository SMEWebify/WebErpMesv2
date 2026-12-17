<?php

namespace App\Http\Controllers\Workflow;

use App\Services\Invoicing\DownPayments;
use App\Casts\EquipmentTags;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Support\Facades\Auth;
use App\Events\OrderLineUpdated;
use App\Events\DeliveryLineUpdated;
use Illuminate\Support\Facades\DB;
use App\Services\Cad\CadImportService;
use App\Services\Files\LineThumbnailFile;
use App\Services\ImportCsvService;
use App\Services\DeliveryService;
use App\Services\Receivables\CreditLimitGuard;
use App\Services\Quality\DerogationDeliveryGuard;
use App\Services\Production\ManufacturingDossierGate;
use App\Services\Production\ManufacturingDossierException;
use App\Services\DeliveryLineService;
use App\Services\InvoiceService;
use App\Services\InvoiceLineService;
use App\Services\SerialNumberService;
use App\Services\DocumentCodeGenerator;
use App\Services\SelectDataService;
use App\Http\Controllers\Controller;
use App\Models\Admin\Factory;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\OrderLineDetails;
use App\Models\Workflow\OrderLineDelayHistory;
use App\Support\OrderLineDelayContext;
use App\Models\Companies\CompanyDocumentDefault;
use App\Models\Products\Products;
use App\Models\Products\CustomerPriceList;
use App\Models\Methods\MethodsUnits;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Accounting\AccountingVat;
use App\Models\Planning\Task;
use App\Services\Workflow\LineTasksSummary;
use App\Services\Planning\BillOfMaterialsCopier;
use App\Services\Workflow\ResaleSupplyTask;
use App\Services\Production\ProductionRelease;
use App\Services\Production\ProductionReleaseException;
use App\Services\Workflow\OrderLineCalculatedPrice;
use App\Services\Workflow\OrderLineCalculatedPriceException;
use App\Services\Workflow\OrderLineCancellation;
use App\Services\Workflow\OrderLineCancellationException;
use App\Services\Workflow\OrderDictation;
use App\Services\Quotes\QuoteDictation;
use App\Http\Requests\Workflow\UpdateOrderLineDetailsRequest;

class OrderLinesController extends Controller
{
    protected SelectDataService $selectDataService;

    public function __construct(SelectDataService $selectDataService)
    {
        $this->selectDataService = $selectDataService;
    }

    /**
     * @return \Illuminate\Contracts\View\View
     */
    public function index()
    {
        return view('workflow/orders-lines-index');
    }

    public function listJson(Request $request)
    {
        $search           = $request->get('search', '');
        $sortField        = $request->get('sort', 'label');
        $sortAsc          = $request->boolean('asc', true);
        $productId        = $request->get('product_id');
        $deliveryStatuses = array_filter(array_map('intval', (array) $request->get('delivery_statuses', [])));

        $allowed = ['label', 'code', 'orders_id', 'qty', 'selling_price', 'delivery_date', 'tasks_status', 'delivery_status', 'invoice_status', 'created_at', 'ordre'];
        if (!in_array($sortField, $allowed)) {
            $sortField = 'label';
        }

        $dir = $sortAsc ? 'asc' : 'desc';

        $query = OrderLines::with([
                'order:id,code,type',
                'Unit:id,label',
                'VAT:id,label',
                'DeliveryLines:id,order_line_id,qty,deliverys_id',
                'DeliveryLines.delivery:id,code',
                'InvoiceLines:id,order_line_id,qty,invoices_id',
                'InvoiceLines.invoice:id,code',
                'releasedBy:id,name',
            ])
            ->articles()
            ->withCount(['Task', 'SubAssembly'])
            ->when($search, fn ($q) => $q->where('label', 'like', '%'.$search.'%'))
            ->when(is_numeric($productId), fn ($q) => $q->where('product_id', $productId))
            ->when(!empty($deliveryStatuses), fn ($q) => $q->whereIn('delivery_status', $deliveryStatuses))
            ->orderBy($sortField, $dir);

        $lines = $query->paginate(15);

        // Compteurs multi-niveau pour le badge « cette ligne contient un arbre » :
        // total toutes profondeurs et profondeur max, une CTE pour toute la page.
        $saSummary = app(\App\Services\Planning\SubAssemblyTree::class)
            ->descendantSummary('order_lines_id', $lines->pluck('id')->all());

        return response()->json([
            'data' => $lines->map(fn ($l) => [
                'id'                   => $l->id,
                'orders_id'            => $l->orders_id,
                'order_code'           => $l->order?->code,
                'order_type'           => $l->order?->type,
                'order_url'            => route('orders.show', ['id' => $l->orders_id]),
                'ordre'                => $l->ordre,
                'code'                 => $l->code,
                'ind'                  => $l->ind,
                'product_id'           => $l->product_id,
                'product_url'          => $l->product_id ? route('products.show', ['id' => $l->product_id]) : null,
                'label'                => $l->label,
                'qty'                  => $l->qty,
                'delivered_qty'        => $l->delivered_qty,
                'invoiced_qty'         => $l->invoiced_qty,
                'unit_label'           => $l->Unit?->label,
                'selling_price'        => (float) ($l->getRawOriginal('selling_price') ?? 0),
                'use_calculated_price' => (bool) $l->use_calculated_price,
                'discount'             => $l->discount,
                'vat_label'            => $l->VAT?->label,
                'delivery_date'        => $l->delivery_date,
                'tasks_status'         => $l->tasks_status,
                'delivery_status'      => $l->delivery_status,
                'invoice_status'       => $l->invoice_status,
                'delivery_progress'    => $l->qty > 0 ? round($l->delivered_qty / $l->qty * 100, 1) : 0,
                'invoice_progress'     => $l->qty > 0 ? round($l->invoiced_qty / $l->qty * 100, 1) : 0,
                'task_count'           => $l->task_count,
                'sub_assembly_count'   => $l->sub_assembly_count,
                'sub_assembly_total'   => $saSummary[(int) $l->id]['count'] ?? 0,
                'sub_assembly_depth'   => $saSummary[(int) $l->id]['depth'] ?? 0,
                'task_url'             => route('task.manage', ['id_type' => 'order_lines_id', 'id_page' => $l->orders_id, 'id_line' => $l->id]),
                'release'              => $this->releasePayload($l),
                'delivery_lines'       => $l->DeliveryLines->map(fn ($dl) => [
                    'id'           => $dl->id,
                    'qty'          => $dl->qty,
                    'delivery_code' => $dl->delivery?->code,
                    'delivery_url'  => $dl->deliverys_id ? route('deliverys.show', ['id' => $dl->deliverys_id]) : null,
                ]),
                'invoice_lines'        => $l->InvoiceLines->map(fn ($il) => [
                    'id'           => $il->id,
                    'qty'          => $il->qty,
                    'invoice_code' => $il->invoice?->code,
                    'invoice_url'  => $il->invoices_id ? route('invoices.show', ['id' => $il->invoices_id]) : null,
                ]),
            ]),
            'meta' => [
                'total'        => $lines->total(),
                'per_page'     => $lines->perPage(),
                'current_page' => $lines->currentPage(),
                'last_page'    => $lines->lastPage(),
            ],
        ]);
    }

    /**
     * POST — bon pour fabrication de la ligne (permission production-release).
     */
    public function releaseJson(int $id, ProductionRelease $release)
    {
        $line = OrderLines::with('order')->findOrFail($id);

        try {
            $release->release($line, Auth::user());
        } catch (ProductionReleaseException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => __('production_release.released_ok'),
            'release' => $this->releasePayload($line->fresh('releasedBy')),
        ]);
    }

    /**
     * DELETE — annule le bon pour fabrication tant qu'aucune tâche n'a démarré.
     */
    public function revokeReleaseJson(int $id, ProductionRelease $release)
    {
        $line = OrderLines::findOrFail($id);

        try {
            $release->revoke($line);
        } catch (ProductionReleaseException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => __('production_release.revoked_ok'),
            'release' => $this->releasePayload($line->fresh('releasedBy')),
        ]);
    }

    /**
     * POST — bon pour fabrication des lignes cochées d'une commande. Chaque
     * ligne est jugée seule : les refus (revue, changement en attente,
     * présentation) sont rendus avec leur motif sans empêcher les autres.
     */
    public function releaseManyJson(Request $request, int $orderId, ProductionRelease $release)
    {
        $request->validate(['line_ids' => 'required|array|min:1', 'line_ids.*' => 'integer']);

        $lines = OrderLines::with('order')
            ->where('orders_id', $orderId)
            ->whereIn('id', $request->input('line_ids'))
            ->orderBy('ordre')
            ->get();

        $released = [];
        $refused  = [];

        foreach ($lines as $line) {
            if ($release->isReleased($line)) {
                continue;
            }

            try {
                $release->release($line, Auth::user());
                $released[] = $line->id;
            } catch (ProductionReleaseException $e) {
                $refused[] = ['id' => $line->id, 'code' => $line->code ?: '#' . $line->id, 'message' => $e->getMessage()];
            }
        }

        $states = OrderLines::with('releasedBy:id,name')->whereIn('id', $lines->pluck('id'))->get()
            ->mapWithKeys(fn (OrderLines $l) => [$l->id => $this->releasePayload($l)]);

        return response()->json([
            'released' => $released,
            'refused'  => $refused,
            'lines'    => $states,
            'message'  => __('production_release.bulk_result', ['count' => count($released)]),
        ]);
    }

    private function releasePayload(OrderLines $line): array
    {
        return [
            'released_at' => $line->released_for_production_at?->toIso8601String(),
            'released_by' => $line->releasedBy?->name,
        ];
    }

    /**
     * POST — dossier de fin de fabrication des lignes cochées d'une commande
     * (permission dossier-validate). `action` : validate | revoke | require | waive.
     * Chaque ligne est jugée seule : les refus sont rendus avec leur motif.
     */
    public function dossierManyJson(Request $request, int $orderId, ManufacturingDossierGate $gate)
    {
        $request->validate([
            'line_ids'   => 'required|array|min:1',
            'line_ids.*' => 'integer',
            'action'     => 'required|in:validate,revoke,require,waive',
        ]);
        $action = $request->input('action');

        $lines = OrderLines::query()
            ->where('orders_id', $orderId)
            ->whereIn('id', $request->input('line_ids'))
            ->orderBy('ordre')
            ->get();

        $done    = [];
        $refused = [];

        foreach ($lines as $line) {
            try {
                match ($action) {
                    'validate' => $gate->validate($line, Auth::user()),
                    'revoke'   => $gate->revoke($line),
                    'require'  => $gate->setRequired($line, true),
                    'waive'    => $gate->setRequired($line, false),
                };
                $done[] = $line->id;
            } catch (ManufacturingDossierException $e) {
                $refused[] = ['id' => $line->id, 'code' => $line->code ?: '#' . $line->id, 'message' => $e->getMessage()];
            }
        }

        $states = OrderLines::with('dossierValidatedBy:id,name')->whereIn('id', $lines->pluck('id'))->get()
            ->mapWithKeys(fn (OrderLines $l) => [$l->id => $this->dossierPayload($l)]);

        return response()->json([
            'done'    => $done,
            'refused' => $refused,
            'lines'   => $states,
            'message' => __('manufacturing_dossier.bulk_result.' . $action, ['count' => count($done)]),
        ]);
    }

    private function dossierPayload(OrderLines $line): array
    {
        return [
            'required'     => (bool) $line->dossier_required,
            'validated_at' => $line->dossier_validated_at?->toIso8601String(),
            'validated_by' => $line->dossierValidatedBy?->name,
            'source'       => $line->dossier_source,
        ];
    }

    /**
     * Lignes cochées qui appartiennent bien à la commande : les autres sont
     * ignorées par la création du BL ou de la facture, donc pas contrôlées.
     *
     * @return array<int, int>
     */
    private function linesOfOrder(int $orderId, ?array $lineIds): array
    {
        return OrderLines::where('orders_id', $orderId)
            ->whereIn('id', array_map('intval', (array) $lineIds))
            ->pluck('id')
            ->all();
    }

    /**
     * Lignes cochées de la commande, verrouillées jusqu'à la fin de la transaction et
     * rendues dans l'ordre de la sélection. À appeler dans une transaction.
     *
     * @return \Illuminate\Support\Collection<int, OrderLines>
     */
    private function lockOrderLines(int $orderId, ?array $lineIds)
    {
        $lineIds = array_map('intval', (array) $lineIds);
        $lines   = OrderLines::where('orders_id', $orderId)
            ->whereIn('id', $lineIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        return collect($lineIds)->unique()->map(fn (int $id) => $lines->get($id))->filter()->values();
    }

    /**
     * @param \App\Http\Requests\Workflow\UpdateOrderLineDetailsRequest $request
     * @param int $idOrder
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update($idOrder, UpdateOrderLineDetailsRequest $request)
    {
        $OrderLineDetails = OrderLineDetails::findOrFail($request->id);
        $validated = $request->validated();
        $validated['custom_requirements'] = $this->sanitizeCustomRequirements($request->input('custom_requirements', []));

        $OrderLineDetails->update($validated);

        return redirect()->route('orders.show', ['id' => $idOrder])->with('success', 'Successfully updated order detail line');
    }

    private function sanitizeCustomRequirements(array $requirements): array
    {
        return collect($requirements)
            ->map(function ($requirement) {
                return [
                    'label' => isset($requirement['label']) ? trim($requirement['label']) : '',
                    'value' => isset($requirement['value']) ? trim($requirement['value']) : '',
                ];
            })
            ->filter(function ($requirement) {
                return $requirement['label'] !== '' || $requirement['value'] !== '';
            })
            ->values()
            ->all();
    }

    /**
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function StoreImage($idOrder,Request $request)
    {
        
        $request->validate([
            'picture' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);
        
        if($request->hasFile('picture')){
            $OrderLineDetails = OrderLineDetails::findOrFail($request->id);
            $file =  $request->file('picture');
            $extension = $file->guessExtension() ?: 'bin';
            $filename = time() . '_' . uniqid() . '.' . $extension;
            $file->move(public_path('images/order-lines'), $filename);
            $OrderLineDetails->update(['picture' => $filename]);
            $OrderLineDetails->save();
            return redirect()->route('orders.show', ['id' =>  $idOrder])->with('success', 'Successfully updated image');
        }
        else{
            return back()->withInput()->withErrors(['msg' => 'Error, no image selected']);
        }
    }

    /**
     * Imports order lines from a CSV file.
     *
     * @param int $idOrder The ID of the order to import lines into.
     * @param \Illuminate\Http\Request $request The HTTP request instance containing the CSV file.
     * @param \App\Services\ImportCsvService $importCsvService The service responsible for importing CSV data.
     * @return \Illuminate\Http\RedirectResponse Redirects back to the previous page after import.
     */
    public function import($idOrder, Request $request, ImportCsvService $importCsvService)
    {
        return $importCsvService->importOrderLines($idOrder, $request);
    }

    // -------------------------------------------------------------------------
    // JSON API — React OrderLinesPage
    // -------------------------------------------------------------------------

    public function linesForOrderJson($orderId)
    {
        $order = Orders::findOrFail($orderId);
        abort_unless(auth()->check(), 403);

        $lines = OrderLines::with([
                'Unit:id,label,code',
                'VAT:id,label,rate',
                'Product:id,code,label,drawing_file',
                'OrderLineDetails:id,order_lines_id,picture',
                'DeliveryLines:id,order_line_id,qty,deliverys_id',
                'DeliveryLines.delivery:id,code',
                'InvoiceLines:id,order_line_id,qty,invoices_id',
                'InvoiceLines.invoice:id,code',
                'releasedBy:id,name',
                'dossierValidatedBy:id,name',
                // Vignette de repli quand le détail n'a pas d'image.
                'files'         => fn ($q) => $q->select(LineThumbnailFile::COLUMNS),
                'Product.files' => fn ($q) => $q->select(LineThumbnailFile::COLUMNS),
            ])
            ->withCount(['Task', 'SubAssembly'])
            ->where('orders_id', $orderId)
            ->orderBy('ordre', 'asc')
            ->get()
            ->each(fn (OrderLines $l) => $l->setRelation('order', $order));

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $locale   = config('app.locale', 'fr');
        // Compteurs multi-niveau (total + profondeur) en une CTE pour la page.
        $saSummary = app(\App\Services\Planning\SubAssemblyTree::class)
            ->descendantSummary('order_lines_id', $lines->pluck('id')->all());
        $lines->each(function ($l) use ($saSummary) {
            $s = $saSummary[(int) $l->id] ?? ['count' => 0, 'depth' => 0];
            $l->sub_assembly_total = $s['count'];
            $l->sub_assembly_depth = $s['depth'];
        });

        return response()->json([
            'lines'        => $lines->map(fn ($l) => $this->formatLineJson($l, $currency, $locale)),
            'order_statu'  => $order->statu,
            'order_type'   => $order->type,
        ]);
    }

    public function selectDataForOrderJson($orderId)
    {
        abort_unless(auth()->check(), 403);
        $order   = Orders::with('companie')->findOrFail($orderId);
        $factory = app('Factory');

        return response()->json([
            'units'             => $this->selectDataService->getUnitsSelect(),
            'vats'              => $this->selectDataService->getVATSelect(),
            'currency'          => $factory->curency ?? 'EUR',
            'customer_discount' => (float) ($order->companie->discount ?? 0),
            'customer_id'       => $order->companie?->id,
            'customer_type'     => $order->companie?->client_type !== null ? (int) $order->companie->client_type : null,
            'default_delivery'  => $order->validity_date,
        ]);
    }

    public function priceListForProductJson($orderId, $productId)
    {
        abort_unless(auth()->check(), 403);
        $order        = Orders::with('companie')->findOrFail($orderId);
        $factory      = app('Factory');
        $currency     = $factory->curency ?? 'EUR';
        $locale       = config('app.locale', 'fr');
        $customerId   = $order->companie?->id;
        $customerType = $order->companie?->client_type !== null ? (int) $order->companie->client_type : null;

        $priceList = CustomerPriceList::with('company')
            ->where('products_id', $productId)
            ->get()
            ->filter(function ($price) use ($customerId, $customerType) {
                if ($price->companies_id && $customerId && (int) $price->companies_id === (int) $customerId) {
                    return true;
                }
                if ($price->companies_id) {
                    return false;
                }
                if ($price->customer_type !== null && $customerType !== null) {
                    return (int) $price->customer_type === (int) $customerType;
                }
                return $price->companies_id === null && $price->customer_type === null;
            })
            ->values()
            ->map(fn ($p) => [
                'id'              => $p->id,
                'min_qty'         => (int) $p->min_qty,
                'max_qty'         => $p->max_qty !== null ? (int) $p->max_qty : null,
                'price'           => (float) $p->price,
                'formatted_price' => Number::currency($p->price, $currency, $locale),
                'scope'           => $p->companies_id ? 'company' : ($p->customer_type !== null ? 'segment' : 'general'),
                'scope_label'     => $p->companies_id
                    ? ('Client - ' . ($p->company?->label ?? '#' . $p->companies_id))
                    : ($p->customer_type !== null ? 'Segment ' . $p->customer_type : 'Général'),
            ]);

        return response()->json(['price_list' => $priceList]);
    }

    public function storeLineJson($orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $order = Orders::findOrFail($orderId);
        abort_if($order->statu == 6 || $order->type == 2, 403);

        $validated = $request->validate([
            'ordre'              => 'required|numeric|min:1',
            'label'              => 'required|string|max:255',
            'qty'                => 'required|numeric|min:0',
            'selling_price'      => 'required|numeric|min:0',
            'discount'           => 'required|numeric|min:0|max:100',
            'product_id'         => 'nullable|exists:products,id',
            'code'               => 'nullable|string|max:255',
            'ind'                => 'nullable|string|max:50',
            'methods_units_id'   => 'nullable|exists:methods_units,id',
            'accounting_vats_id' => 'nullable|exists:accounting_vats,id',
            'delivery_date'      => 'nullable|date',
            ...EquipmentTags::RULES,
        ]);

        $defaultVat  = AccountingVat::getDefault();
        $defaultUnit = MethodsUnits::getDefault();

        if (! $defaultVat || ! $defaultUnit) {
            return response()->json(['error' => 'No default VAT or Unit configured'], 422);
        }

        // Plafond d'encours : la ligne ajoute son montant TTC à la commande.
        [$creditCheck, $creditRefusal] = $this->creditGuardForLines($request, $order, self::lineTtc(
            $validated['qty'], $validated['selling_price'], $validated['discount'],
            $validated['accounting_vats_id'] ?? $defaultVat->id
        ));
        if ($creditRefusal) {
            return $creditRefusal;
        }

        $line = OrderLines::create([
            'orders_id'                 => $orderId,
            'ordre'                     => $validated['ordre'],
            'code'                      => $validated['code'] ?? '',
            'ind'                       => $validated['ind'] ?? (!empty($validated['product_id']) ? Products::whereKey($validated['product_id'])->value('ind') : null),
            'product_id'                => $validated['product_id'] ?? null,
            'label'                     => $validated['label'],
            'equipment_tag'             => $validated['equipment_tag'] ?? null,
            'qty'                       => $validated['qty'],
            'delivered_remaining_qty'   => $validated['qty'],
            'invoiced_remaining_qty'    => $validated['qty'],
            'methods_units_id'          => $validated['methods_units_id'] ?? $defaultUnit->id,
            'selling_price'             => $validated['selling_price'],
            'discount'                  => $validated['discount'],
            'accounting_vats_id'        => $validated['accounting_vats_id'] ?? $defaultVat->id,
            'delivery_date'             => $validated['delivery_date'] ?? null,
        ]);

        $detailData = ['order_lines_id' => $line->id];
        if ($line->product_id) {
            $product = Products::find($line->product_id);
            if ($product) {
                $detailData = array_merge($detailData, $this->buildDetailDataFromProduct($product));
            }
        }
        OrderLineDetails::create($detailData);
        app(CreditLimitGuard::class)->recordOverride($creditCheck, $order, $order->companies_id);

        // Achat-revente : article acheté sans gamme → tâche de fourniture (Demande d'achat).
        if (app(ResaleSupplyTask::class)->provision($line)) {
            $line->refresh();
        }

        $line->load(['Unit:id,label,code', 'VAT:id,label,rate', 'Product:id,code,label,drawing_file', 'OrderLineDetails:id,order_lines_id,picture']);
        $line->loadCount(['Task', 'SubAssembly']);

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        return response()->json(['line' => $this->formatLineJson($line, $currency, config('app.locale'))], 201);
    }

    /**
     * Dictée : lignes relues dans le brouillon (OrderDictationController),
     * ajoutées en fin de commande et marquées ai_proposed_at.
     */
    public function storeDictatedJson($orderId, Request $request, OrderDictation $dictation)
    {
        abort_unless(auth()->check(), 403);
        $order = Orders::findOrFail($orderId);
        if ($refusal = $dictation->refusal($order)) {
            return response()->json(['message' => $refusal], 403);
        }

        $validated = $request->validate([
            'lines'                    => 'required|array|min:1|max:' . QuoteDictation::MAX_LINES,
            'lines.*.label'            => 'required|string|max:255',
            'lines.*.qty'              => 'required|numeric|min:0',
            'lines.*.methods_units_id' => 'nullable|exists:methods_units,id',
            'lines.*.selling_price'    => 'nullable|numeric|min:0',
            'lines.*.material'         => 'nullable|string|max:255',
            'lines.*.internal_comment' => 'nullable|string|max:2000',
        ]);

        try {
            // Plafond d'encours : les lignes ajoutent leur montant TTC à la commande.
            [$creditCheck, $creditRefusal] = $this->creditGuardForLines($request, $order, $dictation->ttc($validated['lines']));
            if ($creditRefusal) {
                return $creditRefusal;
            }
            $created = $dictation->create($order, $validated['lines']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        app(CreditLimitGuard::class)->recordOverride($creditCheck, $order, $order->companies_id);

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        $lines = $created->map(function (OrderLines $line) use ($currency) {
            $line->load(['Unit:id,label,code', 'VAT:id,label,rate', 'Product:id,code,label,drawing_file', 'OrderLineDetails:id,order_lines_id,picture']);
            $line->loadCount(['Task', 'SubAssembly']);

            return $this->formatLineJson($line, $currency, config('app.locale'));
        });

        return response()->json(['lines' => $lines->values()], 201);
    }

    public function updateLineJson($orderId, $id, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        $validated = $request->validate([
            'ordre'              => 'required|numeric|min:0',
            'label'              => 'required|string|max:255',
            'qty'                => 'required|numeric|min:0',
            'selling_price'      => 'required|numeric|min:0',
            'discount'           => 'required|numeric|min:0|max:100',
            'product_id'         => 'nullable|exists:products,id',
            'code'               => 'nullable|string|max:255',
            'ind'                => 'nullable|string|max:50',
            'methods_units_id'   => 'nullable|exists:methods_units,id',
            'accounting_vats_id' => 'nullable|exists:accounting_vats,id',
            'delivery_date'      => 'nullable|date',
            ...EquipmentTags::RULES,
        ]);

        // Plafond d'encours : seule la hausse du montant TTC de la ligne est contrôlée.
        $before = self::lineTtc($line->qty, $line->selling_price, $line->discount, $line->accounting_vats_id);
        $after  = self::lineTtc(
            $validated['qty'], $validated['selling_price'], $validated['discount'],
            $validated['accounting_vats_id'] ?? $line->accounting_vats_id
        );
        $order = Orders::findOrFail($orderId);
        [$creditCheck, $creditRefusal] = $this->creditGuardForLines($request, $order, $after - $before);
        if ($creditRefusal) {
            return $creditRefusal;
        }

        // Motif du report : facultatif, tronqué plutôt que refusé (jamais bloquant).
        $reason = is_scalar($request->input('delay_reason')) ? (string) $request->input('delay_reason') : null;
        OrderLineDelayContext::run(OrderLineDelayHistory::ORIGIN_MANUAL, fn () => $line->update($validated), $reason);
        app(CreditLimitGuard::class)->recordOverride($creditCheck, $order, $order->companies_id);
        $line->load(['Unit:id,label,code', 'VAT:id,label,rate', 'Product:id,code,label,drawing_file', 'OrderLineDetails:id,order_lines_id,picture']);
        $line->loadCount(['Task', 'SubAssembly']);

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        return response()->json(['line' => $this->formatLineJson($line, $currency, config('app.locale'))]);
    }

    /**
     * Reports de la ligne (delivery_date et internal_delay), du plus récent au plus ancien.
     */
    public function delayHistoryJson($orderId, $id)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        $history = OrderLineDelayHistory::with('user:id,name')
            ->where('order_lines_id', $line->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (OrderLineDelayHistory $h) => [
                'id'         => $h->id,
                'field'      => $h->field,
                'old_value'  => $h->old_value,
                'new_value'  => $h->new_value,
                'reason'     => $h->reason,
                'origin'     => $h->origin,
                'user_name'  => $h->user?->name,
                'created_at' => $h->created_at?->format('Y-m-d H:i'),
            ]);

        return response()->json([
            'promised_delivery_date' => $line->promised_delivery_date,
            'delivery_date'          => $line->delivery_date,
            'internal_delay'         => $line->internal_delay,
            'history'                => $history,
        ]);
    }

    public function destroyLineJson($orderId, $id)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        // Livrée ou facturée : la supprimer casserait le BL / la facture qui la cite.
        if ($refusal = app(OrderLineCancellation::class)->deletionRefusal($line)) {
            return response()->json(['message' => $refusal, 'can_cancel' => app(OrderLineCancellation::class)->refusal($line) === null], 422);
        }

        $line->delete();
        Task::where('order_lines_id', $id)->delete();

        return response()->json(['success' => true]);
    }

    public function breakDownLineJson($orderId, $id)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        abort_if(!$line->product_id, 422);

        $firstStatus = \App\Models\Planning\Status::select('id')->orderBy('order')->first();
        $statusId    = $firstStatus?->id;

        app(BillOfMaterialsCopier::class)
            ->copy('products_id', $line->product_id, 'order_lines_id', $line->id, '3', $statusId ? ['status_id' => $statusId] : []);

        $line->tasks_status = 2;
        $line->save();

        $line->loadCount(['Task', 'SubAssembly']);
        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        return response()->json(['line' => $this->formatLineJson($line, $currency, config('app.locale'))]);
    }

    public function duplicateLineJson($orderId, $id, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        // Plafond d'encours : la copie ajoute le montant TTC de la ligne.
        $order = Orders::findOrFail($orderId);
        [$creditCheck, $creditRefusal] = $this->creditGuardForLines($request, $order, self::lineTtc(
            $line->qty, $line->selling_price, $line->discount, $line->accounting_vats_id
        ));
        if ($creditRefusal) {
            return $creditRefusal;
        }

        $newLine = DB::transaction(function () use ($line, $orderId) {
            // La copie s'insère juste sous l'original : on décale la suite.
            OrderLines::where('orders_id', $orderId)
                ->where('ordre', '>', $line->ordre)
                ->increment('ordre');

            $newLine        = $line->replicate();
            $newLine->ordre = $line->ordre + 1;
            $newLine->code  = $line->code . '#dup' . $line->id;
            $newLine->label = $line->label . '#dup' . $line->id;
            // Un repère désigne un seul équipement : la copie n'en reprend aucun.
            $newLine->equipment_tag = null;
            // La copie n'a pas été proposée par l'IA.
            $newLine->ai_proposed_at = null;
            // Reset delivery/invoice tracking fields
            $newLine->delivered_qty           = 0;
            $newLine->delivered_remaining_qty = $line->qty;
            $newLine->invoiced_qty            = 0;
            $newLine->invoiced_remaining_qty  = $line->qty;
            $newLine->delivery_status         = 1;
            $newLine->invoice_status          = 1;
            $newLine->tasks_status            = 1;
            // Nouvelle ligne : sa date promise est sa date de livraison actuelle (OrderLinesObserver::creating).
            $newLine->promised_delivery_date  = null;
            $newLine->save();

            $details = OrderLineDetails::where('order_lines_id', $line->id)->first();
            if ($details) {
                $newDetails                 = $details->replicate();
                $newDetails->order_lines_id = $newLine->id;
                $newDetails->save();
            } else {
                OrderLineDetails::create(['order_lines_id' => $newLine->id]);
            }

            app(BillOfMaterialsCopier::class)
                ->copy('order_lines_id', $line->id, 'order_lines_id', $newLine->id, '5');

            return $newLine;
        });
        app(CreditLimitGuard::class)->recordOverride($creditCheck, $order, $order->companies_id);

        $newLine->load(['Unit:id,label,code', 'VAT:id,label,rate', 'Product:id,code,label,drawing_file', 'OrderLineDetails:id,order_lines_id,picture']);
        $newLine->loadCount(['Task', 'SubAssembly']);

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        return response()->json(['line' => $this->formatLineJson($newLine, $currency, config('app.locale'))], 201);
    }

    public function moveLineJson($orderId, $id, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $line      = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();
        $direction = $request->input('direction');

        if ($direction === 'up') {
            $line->increment('ordre', 1);
        } else {
            $line->decrement('ordre', 1);
        }

        return response()->json(['ordre' => $line->fresh()->ordre]);
    }

    public function reorderJson($orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $order = Orders::findOrFail($orderId);
        abort_if($order->statu == 6 || $order->type == 2, 403);

        $request->validate([
            'order'          => 'required|array',
            'order.*.id'     => 'required|integer',
            'order.*.ordre'  => 'required|integer|min:1',
        ]);

        foreach ($request->order as $item) {
            OrderLines::where('id', $item['id'])
                ->where('orders_id', $orderId)
                ->update(['ordre' => $item['ordre']]);
        }

        return response()->json(['success' => true]);
    }

    public function priceIncreaseJson($orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $order = Orders::findOrFail($orderId);
        abort_if($order->statu == 6 || $order->type == 2, 403);

        $request->validate(['amount' => 'required|numeric|gt:0']);

        // Plafond d'encours : hausse de chaque ligne (prix + montant, remise et TVA appliquées).
        $amount = (float) $request->amount;
        $added = OrderLines::where('orders_id', $orderId)->get(['qty', 'discount', 'accounting_vats_id'])
            ->sum(fn ($l) => self::lineTtc($l->qty, $amount, $l->discount, $l->accounting_vats_id));
        [$creditCheck, $creditRefusal] = $this->creditGuardForLines($request, $order, $added);
        if ($creditRefusal) {
            return $creditRefusal;
        }

        $count = OrderLines::where('orders_id', $orderId)->increment('selling_price', $amount);
        app(CreditLimitGuard::class)->recordOverride($creditCheck, $order, $order->companies_id);

        return response()->json(['updated' => $count]);
    }

    /**
     * Même remise (%) sur toutes les lignes article de la commande ; elle remplace celle de
     * chaque ligne. Une ligne déjà facturée, même en partie, n'est pas touchée : les
     * factures et avoirs anciens relisent la remise de la ligne de commande.
     */
    public function discountAllJson($orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);
        $order = Orders::findOrFail($orderId);
        abort_if($order->statu == 6 || $order->type == 2, 403);

        $discount = (float) $request->validate(['discount' => 'required|numeric|min:0|max:100'])['discount'];

        $lines   = OrderLines::where('orders_id', $orderId)->articles()->get();
        $targets = $lines->filter(fn (OrderLines $l) => (float) $l->invoiced_qty <= 0);

        // Plafond d'encours : seule la hausse (remise réduite) est contrôlée.
        $added = $targets->sum(fn (OrderLines $l) =>
            self::lineTtc($l->qty, $l->selling_price, $discount, $l->accounting_vats_id)
            - self::lineTtc($l->qty, $l->selling_price, $l->discount, $l->accounting_vats_id));
        [$creditCheck, $creditRefusal] = $this->creditGuardForLines($request, $order, $added);
        if ($creditRefusal) {
            return $creditRefusal;
        }

        DB::transaction(fn () => $targets->each(fn (OrderLines $l) => $l->update(['discount' => $discount])));
        app(CreditLimitGuard::class)->recordOverride($creditCheck, $order, $order->companies_id);

        return response()->json([
            'updated' => $targets->count(),
            'skipped' => $lines->count() - $targets->count(),
        ]);
    }

    /**
     * Plafond d'encours à l'ajout ou à la hausse de lignes d'une commande existante :
     * sans ce contrôle, une commande créée vide (contrôlée à 0) puis remplie
     * échappait au plafond. Commande client seulement ; une baisse ne contrôle rien.
     *
     * @return array{0: \App\Services\Receivables\CreditCheck, 1: ?\Illuminate\Http\JsonResponse}
     */
    private function creditGuardForLines(Request $request, Orders $order, float $additional): array
    {
        $guard = app(CreditLimitGuard::class);
        $check = $guard->check(
            (int) $order->type === 1 && $additional > 0.005 ? (int) $order->companies_id : null,
            max(0.0, $additional)
        );

        return [$check, $guard->guardJson($request, $check)];
    }

    /** Montant TTC d'une ligne : qté × prix × (1 − remise) × (1 + TVA). */
    private static function lineTtc($qty, $price, $discount, $vatId): float
    {
        $rate = $vatId ? (float) AccountingVat::whereKey($vatId)->value('rate') : 0.0;

        return (float) $qty * (float) $price * (1 - (float) $discount / 100) * (1 + $rate / 100);
    }

    public function detailEdit($idOrder, $id)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::with(['OrderLineDetails', 'Product'])
            ->where('id', $id)
            ->where('orders_id', $idOrder)
            ->firstOrFail();

        $factory = app('Factory');

        return view('workflow.order-line-detail-edit', compact('line', 'idOrder', 'factory'));
    }

    public function tasksForLineJson(int $orderId, int $id)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $locale   = config('app.locale');

        $rows = Task::with('service:id,label,color,picture,hourly_rate')
            ->where('order_lines_id', $id)
            ->orderBy('ordre')
            ->get();

        return response()->json(LineTasksSummary::build($rows, $line->qty, $currency, $locale) + [
            'use_calculated_price' => (bool) $line->use_calculated_price,
            'task_url'             => route('task.manage', ['id_type' => 'order_lines_id', 'id_page' => $orderId, 'id_line' => $id]),
        ]);
    }

    /**
     * PATCH — active ou désactive le prix calculé (OrderLineCalculatedPrice) :
     * activation figée hors préparation sauf permission + motif, désactivation
     * qui enregistre d'abord le prix calculé du moment.
     */
    public function toggleCalculatedPriceJson(int $orderId, int $id, Request $request, OrderLineCalculatedPrice $calculatedPrice)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        try {
            $line = $request->boolean('enable')
                ? $calculatedPrice->enable($line, Auth::user(), is_scalar($request->input('reason')) ? (string) $request->input('reason') : null)
                : $calculatedPrice->disable($line, Auth::user());
        } catch (OrderLineCalculatedPriceException $e) {
            return response()->json([
                'message'         => $e->getMessage(),
                'reason_required' => $e->reasonRequired(),
            ], $e->status());
        }

        $line->load(['Unit:id,label,code', 'VAT:id,label,rate', 'Product:id,code,label', 'OrderLineDetails:id,order_lines_id,picture']);
        $line->loadCount(['Task', 'SubAssembly']);
        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        return response()->json(['line' => $this->formatLineJson($line, $currency, config('app.locale'))]);
    }

    /**
     * POST — annule le reste non livré de la ligne (OrderLineCancellation), motif obligatoire.
     */
    public function cancelLineJson(int $orderId, int $id, Request $request, OrderLineCancellation $cancellation)
    {
        abort_unless(auth()->check(), 403);
        $line = OrderLines::where('id', $id)->where('orders_id', $orderId)->firstOrFail();

        try {
            $line = $cancellation->cancel($line, Auth::user(), is_scalar($request->input('reason')) ? (string) $request->input('reason') : null);
        } catch (OrderLineCancellationException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status());
        }

        $line->load(['Unit:id,label,code', 'VAT:id,label,rate', 'Product:id,code,label', 'OrderLineDetails:id,order_lines_id,picture']);
        $line->loadCount(['Task', 'SubAssembly']);
        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';

        return response()->json(['line' => $this->formatLineJson($line, $currency, config('app.locale'))]);
    }

    private function formatLineJson(OrderLines $l, string $currency, string $locale): array
    {
        $rawPrice       = (float) ($l->getRawOriginal('selling_price') ?? 0);
        $effectivePrice = (float) $l->selling_price;

        return [
            'id'                   => $l->id,
            'orders_id'            => $l->orders_id,
            'ordre'                => $l->ordre,
            'code'                 => $l->code,
            'ind'                  => $l->ind,
            'product_id'           => $l->product_id,
            'product_code'         => $l->Product?->code,
            'product_url'          => $l->product_id ? route('products.show', ['id' => $l->product_id]) : null,
            'product_drawing_file' => $l->Product?->drawing_file,
            'label'                => $l->label,
            'equipment_tag'        => $l->equipment_tag,
            'qty'                  => $l->qty,
            'delivered_qty'           => $l->delivered_qty,
            'delivered_remaining_qty' => $l->delivered_remaining_qty,
            'invoiced_qty'            => $l->invoiced_qty,
            'invoiced_remaining_qty'  => $l->invoiced_remaining_qty,
            'methods_units_id'     => $l->methods_units_id,
            'unit_label'           => $l->Unit?->label,
            'unit_code'            => $l->Unit?->code,
            'selling_price'        => $rawPrice,
            'effective_price'      => $effectivePrice,
            'use_calculated_price' => (bool) $l->use_calculated_price,
            'calculated_price'     => $l->order
                ? app(OrderLineCalculatedPrice::class)->state($l, $l->order, Auth::user())
                : null,
            'formatted_price'      => Number::currency($effectivePrice, $currency, $locale),
            'discount'             => $l->discount,
            'accounting_vats_id'   => $l->accounting_vats_id,
            'vat_label'            => $l->VAT?->label,
            'delivery_date'        => $l->delivery_date,
            'promised_delivery_date' => $l->promised_delivery_date,
            'tasks_status'         => $l->tasks_status,
            'delivery_status'      => $l->delivery_status,
            'invoice_status'       => $l->invoice_status,
            'task_count'           => $l->task_count,
            'sub_assembly_count'   => $l->sub_assembly_count,
            'sub_assembly_total'   => $l->sub_assembly_total ?? 0,
            'sub_assembly_depth'   => $l->sub_assembly_depth ?? 0,
            'detail_id'            => $l->OrderLineDetails?->id,
            'picture'              => $l->OrderLineDetails?->picture,
            'plan_file'            => $l->OrderLineDetails?->picture ? null : LineThumbnailFile::forLine($l),
            'task_url'           => route('task.manage', ['id_type' => 'order_lines_id', 'id_page' => $l->orders_id, 'id_line' => $l->id]),
            'release'              => $this->releasePayload($l),
            'dossier'              => $this->dossierPayload($l),
            'detail_url'           => route('orders.lines.detail.edit', ['idOrder' => $l->orders_id, 'id' => $l->id]),
            'delivery_lines'       => ($l->relationLoaded('DeliveryLines') ? $l->DeliveryLines : collect())->map(fn ($dl) => [
                'id'           => $dl->id,
                'qty'          => $dl->qty,
                'delivery_code'=> $dl->delivery?->code,
                'delivery_url' => $dl->deliverys_id ? route('deliverys.show', ['id' => $dl->deliverys_id]) : null,
            ]),
            'invoice_lines'        => ($l->relationLoaded('InvoiceLines') ? $l->InvoiceLines : collect())->map(fn ($il) => [
                'id'          => $il->id,
                'qty'         => $il->qty,
                'invoice_code'=> $il->invoice?->code,
                'invoice_url' => $il->invoices_id ? route('invoices.show', ['id' => $il->invoices_id]) : null,
            ]),
            'line_type'            => $l->line_type ?? 'article',
            // Ligne issue d'un configurateur externe : libellé de la pastille, null sinon.
            'configured'           => \App\Models\Integrations\ExternalConfigurator::labelFor($l->external_configurator_id),
            'ai_proposed'          => $l->ai_proposed_at !== null,
            'hide_on_pdf'          => (bool) $l->hide_on_pdf,
            'pdf_package'          => (int) $l->pdf_package,
            'cancellation'         => [
                'cancelled'  => $l->isCancelled(),
                'at'         => $l->cancelled_at?->format('d/m/Y H:i'),
                'reason'     => $l->cancel_reason,
                'qty'        => $l->cancelled_qty !== null ? (float) $l->cancelled_qty : null,
                'can_cancel' => app(OrderLineCancellation::class)->refusal($l) === null,
            ],
        ];
    }

    private function buildDetailDataFromProduct(Products $product): array
    {
        return array_filter([
            'material'           => $product->material,
            'thickness'          => $product->thickness,
            'finishing'          => $product->finishing,
            'weight'             => $product->weight,
            'bend_count'         => $product->bend_count,
            'x_size'             => $product->x_size,
            'y_size'             => $product->y_size,
            'z_size'             => $product->z_size,
            'x_oversize'         => $product->x_oversize,
            'y_oversize'         => $product->y_oversize,
            'z_oversize'         => $product->z_oversize,
            'diameter'           => $product->diameter,
            'diameter_oversize'  => $product->diameter_oversize,
            'cad_file_path'      => $product->cad_file_path,
            'cam_file_path'      => $product->cam_file_path,
        ], fn ($v) => $v !== null && $v !== '');
    }

    // -------------------------------------------------------------------------
    // Bulk actions
    // -------------------------------------------------------------------------

    public function storeDeliveryJson(int $orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);

        $request->validate([
            'line_ids'            => 'required|array|min:1',
            'line_ids.*'          => 'integer',
            'remove_from_stock'   => 'boolean',
            'create_serial_number'=> 'boolean',
        ]);

        $order = Orders::findOrFail($orderId);
        abort_if($order->statu == 6, 422, __('general_content.order_canceled_no_document_trans_key'));

        // Une pièce en attente de la décision du client sur une dérogation ne part pas.
        if ($refusal = app(DerogationDeliveryGuard::class)->refusal($request->input('line_ids'))) {
            return response()->json(['error' => $refusal], 422);
        }

        // Dossier de fin de fabrication exigé et pas encore validé : la pièce ne part pas.
        $dossierGate = app(ManufacturingDossierGate::class);
        if ($refusal = $dossierGate->jsonRefusal($dossierGate->blockingLines($this->linesOfOrder($orderId, $request->input('line_ids'))))) {
            return $refusal;
        }

        // Le BL n'ajoute rien à l'encours (déjà compté dans la commande).
        $creditGuard = app(CreditLimitGuard::class);
        $creditCheck = $creditGuard->check($order->companies_id);
        if ($refusal = $creditGuard->guardJson($request, $creditCheck)) {
            return $refusal;
        }

        $lineIds           = $request->input('line_ids');
        $removeFromStock   = (bool) $request->input('remove_from_stock', false);
        $createSerialNumber= (bool) $request->input('create_serial_number', false);

        $generator           = app(DocumentCodeGenerator::class);
        $deliveryService     = app(DeliveryService::class);
        $deliveryLineService = app(DeliveryLineService::class);
        $serialService       = app(SerialNumberService::class);

        // Lignes relues sous verrou : un double envoi ne livre pas deux fois. Le BL et son
        // numéro ne sont créés que s'il reste quelque chose à livrer.
        $delivery = DB::transaction(function () use ($order, $orderId, $lineIds, $createSerialNumber, $generator, $deliveryService, $deliveryLineService, $serialService) {
            $lines = $this->lockOrderLines($orderId, $lineIds)
                ->filter(fn (OrderLines $line) => $line->delivered_remaining_qty > 0);
            if ($lines->isEmpty()) {
                return null;
            }

            $lastDelivery = Deliverys::orderBy('id', 'desc')->first();
            $deliveryId   = $lastDelivery ? $lastDelivery->id : 0;
            $deliveryCode = $generator->generateDocumentCode('delivery', $deliveryId);

            $delivery = $deliveryService->createDelivery(
                $deliveryCode,
                $order->label,
                $order->companies_id,
                $order->companies_addresses_id,
                $order->companies_contacts_id,
                Auth::id(),
                $order->customer_reference
            );

            $ordre = 10;
            foreach ($lines as $line) {
                $deliveryLineService->createDeliveryLine($delivery, $line->id, $ordre, $line->delivered_remaining_qty);

                if ($createSerialNumber) {
                    for ($i = 0; $i < $line->delivered_remaining_qty; $i++) {
                        $serialService->createSerialNumber($line->product_id, $line->id, 2);
                    }
                }

                $line->delivered_qty             += $line->delivered_remaining_qty;
                $line->delivered_remaining_qty    = 0;
                $line->delivery_status            = 3;
                $line->save();
                DB::afterCommit(fn () => event(new OrderLineUpdated($line)));

                $ordre += 10;
            }

            return $delivery;
        });

        if (! $delivery) {
            return response()->json(['error' => 'Toutes les lignes sélectionnées sont déjà entièrement livrées.'], 422);
        }
        $creditGuard->recordOverride($creditCheck, $delivery, $order->companies_id);

        return response()->json([
            'redirect' => route('deliverys.show', ['id' => $delivery->id]),
        ]);
    }

    public function storeInvoiceJson(int $orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);

        $request->validate([
            'line_ids'            => 'required|array|min:1',
            'line_ids.*'          => 'integer',
            'remove_from_stock'   => 'boolean',
            'create_serial_number'=> 'boolean',
        ]);

        $order = Orders::findOrFail($orderId);
        abort_if($order->statu == 6, 422, __('general_content.order_canceled_no_document_trans_key'));

        // Dossier de fin de fabrication exigé et pas encore validé : ni facture ni BL
        // automatique. Contrôlé avant toute création, rien n'est à défaire.
        $dossierGate = app(ManufacturingDossierGate::class);
        if ($refusal = $dossierGate->jsonRefusal($dossierGate->blockingLines($this->linesOfOrder($orderId, $request->input('line_ids'))))) {
            return $refusal;
        }

        $lineIds           = $request->input('line_ids');
        $removeFromStock   = (bool) $request->input('remove_from_stock', false);
        $createSerialNumber= (bool) $request->input('create_serial_number', false);

        $generator          = app(DocumentCodeGenerator::class);
        $invoiceService     = app(InvoiceService::class);
        $invoiceLineService = app(InvoiceLineService::class);
        $deliveryService    = app(DeliveryService::class);
        $deliveryLineService= app(DeliveryLineService::class);
        $serialService      = app(SerialNumberService::class);

        $invoiceRecipient = CompanyDocumentDefault::resolveFor(
            $order->companies_id,
            'invoice',
            $order->companies_addresses_id,
            $order->companies_contacts_id
        );

        // Lignes relues sous verrou : un double envoi ne facture pas deux fois. Facture et
        // BL ne sont créés (et leur numéro pris) que s'ils ont des lignes : plus de
        // document créé puis supprimé, qui laissait un trou dans la numérotation.
        $invoice = DB::transaction(function () use ($order, $orderId, $lineIds, $createSerialNumber, $invoiceRecipient, $generator, $invoiceService, $invoiceLineService, $deliveryService, $deliveryLineService, $serialService) {
            $lines = $this->lockOrderLines($orderId, $lineIds)
                ->filter(fn (OrderLines $line) => $line->invoiced_remaining_qty > 0);
            if ($lines->isEmpty()) {
                return null;
            }

            // Facture
            $lastInvoice = Invoices::orderBy('id', 'desc')->first();
            $invoiceId   = $lastInvoice ? $lastInvoice->id : 0;
            $invoiceCode = $generator->generateDocumentCode('invoice', $invoiceId);

            $invoice = $invoiceService->createInvoice(
                $invoiceCode,
                $order->label,
                $order->companies_id,
                $invoiceRecipient['address_id'],
                $invoiceRecipient['contact_id'],
                Auth::id(),
                $order->customer_reference,
                $order->accounting_payment_conditions_id
            );

            // BL généré automatiquement (règle métier : facturer depuis la commande = livrer),
            // seulement si une ligne reste à livrer.
            $delivery = null;
            if ($lines->contains(fn (OrderLines $line) => $line->delivered_remaining_qty > 0)) {
                $lastDelivery = Deliverys::orderBy('id', 'desc')->first();
                $deliveryId   = $lastDelivery ? $lastDelivery->id : 0;
                $deliveryCode = $generator->generateDocumentCode('delivery', $deliveryId);

                $delivery = $deliveryService->createDelivery(
                    $deliveryCode,
                    $order->label,
                    $order->companies_id,
                    $order->companies_addresses_id,
                    $order->companies_contacts_id,
                    Auth::id(),
                    $order->customer_reference
                );
            }

            $ordre = 10;
            foreach ($lines as $line) {
                // Génère la ligne de BL pour la quantité restant à livrer (le cas échéant)
                $deliveryLineId = null;
                if ($line->delivered_remaining_qty > 0) {
                    $deliveryLine   = $deliveryLineService->createDeliveryLine($delivery, $line->id, $ordre, $line->delivered_remaining_qty);
                    $deliveryLineId = $deliveryLine->id;

                    // La ligne de BL est facturée immédiatement : on la marque comme telle
                    // (sinon elle réapparaîtrait dans les lignes « à facturer »).
                    $deliveryLine->invoice_status = 4;
                    $deliveryLine->save();
                    DB::afterCommit(fn () => event(new DeliveryLineUpdated($deliveryLine)));

                    if ($createSerialNumber) {
                        for ($i = 0; $i < $line->delivered_remaining_qty; $i++) {
                            $serialService->createSerialNumber($line->product_id, $line->id, 2);
                        }
                    }

                    $line->delivered_qty          += $line->delivered_remaining_qty;
                    $line->delivered_remaining_qty = 0;
                    $line->delivery_status         = 3;
                }

                // Ligne de facture, rattachée à la ligne de BL générée
                $invoiceLineService->createInvoiceLine($invoice, $line->id, $deliveryLineId, $ordre, $line->invoiced_remaining_qty, $line->accounting_vats_id);

                $line->invoiced_qty          += $line->invoiced_remaining_qty;
                $line->invoiced_remaining_qty = 0;
                $line->invoice_status         = 3;
                $line->save();
                DB::afterCommit(fn () => event(new OrderLineUpdated($line)));

                $ordre += 10;
            }

            // Acomptes payés de la commande : déduits au prorata.
            app(DownPayments::class)->applyToInvoice($invoice);

            return $invoice;
        });

        if (! $invoice) {
            return response()->json(['error' => 'Toutes les lignes sélectionnées sont déjà entièrement facturées.'], 422);
        }

        return response()->json([
            'redirect' => route('invoices.show', ['id' => $invoice->id]),
        ]);
    }

    public function createProductsFromLinesJson(int $orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);

        $request->validate([
            'line_ids'   => 'required|array|min:1',
            'line_ids.*' => 'integer',
        ]);

        $lineIds = $request->input('line_ids');

        $service = MethodsServices::where('type', 8)->first();
        $family  = $service ? MethodsFamilies::where('methods_services_id', $service->id)->first() : null;

        if (! $service || ! $family) {
            return response()->json(['error' => 'Service composant (type 8) ou famille introuvable.'], 422);
        }

        $created = [];
        $skipped = [];
        foreach ($lineIds as $lineId) {
            $line = OrderLines::with(['OrderLineDetails', 'Task', 'SubAssembly'])
                ->where('id', $lineId)
                ->where('orders_id', $orderId)
                ->first();

            if (! $line || ! $line->code || ! $line->label) continue;

            if (Products::where('code', $line->code)->exists()) {
                $skipped[] = ['line_id' => $line->id, 'code' => $line->code, 'label' => $line->label];
                continue;
            }

            $product = Products::create([
                'code'                => $line->code,
                'ind'                 => $line->ind,
                'label'               => $line->label,
                'methods_services_id' => $service->id,
                'methods_families_id' => $family->id,
                'purchased'           => 2,
                'purchased_price'     => 1,
                'sold'                => 1,
                'selling_price'       => $line->selling_price,
                'methods_units_id'    => $line->methods_units_id,
                'tracability_type'    => 1,
            ]);

            $detail = $line->OrderLineDetails;
            if ($detail) {
                $product->material          = $detail->material;
                $product->thickness         = $detail->thickness;
                $product->finishing         = $detail->finishing;
                $product->weight            = $detail->weight;
                $product->bend_count        = $detail->bend_count;
                $product->x_size            = $detail->x_size;
                $product->y_size            = $detail->y_size;
                $product->z_size            = $detail->z_size;
                $product->x_oversize        = $detail->x_oversize;
                $product->y_oversize        = $detail->y_oversize;
                $product->z_oversize        = $detail->z_oversize;
                $product->diameter          = $detail->diameter;
                $product->diameter_oversize = $detail->diameter_oversize;
                $product->cad_file_path     = $detail->cad_file_path;
                $product->cam_file_path     = $detail->cam_file_path;
                $product->save();
            }

            app(BillOfMaterialsCopier::class)
                ->copy('order_lines_id', $line->id, 'products_id', $product->id, '5');

            $line->product_id = $product->id;
            $line->save();

            $created[] = [
                'line_id'     => $line->id,
                'product_id'  => $product->id,
                'product_url' => route('products.show', ['id' => $product->id]),
            ];
        }

        return response()->json(['created' => $created, 'skipped' => $skipped]);
    }

    public function linkProductsToLinesJson(int $orderId, Request $request)
    {
        abort_unless(auth()->check(), 403);

        $request->validate([
            'line_ids'     => 'required|array|min:1',
            'line_ids.*'   => 'integer',
            'update_price' => 'boolean',
        ]);

        $updatePrice = (bool) $request->input('update_price', false);

        $lines = OrderLines::where('orders_id', $orderId)
            ->whereIn('id', $request->input('line_ids'))
            ->whereNull('product_id')
            ->whereNotNull('code')
            ->where('code', '!=', '')
            ->get();

        $codes = $lines->pluck('code')->unique()->all();
        $products = Products::whereIn('code', $codes)->get()->keyBy('code');

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $locale   = config('app.locale', 'fr');

        $linked    = [];
        $notFound  = [];
        foreach ($lines as $line) {
            $product = $products->get($line->code);
            if (! $product) {
                $notFound[] = ['line_id' => $line->id, 'code' => $line->code];
                continue;
            }
            $line->product_id = $product->id;
            if ($updatePrice) {
                $line->selling_price = $product->selling_price;
            }
            $line->save();

            $linked[] = [
                'line_id'         => $line->id,
                'product_id'      => $product->id,
                'product_code'    => $product->code,
                'product_url'     => route('products.show', ['id' => $product->id]),
                'selling_price'   => (float) $line->getRawOriginal('selling_price'),
                'formatted_price' => Number::currency((float) $line->selling_price, $currency, $locale),
                'price_updated'   => $updatePrice,
            ];
        }

        return response()->json(['linked' => $linked, 'not_found' => $notFound]);
    }

    // -------------------------------------------------------------------------
    // CAD import — .sym, .drg, .bvc, .lxds, .geo, .dxf, .step, .svg and .pdf dropped on the lines table
    // -------------------------------------------------------------------------

    public function importCadJson(Request $request, int $orderId, CadImportService $cad)
    {
        abort_unless(auth()->check(), 403);

        if (! $cad->isEnabled()) {
            return response()->json(['error' => 'Import CAO désactivé'], 403);
        }

        $order = Orders::findOrFail($orderId);
        abort_if($order->statu == 6 || $order->type == 2, 403);

        $request->validate([
            'files'   => 'required|array|min:1',
            'files.*' => ['required', 'file', 'max:' . (int) config('files.max_size')],
        ]);

        $defaultVat  = AccountingVat::getDefault();
        $defaultUnit = MethodsUnits::getDefault();

        if (! $defaultVat || ! $defaultUnit) {
            return response()->json(['error' => 'Aucune TVA ou unité par défaut configurée'], 422);
        }

        $factory  = app('Factory');
        $currency = $factory->curency ?? 'EUR';
        $locale   = config('app.locale');

        $nextOrdre    = (OrderLines::where('orders_id', $orderId)->max('ordre') ?? 0) + 1;
        $createdLines = [];
        $errors       = [];

        foreach ($request->file('files') as $file) {
            try {
                // A nest (.drg, .bvc, .lxds) gives one line per part, all or none.
                $parts = $cad->parse($file);

                $internalDelay = $order->validity_date
                    ? Carbon::parse($order->validity_date)
                        ->subDays((int) ($factory->add_delivery_delay_order ?? 0))
                        ->format('Y-m-d')
                    : null;

                $lines = DB::transaction(function () use ($order, $orderId, &$nextOrdre, $parts, $defaultUnit, $defaultVat, $internalDelay, $file, $cad) {
                    $lines = [];

                    foreach ($parts as $data) {
                        $line = OrderLines::create([
                            'orders_id'                 => $orderId,
                            'ordre'                     => $nextOrdre++,
                            'code'                      => $data['code'],
                            'label'                     => $data['label'],
                            'qty'                       => $data['qty'],
                            'delivered_remaining_qty'   => $data['qty'],
                            'invoiced_remaining_qty'    => $data['qty'],
                            'methods_units_id'          => $defaultUnit->id,
                            'selling_price'             => 0,
                            'discount'                  => 0,
                            'accounting_vats_id'        => $defaultVat->id,
                            'delivery_date'             => $order->validity_date,
                            'internal_delay'            => $internalDelay,
                        ]);

                        OrderLineDetails::create([
                            'order_lines_id'      => $line->id,
                            'material'            => $data['material'],
                            'thickness'           => $data['thickness'],
                            'x_size'              => $data['x_size'],
                            'y_size'              => $data['y_size'],
                            'weight'              => $data['weight'],
                            'cad_file'            => $data['cad_file'],
                            'picture'             => $data['picture'],
                            'custom_requirements' => ! empty($data['extra']) ? $data['extra'] : null,
                        ]);

                        // Keep the source drawing on the line, in the GED.
                        $cad->attachToGed($file, $line, $data);

                        $lines[] = $line;
                    }

                    return $lines;
                });

                foreach ($lines as $line) {
                    $line->load(['Unit:id,label,code', 'VAT:id,label,rate', 'Product:id,code,label,drawing_file', 'OrderLineDetails:id,order_lines_id,picture']);
                    $line->loadCount(['Task', 'SubAssembly']);

                    $createdLines[] = $this->formatLineJson($line, $currency, $locale);
                }
            } catch (\Throwable $e) {
                $errors[] = $file->getClientOriginalName() . ' : ' . $e->getMessage();
            }
        }

        return response()->json(['lines' => $createdLines, 'errors' => $errors], 201);
    }

}

<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\Companies\Companies;
use App\Models\Products\StockLocation;
use App\Models\Products\StockLocationProducts;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseReceiptLines;
use App\Services\BatchService;
use App\Services\DocumentCodeGenerator;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use App\Services\PurchaseReceiptService;
use App\Services\Purchases\SupplierAcknowledgement;
use App\Services\Stock\ReceiptStockEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Réception fournisseur depuis l'interface atelier : choix du fournisseur, lignes
 * cochées, n° et photo du BL. Même création que l'écran « En attente de réception »
 * (PurchaseReceiptService, même droit), puis mise en stock des articles reçus.
 * Le contrôle à réception reste au bureau.
 */
class WorkshopReceiptController extends Controller
{
    /** Réceptions encore à ranger proposées sur l'accueil de l'écran (jours). */
    private const TO_STOCK_DAYS = 30;

    public function __construct(
        private PurchaseReceiptService $receipts,
        private DocumentCodeGenerator $codes,
    ) {
    }

    public function index(Request $request)
    {
        $supplierId = (int) $request->query('supplier') ?: null;
        $lines = $this->receipts->getPurchasesWaintingReceiptLines();
        $lines->load(['purchase:id,code,companies_id', 'tasks:id,label,order_lines_id', 'tasks.OrderLines:id,orders_id', 'tasks.OrderLines.order:id,code']);

        $counts = $lines->groupBy(fn ($line) => (int) $line->purchase?->companies_id)->map->count();
        $suppliers = Companies::whereIn('id', $counts->keys())->orderBy('label')->get(['id', 'code', 'label'])
            ->map(fn ($company) => ['id' => $company->id, 'code' => $company->code, 'label' => $company->label, 'lines' => $counts[$company->id]]);

        $supplier = $supplierId ? $suppliers->firstWhere('id', $supplierId) : null;

        // Réceptions récentes dont un article attend encore son emplacement (« Finir plus tard »).
        $toStock = PurchaseReceipt::with('companie:id,label')
            ->whereHas('PurchaseReceiptLines', fn ($q) => $q->whereNull('stock_location_products_id'))
            ->where('created_at', '>=', now()->subDays(self::TO_STOCK_DAYS))
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn ($receipt) => ['receipt' => $receipt, 'pending' => $this->pendingStockLines($receipt)->count()])
            ->filter(fn ($row) => $row['pending'] > 0)
            ->take(10)
            ->values();

        // Commande de chaque opération, sous-ensembles remontés
        $orderLineByTask = $supplier
            ? app(\App\Services\Planning\SubAssemblyTree::class)->orderLinesForTasks($lines->pluck('tasks'))
            : [];

        return view('workshop/workshop-receipt', [
            'toStock'   => $toStock,
            'suppliers' => $suppliers,
            'supplier'  => $supplier,
            'lines'     => $supplier
                ? $lines->filter(fn ($line) => (int) $line->purchase?->companies_id === $supplier['id'])
                    ->map(fn ($line) => [
                        'id'            => $line->id,
                        'purchase_code' => $line->purchase?->code,
                        'code'          => $line->code,
                        'label'         => $line->label,
                        'qty'           => $line->qty - $line->receipt_qty,
                        'order_code'    => $line->tasks ? ($orderLineByTask[(int) $line->tasks->id] ?? null)?->order?->code : null,
                        'task_label'    => $line->tasks?->label,
                        'delivery_date' => SupplierAcknowledgement::referenceDate($line),
                    ])->values()
                : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'companies_id'         => 'required|integer|exists:companies,id',
            'line_ids'             => 'required|array|min:1',
            'line_ids.*'           => 'integer',
            'delivery_note_number' => 'nullable|string|max:255',
            'delivery_note_file'   => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:20480',
        ], [
            'line_ids.required' => __('workshop_receipt.no_line'),
        ]);

        // Seulement des lignes encore à recevoir de ce fournisseur : la liste a pu changer depuis l'affichage.
        $lineIds = PurchaseLines::whereIn('id', $validated['line_ids'])
            ->whereColumn('receipt_qty', '<', 'qty')
            ->whereHas('purchase', fn ($q) => $q->where('companies_id', $validated['companies_id']))
            ->pluck('id');

        if ($lineIds->isEmpty()) {
            return back()->with('error', __('workshop_receipt.lines_gone'));
        }

        // Code toujours généré : l'opérateur ne le saisit pas.
        $code = $this->codes->generateDocumentCode('purchase-receipt');
        $receipt = $this->receipts->createPurchaseReceipt(
            $lineIds->mapWithKeys(fn ($id) => [$id => ['purchase_line_id' => $id]])->all(),
            [
                'code'                 => $code,
                'label'                => $code,
                'companies_id'         => $validated['companies_id'],
                'user_id'              => $request->user()->id,
                'delivery_note_number' => $validated['delivery_note_number'] ?? null,
            ]
        );

        if ($request->hasFile('delivery_note_file')) {
            $storage = app(FileStorageService::class);
            $storage->attach($storage->store($request->file('delivery_note_file')), $receipt, FileRole::SUPPLIER_DELIVERY_NOTE, true);
        }

        $message = __('workshop_receipt.created', ['code' => $receipt->code, 'count' => $lineIds->count()]);

        // Des articles à ranger : l'opérateur enchaîne sur la mise en stock.
        return $this->pendingStockLines($receipt)->isNotEmpty()
            ? redirect()->route('workshop.receipt.stock', $receipt)->with('success', $message)
            : redirect()->route('workshop.receipt')->with('success', $message);
    }

    /**
     * Mise en stock des lignes d'une réception : emplacement (ligne de stock existante
     * de l'article ou nouvel emplacement), coulée / lot fournisseur. Même écriture que le
     * tiroir « Mise en stock » de la fiche réception (ReceiptStockEntry).
     */
    public function stock(PurchaseReceipt $receipt, ReceiptStockEntry $entry)
    {
        $receipt->load([
            'companie:id,label',
            'PurchaseReceiptLines.purchaseLines.tasks.Component',
            'PurchaseReceiptLines.purchaseLines.product',
            'PurchaseReceiptLines.StockLocationProducts.StockLocation',
        ]);

        $lines = $receipt->PurchaseReceiptLines->sortBy('ordre')->values();
        $productIds = $lines->map(fn ($line) => $entry->product($line)?->id)->filter()->unique();
        $stockLines = StockLocationProducts::with('StockLocation:id,code,label')
            ->whereIn('products_id', $productIds)
            ->get()
            ->groupBy('products_id');

        return view('workshop/workshop-receipt-stock', [
            'receipt'   => $receipt,
            'locations' => StockLocation::orderBy('code')->get(['id', 'code', 'label']),
            'lines'     => $lines->map(function (PurchaseReceiptLines $line) use ($entry, $stockLines) {
                $product = $entry->product($line);

                return [
                    'id'         => $line->id,
                    'label'      => $line->purchaseLines?->label,
                    'product'    => $product ? trim($product->code . ' ' . $product->label) : null,
                    'tracked'    => $product && (int) $product->tracability_type === 2,
                    'qty'        => $entry->acceptedQty($line),
                    'stocked_in' => $line->stock_location_products_id
                        ? ($line->StockLocationProducts?->StockLocation?->label ?? $line->StockLocationProducts?->code)
                        : null,
                    'stock_lines' => $product
                        ? ($stockLines[$product->id] ?? collect())->map(fn ($slp) => [
                            'id'    => $slp->id,
                            'label' => trim(($slp->StockLocation?->code ?? '') . ' ' . ($slp->StockLocation?->label ?? '')),
                        ])->values()
                        : collect(),
                ];
            }),
        ]);
    }

    public function storeStock(Request $request, PurchaseReceipt $receipt, PurchaseReceiptLines $line, ReceiptStockEntry $entry)
    {
        abort_unless((int) $line->purchase_receipt_id === (int) $receipt->id, 404);

        $validated = $request->validate([
            'target' => ['required', 'string', 'regex:/^(slp|loc):\d+$/'],
        ] + BatchService::receiptRules());
        $lotData = collect($validated)->only(array_keys(BatchService::receiptRules()))->all();
        [$kind, $targetId] = explode(':', $validated['target']);

        $product = $entry->product($line);
        if (! $product) {
            return back()->with('error', __('workshop_receipt.stock_no_product'));
        }

        $done = DB::transaction(function () use ($line, $kind, $targetId, $product, $lotData, $receipt, $request, $entry) {
            // Verrou : un double appui ne met pas deux fois la même ligne en stock.
            $locked = PurchaseReceiptLines::whereKey($line->id)->lockForUpdate()->first();
            if ($locked->stock_location_products_id) {
                return false;
            }

            $purchaseLine = $locked->purchaseLines;
            $move = [
                'user_id'         => $request->user()->id,
                'task_id'         => $purchaseLine?->tasks_id ?: null,
                'component_price' => $purchaseLine?->selling_price,
                'typ_move'        => 3,
            ];

            if ($kind === 'slp') {
                $stockLine = StockLocationProducts::where('products_id', $product->id)->findOrFail((int) $targetId);
                $entry->intoExistingLine($locked, $stockLine->id, $move, $lotData);
            } else {
                $location = StockLocation::findOrFail((int) $targetId);
                $entry->intoNewLine($locked, [
                    'code'               => 'STOCK|' . $receipt->code . '|' . $locked->id . '|' . now()->format('Y-m-d'),
                    'user_id'            => $request->user()->id,
                    'stock_locations_id' => $location->id,
                    'products_id'        => $product->id,
                    'mini_qty'           => $locked->receipt_qty,
                ], $move, $lotData);
            }

            return true;
        });

        if (! $done) {
            return back()->with('error', __('workshop_receipt.stock_already'));
        }

        return redirect()->route('workshop.receipt.stock', $receipt)
            ->with('success', __('workshop_receipt.stocked', ['label' => $line->purchaseLines?->label]));
    }

    /** Lignes d'une réception dont l'article peut encore être mis en stock. */
    private function pendingStockLines(PurchaseReceipt $receipt)
    {
        $entry = app(ReceiptStockEntry::class);

        return $receipt->PurchaseReceiptLines()->whereNull('stock_location_products_id')->get()
            ->filter(fn ($line) => $entry->product($line) !== null);
    }
}

<?php

namespace App\Http\Controllers\Purchases;

use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use App\Events\PurchaseCreated;
use App\Traits\NextPreviousTrait;
use App\Models\Purchases\Purchases;
use App\Services\SelectDataService;
use App\Services\DocumentCodeGenerator;
use App\Http\Controllers\Controller;
use App\Services\CustomFieldService;
use App\Services\PurchaseKPIService;
use Illuminate\Support\Facades\Auth;
use App\Services\PurchaseOrderService;
use App\Models\Companies\CompaniesContacts;
use App\Services\PurchaseCalculatorService;
use App\Models\Planning\Task;
use App\Services\Purchases\PurchaseAffairLink;
use App\Services\Purchases\PurchaseOfferRevisions;
use App\Services\Purchases\PurchaseQualityClauses;
use App\Services\Purchases\SupplierQualification;
use App\Services\Purchases\SubcontractShipments;
use App\Models\Companies\SupplierQualificationOverride;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Purchases\PurchasesQuotation;
use App\Models\Purchases\PurchaseQuotationLines;
use App\Http\Requests\Purchases\StorePurchaseRequest;
use App\Http\Requests\Purchases\UpdatePurchaseRequest;

class PurchasesController extends Controller
{
    use NextPreviousTrait;

    protected $SelectDataService;
    protected $purchaseKPIService;
    protected $customFieldService;
    protected $purchaseOrderService;

    /**
     * Constructor to initialize services.
     *
     * @param SelectDataService $SelectDataService
     * @param PurchaseKPIService $purchaseKPIService
     * @param CustomFieldService $customFieldService
     * @param PurchaseOrderService $purchaseOrderService
     */
    public function __construct(
            SelectDataService $SelectDataService, 
            PurchaseKPIService $purchaseKPIService,
            CustomFieldService $customFieldService,
            PurchaseOrderService $purchaseOrderService,
        ){
        $this->SelectDataService = $SelectDataService;
        $this->purchaseKPIService = $purchaseKPIService;
        $this->customFieldService = $customFieldService;
        $this->purchaseOrderService = $purchaseOrderService;
    }

    /**
     * Display the purchase view with various data.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function purchase()
    {   
        $currentYear = Carbon::now()->format('Y');
        $factory     = app('Factory');
        $currency    = $factory->curency ?? 'EUR';
        $fiscal      = $factory->getCurrentFiscalYear();
        $data['purchasesDataRate']    = $this->purchaseKPIService->getPurchasesDataRate();
        $data['purchaseMonthlyRecap'] = $this->purchaseKPIService->getPurchaseMonthlyRecap($currentYear, $fiscal['start'], $fiscal['end']);

        $topRatedSuppliers = $this->purchaseKPIService->getTopRatedSuppliers();
        $sortedByAvgReceptionDelay = $this->purchaseKPIService->getAverageReceptionDelayBySupplier();
        $top5FastestSuppliers = $sortedByAvgReceptionDelay->take(5);
        $top5SlowestSuppliers = $sortedByAvgReceptionDelay->reverse()->take(5);

        $compositeIndicators = $this->purchaseKPIService->getSupplierCompositeIndicators();
        $suppliersToRequalify = $this->purchaseKPIService->getSuppliersToRequalify(30);

        $topProducts = $this->purchaseKPIService->getTopProducts();
        $averageAmount = Number::currency($this->purchaseKPIService->getAverageAmount(), $currency, config('app.locale'));
        $totalPurchaseLineCount = $this->purchaseKPIService->getTotalPurchaseCount();
        $totalPurchasesAmount = Number::currency($this->purchaseKPIService->getTotalPurchaseAmount(), $currency, config('app.locale'));

        $averageAmountRaw        = $this->purchaseKPIService->getAverageAmount();
        $totalPurchasesAmountRaw = $this->purchaseKPIService->getTotalPurchaseAmount();

        $reactKpi = [
            'averageAmount'         => round($averageAmountRaw, 2),
            'totalPurchasesAmount'  => round($totalPurchasesAmountRaw, 2),
            'totalPurchaseLineCount'=> $totalPurchaseLineCount,
        ];

        $reactChart = [
            'purchasesDataRate'    => $data['purchasesDataRate'],
            'purchaseMonthlyRecap' => $data['purchaseMonthlyRecap'],
            'fiscalYearStartMonth' => (int) ($factory->fiscal_year_start_month ?? 1),
        ];

        $reactTopSuppliers = $topRatedSuppliers->map(fn ($s) => [
            'label'      => $s->label,
            'avg_rating' => round((float) $s->averageRating(), 1),
        ])->values()->all();

        $reactFastestSuppliers = $top5FastestSuppliers->map(fn ($s) => [
            'supplier_name'      => $s->supplier_name,
            'avg_reception_delay'=> round((float) $s->avg_reception_delay, 1),
        ])->values()->all();

        $reactSlowestSuppliers = $top5SlowestSuppliers->map(fn ($s) => [
            'supplier_name'      => $s->supplier_name,
            'avg_reception_delay'=> round((float) $s->avg_reception_delay, 1),
        ])->values()->all();

        $reactCompositeIndicators = $compositeIndicators->map(fn ($s) => [
            'label'           => $s->label,
            'composite_score' => $s->composite_score,
            'next_review_at'  => optional(optional($s->latest_review)->next_review_at)->format('d/m/Y'),
        ])->values()->all();

        $onTime = $this->purchaseKPIService->getSupplierOnTimeDelivery();
        $reactOnTimeDelivery = [
            'global'    => $onTime['global'],
            'suppliers' => $onTime['suppliers']->all(),
        ];

        $reactSuppliersToRequalify = $suppliersToRequalify->map(fn ($s) => [
            'label'            => $s->label,
            'evaluation_status'=> $s->evaluation_status,
            'composite_score'  => $s->composite_score,
            'next_review_at'   => optional($s->next_review_at)->format('d/m/Y'),
        ])->values()->all();

        $reactEndpoints = [
            'list'         => route('purchases.json.list'),
            'store'        => route('purchases.json.store'),
            'selectData'   => route('purchases.json.select-data'),
            'addresses'    => route('purchases.json.addresses', ['companyId' => '__ID__']),
            'contacts'     => route('purchases.json.contacts',  ['companyId' => '__ID__']),
            'storeAddress' => route('purchases.json.address.store'),
            'storeContact' => route('purchases.json.contact.store'),
        ];

        $reactTrans = [
            'dashboard'              => __('general_content.dashboard_trans_key'),
            'purchases_list'         => __('general_content.purchase_list_trans_key'),
            'in_progress'            => __('general_content.in_progress_trans_key'),
            'ordered'                => __('general_content.ordered_trans_key'),
            'partly_received'        => __('general_content.partly_received_trans_key'),
            'received'               => __('general_content.rceived_trans_key'),
            'canceled'               => __('general_content.canceled_trans_key'),
            'average_purchase_price' => __('general_content.average_purchase_price_trans_key'),
            'total_price'            => __('general_content.total_price_trans_key'),
            'lines_count'            => __('general_content.lines_count_trans_key'),
            'top_rated_supplier'     => __('general_content.top_rated_supplier_trans_key'),
            'suppliers_fastest'      => __('general_content.suppliers_shortest_times_trans_key'),
            'suppliers_slowest'      => __('general_content.suppliers_longest_times_trans_key'),
            'supplier'               => __('general_content.supplier_trans_key'),
            'delivery_time'          => __('general_content.delevery_time_trans_key'),
            'purchases_by_status'    => __('general_content.statistiques_trans_key'),
            'monthly_recap'          => __('general_content.monthly_recap_report_trans_key'),
            'new_purchase'           => __('general_content.new_purchase_document_trans_key'),
            'search'                 => __('general_content.search_trans_key'),
            'code'                   => 'Code',
            'label'                  => __('general_content.label_trans_key'),
            'company'                => __('general_content.name_company_trans_key'),
            'contact'                => __('general_content.contact_trans_key'),
            'address'                => __('general_content.new_address_trans_key'),
            'status'                 => __('general_content.status_trans_key'),
            'lines'                  => __('general_content.purchase_lines_trans_key'),
            'created_at'             => __('general_content.created_at_trans_key'),
            'total_amount'           => __('general_content.total_trans_key'),
            'assignee'               => __('general_content.user_management_trans_key'),
            'comment'                => __('general_content.comment_trans_key'),
            'page'                   => 'Page',
            'purchases'              => __('general_content.purchase_list_trans_key'),
            'ordre'                  => __('general_content.ordre_trans_key'),
            'adress_label'           => __('general_content.adress_name_trans_key'),
            'adress'                 => __('general_content.adress_trans_key'),
            'postal_code'            => __('general_content.postal_code_trans_key'),
            'city'                   => __('general_content.city_trans_key'),
            'country'                => __('general_content.country_trans_key'),
            'phone'                  => __('general_content.phone_trans_key'),
            'email'                  => __('general_content.email_trans_key'),
            'civility'               => __('general_content.civility_trans_key'),
            'first_name'             => __('general_content.first_name_trans_key'),
            'name'                   => __('general_content.name_trans_key'),
            'function'               => __('general_content.function_trans_key'),
            'mobile'                 => __('general_content.mobile_phone_trans_key'),
            'new_address'            => __('general_content.new_address_trans_key'),
            'new_contact'            => __('general_content.new_companie_trans_key'),
            'save'                   => __('general_content.save_trans_key'),
            'saving'                 => __('general_content.saving_trans_key'),
            'cancel'                 => __('general_content.cancel_trans_key'),
            'no_results'             => __('general_content.no_results_trans_key'),
            'total'                  => __('general_content.total_trans_key'),
            'jan' => 'Janvier',  'feb' => 'Février',   'mar' => 'Mars',
            'apr' => 'Avril',    'may' => 'Mai',         'jun' => 'Juin',
            'jul' => 'Juillet',  'aug' => 'Août',        'sep' => 'Septembre',
            'oct' => 'Octobre',  'nov' => 'Novembre',   'dec' => 'Décembre',
            'purchase_forecast'  => 'Achats (année)',
            'purchase_last_year' => 'Achats (année préc.)',
            'currency'           => $currency,
            'locale'             => str_replace('_', '-', config('app.locale')),
            'composite_score'       => 'Score composite',
            'next_review_at'        => 'Prochaine révision',
            'evaluation_status'     => 'Statut',
            'suppliers_to_requalify'=> trans('general_content.suppliers_to_requalify_trans_key') !== 'general_content.suppliers_to_requalify_trans_key'
                ? __('general_content.suppliers_to_requalify_trans_key') : 'Fournisseurs à requalifier',
            'composite_indicators'  => trans('general_content.supplier_composite_indicator_trans_key') !== 'general_content.supplier_composite_indicator_trans_key'
                ? __('general_content.supplier_composite_indicator_trans_key') : 'Indicateurs composites fournisseurs',
            'most_purchased_products' => __('general_content.most_purchased_products_trans_key'),
            'product'               => __('general_content.product_trans_key'),
            'qty_total'             => __('general_content.qty_total_trans_key'),
            'on_time_title'         => __('supplier_rating.on_time.title', ['months' => $onTime['global']['window_months']]),
            'on_time_global'        => __('supplier_rating.on_time.global'),
            'on_time_rate'          => __('supplier_rating.on_time.rate'),
            'on_time_lines'         => __('supplier_rating.on_time.lines'),
            'on_time_detail'        => __('supplier_rating.on_time.detail'),
            'on_time_undated'       => __('supplier_rating.on_time.undated'),
            'on_time_tolerance'     => __('supplier_rating.on_time.tolerance', ['days' => $onTime['global']['tolerance_days']]),
            'on_time_rule'          => __('supplier_rating.on_time.rule'),
            'on_time_none'          => __('supplier_rating.on_time.none'),
            'on_time_worst'         => __('supplier_rating.on_time.worst'),
        ];

        $reactTopProducts = $topProducts->map(fn ($p) => [
            'label'          => $p->label,
            'total_quantity' => $p->total_quantity,
        ])->values()->all();

        return view('purchases/purchases-index', compact(
            'reactKpi', 'reactChart', 'reactTopSuppliers', 'reactFastestSuppliers',
            'reactSlowestSuppliers', 'reactCompositeIndicators', 'reactSuppliersToRequalify',
            'reactEndpoints', 'reactTrans', 'reactTopProducts', 'reactOnTimeDelivery'
        ));
    }

    /**
     * Display a specific purchase.
     *
     * @param Purchases $id
     * @return \Illuminate\Contracts\View\View
     */
    public function showPurchase(Purchases $id)
    {   
        $CompanieSelect = $this->SelectDataService->getSupplier();
        $AddressSelect = $this->SelectDataService->getAddress($id->companies_id);
        $ContactSelect = $this->SelectDataService->getContact($id->companies_id);
        $PurchaseCalculatorService = new PurchaseCalculatorService($id);
        $totalPrice = $PurchaseCalculatorService->getTotalPrice();
        $subPrice = $PurchaseCalculatorService->getSubTotal();
        $vatPrice = $PurchaseCalculatorService->getVatTotal();
        list($previousUrl, $nextUrl) = $this->getNextPrevious(new Purchases(), $id->id);
        $CustomFields = $this->customFieldService->getCustomFieldsWithValues('purchase', $id->id);

        return view('purchases/purchases-show', [
            'Purchase' => $id,
            'CompanieSelect' => $CompanieSelect,
            'AddressSelect' => $AddressSelect,
            'ContactSelect' => $ContactSelect,
            'totalPrices' => $totalPrice,
            'subPrice' => $subPrice,
            'vatPrice' => $vatPrice,
            'previousUrl' =>  $previousUrl,
            'nextUrl' =>  $nextUrl,
            'CustomFields' => $CustomFields,
            'qualityClauses' => app(PurchaseQualityClauses::class)->forOrder($id),
            'supplierQualification' => $this->supplierQualificationCard($id),
            'subcontracting' => app(SubcontractShipments::class)->purchaseCard($id),
            'affairLink' => [
                'value'   => app(PurchaseAffairLink::class)->value($id),
                'current' => app(PurchaseAffairLink::class)->describe($id),
                'options' => app(PurchaseAffairLink::class)->options($id),
            ],
        ]);
    }

    /**
     * Badge de qualification du fournisseur et passe-droits de la commande
     * (fiche commande) ; null quand l'option est inactive.
     */
    private function supplierQualificationCard(Purchases $purchase): ?array
    {
        $qualification = app(SupplierQualification::class);
        if (! $qualification->enabled() || ! $purchase->companies_id) {
            return null;
        }

        $state = $qualification->stateOf((int) $purchase->companies_id);

        return [
            'status'    => $state['status'],
            'detail'    => $state['status'] === SupplierQualification::QUALIFIED ? null : $qualification->detail($state),
            'overrides' => SupplierQualificationOverride::with('user:id,name')
                ->where('document_type', $purchase->getMorphClass())
                ->where('document_id', $purchase->id)
                ->latest()
                ->get(),
        ];
    }

    /**
     * Prepare purchase data for storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|bool The prepared purchase data or false if defaults are missing.
     */
    protected function preparePurchaseData($request)
    {
        $defaultAddress = CompaniesAddresses::getDefault(['companies_id' => $request->companies_id]);
        $defaultContact = CompaniesContacts::getDefault(['companies_id' => $request->companies_id]);

        if (!$defaultAddress || !$defaultContact) {
            return false;
        }

        $purchaseData = $request->only('code', 'label', 'companies_id', 'user_id');
        $purchaseData['companies_addresses_id'] = $defaultAddress->id;
        $purchaseData['companies_contacts_id'] = $defaultContact->id;
        $purchaseData['user_id'] = Auth::id();

        return $purchaseData;
    }

    /**
     * Store a new bank purchase.
     *
     * @param \App\Http\Requests\Purchases\StorePurchaseRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function storeBankPurchase(StorePurchaseRequest  $request)
    {
        $purchaseData = $this->preparePurchaseData($request);

        if ($purchaseData === false) {
            return redirect()->back()->with('error', __('general_content.no_default_address_contact_vat_error_trans_key'));
        }

        $qualification = app(SupplierQualification::class);
        $supplierCheck = $qualification->check((int) $purchaseData['companies_id']);
        if ($refusal = $qualification->guardForm($request, $supplierCheck)) {
            return redirect()->back()->withInput()->with('error', $refusal);
        }

        $purchaseOrderCreated = Purchases::create($purchaseData);
        $qualification->recordOverride($supplierCheck, $purchaseOrderCreated);
    
        return redirect()->route('purchases.show', ['id' => $purchaseOrderCreated->id])
                            ->with('success', __('general_content.purchase_order_created_success_trans_key'));
    }

    /**
     * Store a new purchase order from a request for quotation (RFQ).
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id The ID of the purchase quotation.
     * @return \Illuminate\Http\RedirectResponse
     */
    public function storePurchaseOrderFromRFQ(Request $request, $id)
    { 
        $PurchasesQuotationData = PurchasesQuotation::findOrFail($id);

        // Offre remplacée par un indice suivant : seul le dernier indice se commande
        if ($PurchasesQuotationData->isSuperseded()) {
            $latest = app(PurchaseOfferRevisions::class)->latest($PurchasesQuotationData);

            return redirect()->back()->with('error', __('purchase_offers.refused.superseded', ['code' => $latest->code]));
        }

        // Only lines of this quotation, in their display order.
        $quotationLines = PurchaseQuotationLines::where('purchases_quotation_id', $PurchasesQuotationData->id)
            ->whereIn('id', (array) $request->input('PurchaseQuotationLine', []))
            ->orderBy('ordre')
            ->orderBy('id')
            ->get();

        if ($quotationLines->isEmpty()) {
            return redirect()->back()->withErrors(['msg' => 'no lines selected']);
        }

        // Opération d'un devis pas encore commandé : prix seulement, pas de commande ferme
        $quoteTaskIds = $quotationLines->pluck('tasks_id')->filter()->all();
        if ($quoteTaskIds !== [] && Task::whereIn('id', $quoteTaskIds)->whereNull('order_lines_id')->exists()) {
            return redirect()->back()->with('error', __('purchase_affair.quote_not_orderable'));
        }

        // La demande de prix reste libre ; c'est la commande qui en sort qui est contrôlée.
        $qualification = app(SupplierQualification::class);
        $supplierCheck = $qualification->check((int) $PurchasesQuotationData->companies_id);
        if ($refusal = $qualification->guardForm($request, $supplierCheck)) {
            return redirect()->back()->with('error', $refusal);
        }

        $purchaseOrder = $this->purchaseOrderService->createPurchaseOrderFromQuotation($PurchasesQuotationData);
    
        if (!$purchaseOrder) {
            return redirect()->back()->withErrors(['msg' => 'Something went wrong (like no default settings for address, contact or accounting vat)']);
        }
    
        $statusUpdate = $this->purchaseOrderService->getStatusUpdate();
    
        if (!$statusUpdate) {
            return redirect()->back()->with('error', __('general_content.no_supplied_in_progress_status_error_trans_key'));
        }

        $qualification->recordOverride($supplierCheck, $purchaseOrder);
        $purchaseOrder->fill($PurchasesQuotationData->only(array_values(PurchaseAffairLink::COLUMNS)))
            // Référence et indice de l'offre, imprimés sur la commande s'ils sont renseignés
            ->fill($PurchasesQuotationData->only(['supplier_offer_reference', 'supplier_offer_revision']))
            ->save();

        $this->purchaseOrderService->processPurchaseQuotationLines(
            $quotationLines,
            $purchaseOrder,
            $statusUpdate->id,
            (array) $request->input('PurchaseQuotationLinePrice', []),
        );

        // Déclencher l'événement PurchaseCreated
        event(new PurchaseCreated($PurchasesQuotationData));
    
        return redirect()->route('purchases.show', ['id' => $purchaseOrder->id])
                            ->with('success', __('general_content.purchase_order_created_success_trans_key'));
    }

    // -------------------------------------------------------------------------
    // JSON endpoints for the React PurchasesIndex component
    // -------------------------------------------------------------------------

    public function listJson(Request $request)
    {
        $search    = $request->get('search', '');
        $statuses  = array_filter(array_map('intval', (array) $request->get('statuses', [1, 2])));
        $sortField = $request->get('sort', 'created_at');
        $sortAsc   = $request->boolean('asc', false);
        $companyId = $request->get('company_id');

        $allowed = ['code', 'label', 'created_at', 'statu', 'companie', 'contact', 'purchase_lines_count', 'total_amount'];
        if (!in_array($sortField, $allowed)) {
            $sortField = 'created_at';
        }

        $dir      = $sortAsc ? 'asc' : 'desc';
        $totalSub = 'COALESCE((SELECT SUM(selling_price * qty * (1 - COALESCE(discount,0)/100)) FROM purchase_lines WHERE purchase_lines.purchases_id = purchases.id AND purchase_lines.deleted_at IS NULL), 0)';

        $query = Purchases::withCount('PurchaseLines')
            ->selectRaw("purchases.*, {$totalSub} as total_amount")
            ->with(['companie:id,label,code', 'contact:id,first_name,name'])
            ->when($search, fn ($q) => $q->where('label', 'like', '%'.$search.'%'))
            ->when($statuses, fn ($q) => $q->whereIn('statu', $statuses))
            ->when($companyId, fn ($q) => $q->where('companies_id', $companyId));

        match ($sortField) {
            'companie'             => $query->orderByRaw("(SELECT label FROM companies WHERE companies.id = purchases.companies_id) {$dir}"),
            'contact'              => $query->orderByRaw("(SELECT name FROM companies_contacts WHERE companies_contacts.id = purchases.companies_contacts_id) {$dir}"),
            'purchase_lines_count' => $query->orderBy('purchase_lines_count', $dir),
            'total_amount'         => $query->orderByRaw("{$totalSub} {$dir}"),
            default                => $query->orderBy($sortField, $dir),
        };

        $purchases = $query->paginate(15);

        return response()->json([
            'data' => $purchases->map(fn ($p) => [
                'id'                   => $p->id,
                'code'                 => $p->code,
                'label'                => $p->label,
                'statu'                => $p->statu,
                'created_at'           => $p->created_at?->format('d/m/Y'),
                'companie'             => $p->companie ? ['id' => $p->companie->id, 'label' => $p->companie->label] : null,
                'contact'              => $p->contact  ? ['id' => $p->contact->id,  'name'  => trim($p->contact->first_name.' '.$p->contact->name)] : null,
                'purchase_lines_count' => $p->purchase_lines_count,
                'total_amount'         => round((float) $p->total_amount, 2),
                'url'                  => route('purchases.show', ['id' => $p->id]),
            ]),
            'meta' => [
                'total'        => $purchases->total(),
                'per_page'     => $purchases->perPage(),
                'current_page' => $purchases->currentPage(),
                'last_page'    => $purchases->lastPage(),
            ],
        ]);
    }

    public function storeJson(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $validated = $request->validate([
            'code'                   => 'required|unique:purchases',
            'label'                  => 'required',
            'companies_id'           => 'required|integer',
            'companies_contacts_id'  => 'required|integer',
            'companies_addresses_id' => 'required|integer',
            'comment'                => 'nullable|string',
        ]);

        $validated['user_id'] = Auth::id();

        $qualification = app(SupplierQualification::class);
        $supplierCheck = $qualification->check((int) $validated['companies_id']);
        if ($refusal = $qualification->guardJson($request, $supplierCheck)) {
            return $refusal;
        }

        app(DocumentCodeGenerator::class)->consumeIfProposed('purchase', $validated['code']);
        $purchase = Purchases::create($validated);
        $qualification->recordOverride($supplierCheck, $purchase);

        return response()->json([
            'redirect' => route('purchases.show', ['id' => $purchase->id]),
        ], 201);
    }

    public function selectDataJson()
    {
        // Seulement proposé : consommé à l'enregistrement (storeJson), pas à l'ouverture.
        $nextCode = app(DocumentCodeGenerator::class)->peekNextCode('purchase');
        $suppliers = $this->SelectDataService->getSupplier();
        $qualification = app(SupplierQualification::class);
        $statuses = $qualification->statusMap($suppliers->pluck('id'));

        return response()->json([
            'next_code' => $nextCode,
            'suppliers' => $suppliers->map(fn ($c) => [
                'id'            => $c->id,
                'label'         => $c->label ?? $c->last_name,
                'code'          => $c->code,
                'qualification' => $statuses[$c->id] ?? null,
            ]),
            'supplier_qualification' => $qualification->badgeConfig(),
            'users' => User::select('id', 'name')->get(),
        ]);
    }

    public function addressesJson(int $companyId)
    {
        return response()->json(
            CompaniesAddresses::select('id', 'label', 'adress')
                ->where('companies_id', $companyId)
                ->get()
        );
    }

    public function contactsJson(int $companyId)
    {
        return response()->json(
            CompaniesContacts::select('id', 'first_name', 'name')
                ->where('companies_id', $companyId)
                ->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->name)])
        );
    }

    public function storeAddressJson(Request $request)
    {
        $validated = $request->validate([
            'companies_id' => 'required|integer|exists:companies,id',
            'label'        => 'required|string|max:255',
            'adress'       => 'nullable|string|max:500',
            'zipcode'      => 'nullable|string|max:20',
            'city'         => 'nullable|string|max:255',
            'country'      => 'nullable|string|max:255',
            'number'       => 'nullable|string|max:50',
            'mail'         => 'nullable|email|max:255',
            'ordre'        => 'nullable|integer',
        ]);
        // Colonne non nulle en base (défaut 0).
        $validated['ordre'] = $validated['ordre'] ?? 0;

        $address = CompaniesAddresses::create($validated);
        return response()->json($address, 201);
    }

    public function storeContactJson(Request $request)
    {
        $validated = $request->validate([
            'companies_id' => 'required|integer|exists:companies,id',
            'first_name'   => 'nullable|string|max:255',
            'name'         => 'required|string|max:255',
            'civility'     => 'nullable|string|max:50',
            'function'     => 'nullable|string|max:255',
            'number'       => 'nullable|string|max:50',
            'mobile'       => 'nullable|string|max:50',
            'mail'         => 'nullable|email|max:255',
            'ordre'        => 'nullable|integer',
        ]);
        $validated['ordre'] = $validated['ordre'] ?? 0;

        $contact = CompaniesContacts::create($validated);
        return response()->json([
            'id'   => $contact->id,
            'name' => trim(($contact->first_name ?? '').' '.($contact->name ?? '')),
        ], 201);
    }

    /**
     * Update a purchase order.
     *
     * @param \App\Http\Requests\Purchases\UpdatePurchaseRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updatePurchase(UpdatePurchaseRequest $request)
    {
        $Purchases = Purchases::find($request->id);

        $qualification = app(SupplierQualification::class);
        $supplierCheck = $qualification->checkSupplierChange($Purchases, (int) $request->companies_id);
        if ($refusal = $qualification->guardForm($request, $supplierCheck)) {
            return redirect()->back()->withInput()->with('error', $refusal);
        }

        $Purchases->label=$request->label;
        $Purchases->companies_id=$request->companies_id;
        $Purchases->companies_contacts_id=$request->companies_contacts_id;
        $Purchases->companies_addresses_id=$request->companies_addresses_id;
        $Purchases->comment=$request->comment;
        if ($request->has('internal_comment')) {
            $Purchases->internal_comment = $request->internal_comment;
        }
        // Absent du formulaire (ancienne page en cache) = inchangé ; vide = plus rattaché
        if ($request->has('affair_link')) {
            $Purchases->fill(app(PurchaseAffairLink::class)->attributes($request->input('affair_link')));
        }
        $Purchases->save();
        $qualification->recordOverride($supplierCheck, $Purchases);

        return redirect()->route('purchases.show', ['id' =>  $Purchases->id])->with('success', __('general_content.purchase_order_updated_success_trans_key'));
    }

    public function changeStatusJson(Request $request, $id)
    {
        $purchase = Purchases::findOrFail($id);
        $statu = (int) $request->input('statu');

        // Validation (« en cours » → commandée / reçue) : fournisseur qualifié exigé si l'option est active
        $qualification = app(SupplierQualification::class);
        $supplierCheck = $qualification->checkValidation($purchase, $statu);
        if ($refusal = $qualification->guardJson($request, $supplierCheck)) {
            return $refusal;
        }

        try {
            // Par le modèle : la sortie de « en cours » fige les clauses qualité (Purchases::booted)
            $purchase->update(['statu' => $statu]);
            $qualification->recordOverride($supplierCheck, $purchase);
            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Update failed'], 500);
        }
    }
}

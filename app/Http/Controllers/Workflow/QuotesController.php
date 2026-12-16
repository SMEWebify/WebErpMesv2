<?php

namespace App\Http\Controllers\Workflow;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Number;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use App\Models\Workflow\Quotes;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\AffairCategory;
use App\Services\Quotes\QuoteLossStats;
use App\Services\Workflow\LossReasonRecorder;
use App\Events\QuoteStatusChanged;
use App\Models\Planning\Task;
use App\Models\Methods\MethodsServices;
use App\Models\Times\TimesBanckHoliday;
use App\Events\QuoteCreated;
use App\Notifications\QuoteNotification;
use App\Services\NotificationService;
use App\Services\DocumentCodeGenerator;
use App\Services\QuoteKPIService;
use App\Traits\NextPreviousTrait;
use App\Services\SelectDataService;
use App\Http\Controllers\Controller;
use App\Services\CustomFieldService;
use App\Services\QuoteCalculatorService;
use App\Services\Quotes\QuoteDuplicator;
use App\Services\Quotes\QuoteMargin;
use App\Services\Quotes\QuoteMarginRefused;
use App\Services\Quotes\QuoteRevisionRefused;
use App\Services\Quotes\QuoteRevisions;
use Illuminate\Support\Facades\DB;
use App\Models\Workflow\QuoteProjectEstimate;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Companies\CompanyDocumentDefault;
use App\Models\Accounting\AccountingDelivery;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Accounting\AccountingPaymentConditions;
use Illuminate\Http\Request;
use App\Http\Requests\Workflow\UpdateQuoteRequest;
use App\Http\Requests\Workflow\ProjectEstimateRequest;
use Spatie\Activitylog\Models\Activity;

class QuotesController extends Controller
{
    use NextPreviousTrait;
    protected $SelectDataService;
    protected $quoteKPIService;
    protected $customFieldService;
    protected $documentCodeGenerator;
    protected $notificationService;

    public function __construct(
            SelectDataService $SelectDataService,
            QuoteKPIService $quoteKPIService,
            CustomFieldService $customFieldService,
            DocumentCodeGenerator $documentCodeGenerator,
            NotificationService $notificationService
        ){
            $this->SelectDataService = $SelectDataService;
            $this->quoteKPIService = $quoteKPIService;
            $this->customFieldService = $customFieldService;
            $this->documentCodeGenerator = $documentCodeGenerator;
            $this->notificationService = $notificationService;
    }

    /**
     * @return \Illuminate\Contracts\View\View
     */
    public function index()
    {
        $factory = app('Factory');

        $CurentYear = Carbon::now()->format('Y');
        //Quote data for chart
        $data['quotesDataRate'] = $this->quoteKPIService->getQuotesDataRate($CurentYear);
        //Quote data for chart
        $data['quoteMonthlyRecap'] = $this->quoteKPIService->getQuoteMonthlyRecap($CurentYear);
        $data['quoteMonthlyRecapPreviousYear'] = $this->quoteKPIService->getQuoteMonthlyRecapPreviousYear($CurentYear);
        $topCustomers = $this->quoteKPIService->getTopCustomersByQuoteVolume(3);
        $quotesCountByUser = $this->quoteKPIService->getQuotesCountByUser();
        $currency = $factory->curency ?? 'EUR';
        $averageAmount =  Number::currency($this->quoteKPIService->getAverageQuoteAmount(), $currency, config('app.locale'));
        $conversionRate =  $this->quoteKPIService->getQuoteConversionRate();
        $responseRate =  $this->quoteKPIService->getQuoteResponseRate();

        return view('workflow/quotes-index', compact('data', 
                                                    'topCustomers', 
                                                    'quotesCountByUser',
                                                    'averageAmount', 
                                                    'conversionRate', 
                                                    'responseRate'));
    }

    /**
     * @param $id
     * @return \Illuminate\Contracts\View\View
     */
    public function show(Quotes $id)
    {
        $factory = app('Factory'); 

        $CompanieSelect = $this->SelectDataService->getCompanies();
        $AddressSelect = $this->SelectDataService->getAddress($id->companies_id);
        $ContactSelect = $this->SelectDataService->getContact($id->companies_id);
        $AccountingConditionSelect = $this->SelectDataService->getAccountingPaymentConditions();
        $AccountingMethodsSelect = $this->SelectDataService->getAccountingPaymentMethod();
        $AccountingDeleveriesSelect =  $this->SelectDataService->getAccountingDelivery();
        $Reviewers = $this->SelectDataService->getUsers();
        $QuoteCalculatorService = new QuoteCalculatorService($id);
        $currency = $factory->curency ?? 'EUR';
        $totalPrice =  Number::currency($QuoteCalculatorService->getTotalPrice(), $currency, config('app.locale'));
        $subPrice = Number::currency($QuoteCalculatorService->getSubTotal(), $currency, config('app.locale'));
        $vatPrice =  $QuoteCalculatorService->getVatTotal();
        $TotalServiceProductTime = $QuoteCalculatorService->getTotalProductTimeByService();
        $TotalServiceSettingTime = $QuoteCalculatorService->getTotalSettingTimeByService();
        $TotalServiceCost = $QuoteCalculatorService->getTotalCostByService();
        $TotalServicePrice = $QuoteCalculatorService->getTotalPriceByService();
        list($previousUrl, $nextUrl) = $this->getNextPrevious(new Quotes(), $id->id);
        $CustomFields = $this->customFieldService->getCustomFieldsWithValues('quote', $id->id);
        $projectEstimate = QuoteProjectEstimate::where('quotes_id', $id->id)->first();
        $reviewFields = ['reviewed_by', 'reviewed_at', 'review_decision', 'change_requested_by', 'change_reason', 'change_approved_at'];
        $ReviewTimeline = Activity::query()
            ->where('subject_type', Quotes::class)
            ->where('subject_id', $id->id)
            ->with('causer')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Activity $activity) use ($reviewFields) {
                $properties = $activity->properties?->toArray() ?? [];
                $attributes = array_intersect_key(data_get($properties, 'attributes', []), array_flip($reviewFields));
                $old = array_intersect_key(data_get($properties, 'old', []), array_flip($reviewFields));

                return [
                    'id' => $activity->id,
                    'description' => $activity->description,
                    'causer' => $activity->causer?->name,
                    'created_at' => $activity->created_at,
                    'changes' => collect($attributes)->map(function ($newValue, $field) use ($old) {
                        return [
                            'field' => $field,
                            'old' => $old[$field] ?? null,
                            'new' => $newValue,
                        ];
                    })->values()->all(),
                ];
            })
            ->filter(fn ($entry) => !empty($entry['changes']))
            ->values();
        // Indices et variantes : une trame n'en a pas.
        $revisions = app(QuoteRevisions::class);
        $QuoteFamily = $id->is_template ? collect() : $revisions->family($id);
        $NewerRevision = $id->is_template ? null : $revisions->newerRevision($id);
        $OpenSiblings = (int) $id->statu === QuoteRevisions::STATU_WON ? $revisions->openSiblings($id) : collect();
        // Marge : information interne, jamais transmise aux vues d'impression.
        $quoteMargin = app(QuoteMargin::class);
        $Margin = $quoteMargin->forQuote($id)['totals'] + [
            'converted' => $quoteMargin->isConverted($id),
            'currency'  => $currency,
        ];
        return view('workflow/quotes-show', [
            'Margin' => $Margin,
            'Quote' => $id,
            'CompanieSelect' => $CompanieSelect,
            'AddressSelect' => $AddressSelect,
            'ContactSelect' => $ContactSelect,
            'AccountingConditionSelect' => $AccountingConditionSelect,
            'AccountingMethodsSelect' => $AccountingMethodsSelect,
            'AccountingDeleveriesSelect' => $AccountingDeleveriesSelect,
            'Reviewers' => $Reviewers,
            'ReviewTimeline' => $ReviewTimeline,
            'totalPrices' => $totalPrice,
            'subPrice' => $subPrice,
            'vatPrice' => $vatPrice,
            'TotalServiceProductTime'=> $TotalServiceProductTime,
            'TotalServiceSettingTime'=> $TotalServiceSettingTime,
            'TotalServiceCost'=> $TotalServiceCost,
            'TotalServicePrice'=> $TotalServicePrice,
            'previousUrl' =>  $previousUrl,
            'nextUrl' =>  $nextUrl,
            'CustomFields' => $CustomFields,
            'projectEstimate' => $projectEstimate,
            'QuoteFamily' => $QuoteFamily,
            'NewerRevision' => $NewerRevision,
            'OpenSiblings' => $OpenSiblings,
        ]);
    }
    
    /**
     * Marge globale : prix de vente des lignes recalculé depuis leur coût.
     * Refusée sur un devis converti (prix figé) ; la commande n'est jamais touchée.
     */
    public function applyMargin(Request $request, int $id, QuoteMargin $margin)
    {
        $quote = Quotes::withTemplates()->findOrFail($id);
        $validated = $request->validate(['margin_rate' => 'required|numeric|min:0|max:10000']);

        try {
            $result = $margin->apply($quote, (float) $validated['margin_rate']);
        } catch (QuoteMarginRefused $e) {
            return redirect()->route('quotes.show', ['id' => $quote->id])->with('error', $e->getMessage());
        }

        $message = trans_choice('quote_margin.applied', $result['updated'], ['count' => $result['updated']]);
        if ($result['skipped'] > 0) {
            $message .= ' ' . __('quote_margin.applied_skipped', ['count' => $result['skipped']]);
        }

        return redirect()->route('quotes.show', ['id' => $quote->id])->with('success', $message);
    }

    /**
     * @param UpdateQuoteRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    /**
     * Onglet « Revue » : revue et demande de changement, enregistrées à part du
     * formulaire Informations (mêmes champs et mêmes règles qu'avant).
     */
    public function updateReview(Request $request, int $id)
    {
        $validated = $request->validate([
            'reviewed_by' => 'nullable|exists:users,id',
            'reviewed_at' => 'nullable|date',
            'review_decision' => 'nullable|in:pending,approved,rejected',
            'change_requested_by' => 'nullable|exists:users,id',
            'change_reason' => 'nullable|string',
            'change_approved_at' => 'nullable|date',
        ]);

        $Quote = Quotes::withTemplates()->findOrFail($id);
        $Quote->update($validated);

        return redirect()->to(route('quotes.show', ['id' => $Quote->id]) . '#Review')
            ->with('success', __('general_content.quote_update_success_trans_key'));
    }

    public function update(UpdateQuoteRequest $request)
    {
        $validated = $request->validated();

        try {
            $Quote = Quotes::withTemplates()->findOrFail($request->id);
            $Quote->fill($validated);
            $Quote->save();

            Log::channel('quotes')->info(__('general_content.quote_updated_log_trans_key'), [
                'user_id' => $request->user()?->id,
                'quote_id' => $Quote->id,
                'parameters' => $validated,
            ]);

            return redirect()->route('quotes.show', ['id' => $Quote->id])->with('success', __('general_content.quote_update_success_trans_key'));
        } catch (\Exception $e) {
            Log::channel('quotes')->error(__('general_content.quote_update_failed_log_trans_key'), [
                'user_id' => $request->user()?->id,
                'quote_id' => $request->id,
                'parameters' => $validated,
                'exception' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function saveProjectEstimate(ProjectEstimateRequest $request, $quoteId)
    {
        // Récupérer les données validées
        $validated = $request->validated();

        // Recherche ou création d'une nouvelle estimation de projet
        $projectEstimate = QuoteProjectEstimate::where('quotes_id', $quoteId)->first();

        // Si l'estimation de projet n'existe pas, on en crée une nouvelle
        if (!$projectEstimate) {
            $projectEstimate = new QuoteProjectEstimate();
            $projectEstimate->quotes_id = $quoteId; // Assigne le quote_id à la nouvelle instance
        }

        // Mises à jour des champs avec les valeurs soumises dans le formulaire
        $projectEstimate->show_client_requirements_on_pdf = $request->has('show_client_requirements_on_pdf') ? 1 : 2;
        $projectEstimate->show_layout_on_pdf = $request->has('show_layout_on_pdf') ? 1 : 2;
        $projectEstimate->show_materials_on_pdf = $request->has('show_materials_on_pdf') ? 1 : 2;
        $projectEstimate->show_logistics_on_pdf = $request->has('show_logistics_on_pdf') ? 1 : 2;
        $projectEstimate->show_contractors_on_pdf = $request->has('show_contractors_on_pdf') ? 1 : 2;
        $projectEstimate->show_waste_on_pdf = $request->has('show_waste_on_pdf') ? 1 : 2;
        $projectEstimate->show_taxes_on_pdf = $request->has('show_taxes_on_pdf') ? 1 : 2;
        $projectEstimate->show_options_on_pdf = $request->has('show_options_on_pdf') ? 1 : 2;
        $projectEstimate->show_insurance_on_pdf = $request->has('show_insurance_on_pdf') ? 1 : 2;

        // Sauvegarde des données validées dans l'estimation de projet
        $projectEstimate->fill($validated); // Mise à jour des champs avec les données validées

        if ($projectEstimate->exists) {
            // Mise à jour de l'estimation existante
            $projectEstimate->save();
        } else {
            // Création d'une nouvelle estimation si elle n'existe pas encore
            $projectEstimate->save();
        }


    // Redirection après l'enregistrement
    return redirect()->route('quotes.show', ['id' => $quoteId])
        ->with('success', __('Estimation de projet enregistrée avec succès.'));
}

    public function simulateDelivery(Request $request, Quotes $id)
    {
        $validated = $request->validate([
            'requested_delivery_date' => 'required|date',
        ]);

        $requestedDate = Carbon::parse($validated['requested_delivery_date'])->startOfDay();
        $startDate = Carbon::now()->startOfDay();

        if ($requestedDate->lt($startDate)) {
            return redirect()
                ->route('quotes.show', ['id' => $id->id])
                ->with('error', __('general_content.simulation_invalid_date_trans_key'));
        }

        $quoteLineIds = $id->QuoteLines()->pluck('id');

        if ($quoteLineIds->isEmpty()) {
            return redirect()
                ->route('quotes.show', ['id' => $id->id])
                ->with('error', __('general_content.simulation_no_tasks_trans_key'));
        }

        $quoteTasks = Task::query()
            ->whereIn('quote_lines_id', $quoteLineIds)
            ->where(function ($query) {
                return $query->where('tasks.type', 1)
                    ->orWhere('tasks.type', 7);
            })
            ->get();

        if ($quoteTasks->isEmpty()) {
            return redirect()
                ->route('quotes.show', ['id' => $id->id])
                ->with('error', __('general_content.simulation_no_tasks_trans_key'));
        }

        $requiredByService = $quoteTasks
            ->filter(fn (Task $task) => !is_null($task->methods_services_id))
            ->groupBy('methods_services_id')
            ->map(fn ($tasks) => round($tasks->sum(fn (Task $task) => $task->TotalTime()), 2))
            ->toArray();

        if ($requiredByService === []) {
            return redirect()
                ->route('quotes.show', ['id' => $id->id])
                ->with('error', __('general_content.simulation_no_tasks_trans_key'));
        }

        $factory = app('Factory');
        $internalDelayDays = max(0, (int) ($factory->add_delivery_delay_order ?? 0));
        $internalDeadline = $requestedDate->copy()->subDays($internalDelayDays);

        $maxSearchDays = 365;
        $simulationEndDate = $startDate->copy()->addDays($maxSearchDays);
        if ($requestedDate->gt($simulationEndDate)) {
            $simulationEndDate = $requestedDate->copy();
        }

        $loadTasks = Task::query()
            ->whereNotNull('order_lines_id')
            ->whereBetween('end_date', [$startDate->toDateString(), $simulationEndDate->toDateString()])
            ->where(function ($query) {
                return $query->where('tasks.type', 1)
                    ->orWhere('tasks.type', 7);
            })
            ->get();

        $loadByServiceDay = [];
        foreach ($loadTasks as $task) {
            if (is_null($task->methods_services_id) || is_null($task->end_date)) {
                continue;
            }
            $day = Carbon::parse($task->end_date)->toDateString();
            $serviceId = $task->methods_services_id;
            $loadByServiceDay[$serviceId][$day] = ($loadByServiceDay[$serviceId][$day] ?? 0) + $task->TotalTime();
        }

        $capacityPerDay = 16;

        if ($internalDeadline->lt($startDate)) {
            $isPossible = false;
            $remainingAfterRequested = $requiredByService;
        } else {
            $remainingAfterRequested = $this->simulateRemainingHours(
                $requiredByService,
                $startDate,
                $internalDeadline,
                $capacityPerDay,
                $loadByServiceDay
            );
            $isPossible = $this->allServicesSatisfied($remainingAfterRequested);
        }

        $earliestInternal = $this->calculateEarliestCompletionDate(
            $requiredByService,
            $startDate,
            $simulationEndDate,
            $capacityPerDay,
            $loadByServiceDay
        );
        $earliestDate = $earliestInternal?->copy()->addDays($internalDelayDays);

        $missingByService = [];
        if (!$isPossible) {
            foreach ($remainingAfterRequested as $serviceId => $remainingHours) {
                if ($remainingHours > 0) {
                    $missingByService[$serviceId] = round($remainingHours, 2);
                }
            }
        }

        $serviceLabels = MethodsServices::query()
            ->whereIn('id', array_keys($requiredByService))
            ->pluck('label', 'id')
            ->toArray();

        return redirect()
            ->route('quotes.show', ['id' => $id->id])
            ->with('delivery_simulation', [
                'requested_date' => $requestedDate->toDateString(),
                'is_possible' => $isPossible,
                'earliest_date' => $earliestDate?->toDateString(),
                'required_by_service' => $requiredByService,
                'missing_by_service' => $missingByService,
                'service_labels' => $serviceLabels,
                'capacity_per_day' => $capacityPerDay,
                'internal_delay_days' => $internalDelayDays,
                'internal_deadline' => $internalDeadline->toDateString(),
            ]);
    }

    private function simulateRemainingHours(
        array $requiredByService,
        Carbon $startDate,
        Carbon $endDate,
        int $capacityPerDay,
        array $loadByServiceDay
    ): array {
        $remaining = $requiredByService;
        $cursor = $startDate->copy();

        while ($cursor->lte($endDate)) {
            if (!$this->isWorkingDay($cursor)) {
                $cursor->addDay();
                continue;
            }

            $dayKey = $cursor->toDateString();
            foreach ($remaining as $serviceId => $hours) {
                if ($hours <= 0) {
                    continue;
                }
                $loaded = $loadByServiceDay[$serviceId][$dayKey] ?? 0;
                $available = $capacityPerDay - $loaded;
                if ($available <= 0) {
                    continue;
                }
                $remaining[$serviceId] = round($hours - min($available, $hours), 2);
            }

            $cursor->addDay();
        }

        return $remaining;
    }

    private function calculateEarliestCompletionDate(
        array $requiredByService,
        Carbon $startDate,
        Carbon $endDate,
        int $capacityPerDay,
        array $loadByServiceDay
    ): ?Carbon {
        $remaining = $requiredByService;
        $cursor = $startDate->copy();

        while ($cursor->lte($endDate)) {
            if ($this->isWorkingDay($cursor)) {
                $dayKey = $cursor->toDateString();
                foreach ($remaining as $serviceId => $hours) {
                    if ($hours <= 0) {
                        continue;
                    }
                    $loaded = $loadByServiceDay[$serviceId][$dayKey] ?? 0;
                    $available = $capacityPerDay - $loaded;
                    if ($available <= 0) {
                        continue;
                    }
                    $remaining[$serviceId] = round($hours - min($available, $hours), 2);
                }

                if ($this->allServicesSatisfied($remaining)) {
                    return $cursor->copy();
                }
            }

            $cursor->addDay();
        }

        return null;
    }

    private function allServicesSatisfied(array $remainingByService): bool
    {
        foreach ($remainingByService as $hours) {
            if ($hours > 0) {
                return false;
            }
        }

        return true;
    }

    private function isWorkingDay(Carbon $date): bool
    {
        if ($date->isWeekend()) {
            return false;
        }

        return !TimesBanckHoliday::isBankHoliday($date);
    }

    // -------------------------------------------------------------------------
    // JSON endpoints for the React QuotesIndex component
    // -------------------------------------------------------------------------

    public function listJson(Request $request)
    {
        $search     = $request->get('search', '');
        $statuses   = array_filter(array_map('intval', (array) $request->get('statuses', [1])));
        $sortField  = $request->get('sort', 'created_at');
        $sortAsc    = $request->boolean('asc', false);
        $companyId  = $request->get('company_id');
        $category   = (int) $request->get('affair_category_id');

        $allowed = ['code', 'label', 'created_at', 'validity_date', 'statu', 'companie', 'contact', 'quote_lines_count', 'total_amount'];
        if (!in_array($sortField, $allowed)) {
            $sortField = 'created_at';
        }

        $dir      = $sortAsc ? 'asc' : 'desc';
        $totalSub = 'COALESCE((SELECT SUM(selling_price * qty * (1 - COALESCE(discount,0)/100)) FROM quote_lines WHERE quote_lines.quotes_id = quotes.id AND quote_lines.deleted_at IS NULL), 0)';

        $query = Quotes::withCount(['QuoteLines' => fn ($q) => $q->articles()])
            ->selectRaw("quotes.*, {$totalSub} as total_amount")
            ->with(['companie:id,label,code', 'contact:id,first_name,name', 'affairCategory:id,code,label'])
            ->when($search, fn ($q) => $q->where('label', 'like', '%'.$search.'%'))
            ->when($statuses, fn ($q) => $q->whereIn('statu', $statuses))
            ->when($companyId, fn ($q) => $q->where('companies_id', $companyId))
            ->when($category, fn ($q) => $q->where('affair_category_id', $category));

        match ($sortField) {
            'companie'          => $query->orderByRaw("(SELECT label FROM companies WHERE companies.id = quotes.companies_id) {$dir}"),
            'contact'           => $query->orderByRaw("(SELECT name FROM companies_contacts WHERE companies_contacts.id = quotes.companies_contacts_id) {$dir}"),
            'quote_lines_count' => $query->orderBy('quote_lines_count', $dir),
            'total_amount'      => $query->orderByRaw("{$totalSub} {$dir}"),
            default             => $query->orderBy($sortField, $dir),
        };

        $quotes = $query->paginate(15);

        return response()->json([
            'data' => $quotes->map(fn ($q) => [
                'id'                  => $q->id,
                'code'                => $q->code,
                'label'               => $q->label,
                'customer_reference'  => $q->customer_reference,
                'statu'               => $q->statu,
                'validity_date'       => $q->validity_date,
                'created_at'          => $q->created_at?->format('d/m/Y'),
                'companie'            => $q->companie ? ['id' => $q->companie->id, 'label' => $q->companie->label] : null,
                'contact'             => $q->contact  ? ['id' => $q->contact->id,  'name'  => trim($q->contact->first_name.' '.$q->contact->name)] : null,
                'quote_lines_count'   => $q->quote_lines_count,
                'total_amount'        => round((float) $q->total_amount, 2),
                'affair_category'     => $q->affairCategory ? ['id' => $q->affairCategory->id, 'code' => $q->affairCategory->code, 'label' => $q->affairCategory->label] : null,
                'url'                 => route('quotes.show', ['id' => $q->id]),
            ]),
            'meta' => [
                'total'        => $quotes->total(),
                'per_page'     => $quotes->perPage(),
                'current_page' => $quotes->currentPage(),
                'last_page'    => $quotes->lastPage(),
            ],
            'affair_categories' => AffairCategory::forFilter(),
        ]);
    }

    public function storeJson(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $validated = $request->validate([
            'code'                              => 'required|unique:quotes',
            'label'                             => 'required',
            'companies_id'                      => 'required|integer',
            'companies_contacts_id'             => 'required|integer',
            'companies_addresses_id'            => 'required|integer',
            'accounting_payment_conditions_id'  => 'required|integer',
            'accounting_payment_methods_id'     => 'required|integer',
            'accounting_deliveries_id'          => 'required|integer',
            'user_id'                           => 'required|integer',
            'customer_reference'                => 'nullable|string|max:255',
            'validity_date'                     => 'nullable|date',
            'comment'                           => 'nullable|string',
            'template_id'                       => 'nullable|integer',
            'affair_category_id'                => 'nullable|integer|exists:affair_categories,id',
        ]);

        $template = !empty($validated['template_id'])
            ? Quotes::onlyTemplates()->findOrFail($validated['template_id'])
            : null;
        unset($validated['template_id']);

        $quote = DB::transaction(function () use ($validated, $template) {
            $this->documentCodeGenerator->consumeIfProposed('quote', $validated['code']);
            $quote = Quotes::create(array_merge($validated, [
                'uuid'  => Str::uuid(),
                'statu' => 1,
            ]));

            if ($template) {
                app(QuoteDuplicator::class)->fillFromTemplate($template, $quote);
            }

            return $quote;
        });

        $this->notificationService->sendNotification(QuoteNotification::class, $quote, 'quotes_notification');
        event(new QuoteCreated($quote));

        return response()->json([
            'redirect' => route('quotes.show', ['id' => $quote->id]),
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Duplication et trames de devis
    // -------------------------------------------------------------------------

    public function duplicate(int $id, QuoteDuplicator $duplicator)
    {
        $source = Quotes::findOrFail($id);

        $quote = $duplicator->duplicate($source);

        $this->notificationService->sendNotification(QuoteNotification::class, $quote, 'quotes_notification');
        event(new QuoteCreated($quote));

        return redirect()->route('quotes.show', ['id' => $quote->id])
            ->with('success', 'Devis ' . $source->code . ' dupliqué en ' . $quote->code);
    }

    // -------------------------------------------------------------------------
    // Indices et variantes
    // -------------------------------------------------------------------------

    public function newRevision(int $id, QuoteRevisions $revisions)
    {
        $source = Quotes::findOrFail($id);

        try {
            $quote = $revisions->newRevision($source);
        } catch (QuoteRevisionRefused $e) {
            return redirect()->route('quotes.show', ['id' => $source->id])->with('error', $e->getMessage());
        }

        $this->notificationService->sendNotification(QuoteNotification::class, $quote, 'quotes_notification');
        event(new QuoteCreated($quote));

        return redirect()->route('quotes.show', ['id' => $quote->id])
            ->with('success', __('quote_revisions.revision_created', ['source' => $source->code, 'code' => $quote->code]));
    }

    public function newVariant(Request $request, int $id, QuoteRevisions $revisions)
    {
        $validated = $request->validate([
            'variant_label' => 'required|string|max:100',
        ]);

        $source = Quotes::findOrFail($id);

        try {
            $quote = $revisions->newVariant($source, $validated['variant_label']);
        } catch (QuoteRevisionRefused $e) {
            return redirect()->route('quotes.show', ['id' => $source->id])->with('error', $e->getMessage());
        }

        $this->notificationService->sendNotification(QuoteNotification::class, $quote, 'quotes_notification');
        event(new QuoteCreated($quote));

        return redirect()->route('quotes.show', ['id' => $quote->id])
            ->with('success', __('quote_revisions.variant_created', ['source' => $source->code, 'code' => $quote->code]));
    }

    /** Devis gagné : clôt les autres devis encore ouverts de sa famille. */
    public function closeFamily(int $id, QuoteRevisions $revisions)
    {
        $quote = Quotes::findOrFail($id);

        try {
            $closed = $revisions->closeOpenSiblings($quote);
        } catch (QuoteRevisionRefused $e) {
            return redirect()->route('quotes.show', ['id' => $quote->id])->with('error', $e->getMessage());
        }

        return redirect()->route('quotes.show', ['id' => $quote->id])
            ->with('success', __('quote_revisions.family_closed', ['codes' => $closed->pluck('code')->implode(', ')]));
    }

    public function saveAsTemplate(Request $request, int $id, QuoteDuplicator $duplicator)
    {
        $validated = $request->validate([
            'template_label' => 'required|string|max:255',
        ]);

        $source   = Quotes::findOrFail($id);
        $template = $duplicator->saveAsTemplate($source, $validated['template_label']);

        return redirect()->route('quotes.show', ['id' => $template->id])
            ->with('success', 'Trame « ' . $template->label . ' » créée à partir du devis ' . $source->code);
    }

    public function destroyTemplate(int $id)
    {
        $template = Quotes::onlyTemplates()->findOrFail($id);
        abort_unless($template->user_id === auth()->id() || auth()->user()->hasRole(['Admin', 'admin', 'manager']), 403);

        DB::transaction(function () use ($template) {
            QuoteLines::where('quotes_id', $template->id)->delete();
            $template->delete();
        });

        return redirect()->route('quotes', ['tab' => 'templates'])
            ->with('success', 'Trame « ' . $template->label . ' » supprimée');
    }

    public function templatesJson(Request $request)
    {
        $search = trim((string) $request->get('search', ''));

        $templates = Quotes::onlyTemplates()
            ->withCount(['QuoteLines' => fn ($q) => $q->articles()])
            ->with('UserManagement:id,name')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('label', 'like', '%' . $search . '%')
                ->orWhere('code', 'like', '%' . $search . '%')))
            ->orderBy('label')
            ->get();

        return response()->json([
            'data' => $templates->map(fn ($t) => [
                'id'                => $t->id,
                'code'              => $t->code,
                'label'             => $t->label,
                'comment'           => $t->comment,
                'quote_lines_count' => $t->quote_lines_count,
                'author'            => $t->UserManagement?->name,
                'updated_at'        => $t->updated_at?->format('d/m/Y'),
                'url'               => route('quotes.show', ['id' => $t->id]),
                'destroy_url'       => route('quotes.template.destroy', ['id' => $t->id]),
            ]),
        ]);
    }

    public function selectDataJson()
    {
        // Seulement proposé : consommé à l'enregistrement (storeJson), pas à l'ouverture.
        $nextCode  = $this->documentCodeGenerator->peekNextCode('quote');

        return response()->json([
            'next_code'           => $nextCode,
            'companies'           => $this->SelectDataService->getCompanies()->map(fn ($c) => [
                'id'    => $c->id,
                'label' => ($c->label ?? $c->last_name),
                'code'  => $c->code,
            ]),
            'payment_conditions'  => AccountingPaymentConditions::select('id', 'code', 'label', 'default')->get(),
            'payment_methods'     => AccountingPaymentMethod::select('id', 'code', 'label', 'default')->get(),
            'deliveries'          => AccountingDelivery::select('id', 'code', 'label', 'default')->get(),
            'users'                  => User::select('id', 'name')->get(),
            'current_user_id'        => auth()->id(),
            'validity_days'          => (int) (app('Factory')->add_day_validity_quote ?? 0),
            'affair_categories'      => AffairCategory::choices(),
        ]);
    }

    public function addressesJson(int $companyId)
    {
        $addresses = CompaniesAddresses::select('id', 'label', 'adress', 'default')
            ->where('companies_id', $companyId)
            ->get();

        $docDefault = CompanyDocumentDefault::where('companies_id', $companyId)
            ->where('document_type', 'quote')
            ->first();

        // Conditions et mode de règlement propres au client (null : garder ceux de l'écran).
        $payment = \App\Models\Companies\Companies::whereKey($companyId)
            ->first(['accounting_payment_conditions_id', 'accounting_payment_methods_id']);

        return response()->json([
            'addresses'          => $addresses,
            'default_address_id' => $docDefault?->companies_addresses_id,
            'default_contact_id' => $docDefault?->companies_contacts_id,
            'payment_condition_id' => $payment?->accounting_payment_conditions_id,
            'payment_method_id'    => $payment?->accounting_payment_methods_id,
        ]);
    }

    public function contactsJson(int $companyId)
    {
        return response()->json(
            CompaniesContacts::select('id', 'first_name', 'name', 'default')
                ->where('companies_id', $companyId)
                ->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->name), 'default' => $c->default])
        );
    }

    public function storeAddressJson(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $validated = $request->validate([
            'companies_id' => 'required|integer|exists:companies,id',
            'ordre'        => 'required|numeric|gt:0',
            'label'        => 'required|string|max:255',
            'adress'       => 'required|string|max:255',
            'zipcode'      => 'required|string|max:20',
            'city'         => 'required|string|max:100',
            'country'      => 'required|string|max:100',
            'number'       => 'nullable|string|max:50',
            'mail'         => 'nullable|email|max:255',
        ]);

        $address = CompaniesAddresses::create($validated);

        return response()->json([
            'id'    => $address->id,
            'label' => $address->label,
            'adress'=> $address->adress,
        ], 201);
    }

    public function storeContactJson(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $validated = $request->validate([
            'companies_id' => 'required|integer|exists:companies,id',
            'ordre'        => 'required|numeric|gt:0',
            'civility'     => 'nullable|string|max:20',
            'first_name'   => 'required|string|max:100',
            'name'         => 'required|string|max:100',
            'function'     => 'nullable|string|max:100',
            'number'       => 'nullable|string|max:50',
            'mobile'       => 'nullable|string|max:50',
            'mail'         => 'nullable|email|max:255',
        ]);

        $contact = CompaniesContacts::create($validated);

        return response()->json([
            'id'   => $contact->id,
            'name' => trim($contact->first_name.' '.$contact->name),
        ], 201);
    }

    public function changeStatusJson(Request $request, $id, LossReasonRecorder $losses)
    {
        $statu = (int) $request->input('statu');
        // Hors du try : un motif de perte manquant est une 422, pas une erreur serveur.
        $current    = Quotes::findOrFail($id);
        $lossFields = $losses->fieldsForStatusChange($request, $current, $statu, LossReasonRecorder::KIND_QUOTE);
        $followUp   = $losses->followUpDate($request, $current, LossReasonRecorder::KIND_QUOTE, $statu);

        try {
            Quotes::where('id', $id)->update(['statu' => $statu] + $lossFields);
            if ($followUp) {
                $losses->scheduleFollowUp($current, LossReasonRecorder::KIND_QUOTE, $followUp);
            }
            QuoteLines::where('quotes_id', $id)
                ->where('statu', '<', $statu)
                ->update(['statu' => $statu]);
            $quote = Quotes::findOrFail($id);
            event(new QuoteStatusChanged($quote, $statu));
            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Update failed'], 500);
        }
    }

    /** Motif de perte d'un devis déjà perdu (saisie après coup, ou correction). */
    public function lossReasonJson(Request $request, int $id, LossReasonRecorder $losses)
    {
        $quote    = Quotes::findOrFail($id);
        $followUp = $losses->followUpDate($request, $quote, LossReasonRecorder::KIND_QUOTE);
        $losses->record($request, $quote, LossReasonRecorder::KIND_QUOTE);
        if ($followUp) {
            $losses->scheduleFollowUp($quote, LossReasonRecorder::KIND_QUOTE, $followUp);
        }

        return response()->json(['success' => true]);
    }

    /** Pertes commerciales par motif et par catégorie d'affaire (tableau de bord des devis). */
    public function lossStatsJson(Request $request, QuoteLossStats $stats)
    {
        $period = in_array($request->get('period'), QuoteLossStats::PERIODS, true) ? $request->get('period') : '12m';

        return response()->json($stats->compute($period));
    }
}

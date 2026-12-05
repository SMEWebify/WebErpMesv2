<?php

namespace App\Http\Controllers\Api;

use Carbon\Carbon;
use App\Http\Controllers\Controller;
use App\Services\QuoteKPIService;
use App\Services\OrderKPIService;
use App\Services\DeliveryKPIService;
use App\Services\InvoiceKPIService;
use App\Services\PurchaseKPIService;
use App\Services\OrderLinesService;
use App\Services\QualityKPIService;
use App\Models\Workflow\OrderLines;
use App\Models\Admin\EstimatedBudgets;
use App\Models\Admin\Factory;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Deliverys;
use App\Models\Purchases\Purchases;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Times\TimesAbsence;
use App\Models\Workflow\Leads;
use App\Models\Mood;
use App\Services\Purchases\SubcontractShipments;
use App\Services\Quality\NonConformityImpact;
use App\Services\Receivables\InvoiceReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class KpiController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'verified', 'has.role', 'check.factory']);
    }

    /**
     * GET /kpi/recent/orders?limit=5
     *
     * Returns the N most recent orders with company, status and formatted price.
     * Shape: [{ id, code, statu, type, companies_id, companie_label,
     *           formatted_total_price, validity_date }]
     */
    public function recentOrders(Request $request)
    {
        $limit = min($request->integer('limit', 5), 20);

        $orders = Orders::with('companie:id,label')
            ->orderByDesc('id')
            ->take($limit)
            ->get()
            ->map(fn ($o) => [
                'id'                   => $o->id,
                'code'                 => $o->code,
                'label'                => $o->label,
                'statu'                => $o->statu,
                'type'                 => $o->type,
                'companies_id'         => $o->companies_id,
                'companie_label'       => $o->companie?->label,
                'formatted_total_price'=> $o->formatted_total_price,
                'validity_date'        => $o->validity_date,
            ]);

        return response()->json($orders);
    }

    /**
     * GET /kpi/recent/quotes?limit=5
     *
     * Returns the N most recent quotes with company, status and formatted price.
     * Shape: [{ id, code, statu, companies_id, companie_label,
     *           formatted_total_price, created_at_human }]
     */
    public function recentQuotes(Request $request)
    {
        $limit = min($request->integer('limit', 5), 20);

        $quotes = Quotes::with('companie:id,label')
            ->orderByDesc('id')
            ->take($limit)
            ->get()
            ->map(fn ($q) => [
                'id'                   => $q->id,
                'code'                 => $q->code,
                'statu'                => $q->statu,
                'companies_id'         => $q->companies_id,
                'companie_label'       => $q->companie?->label,
                'formatted_total_price'=> $q->formatted_total_price,
                'created_at_human'     => $q->GetPrettyCreatedAttribute(),
            ]);

        return response()->json($quotes);
    }

    /**
     * GET /kpi/delivery/board
     *
     * Returns incoming orders (≤ 2 days) and late orders with their overflow counts.
     * Shape:
     * {
     *   incoming: [{ orders_id, delivery_date, order: { id, code } }],
     *   incoming_more: int,   -- orders beyond the 10 shown (actually count - 4 per service)
     *   late:     [{ orders_id, delivery_date, order: { id, code } }],
     *   late_more: int,
     *   week:     [{ date, orders: [{ orders_id, code, companie_label, delivery_date, lines }], more }],
     * }
     */
    public function deliveryBoard(OrderLinesService $service)
    {
        $incoming = $service->getIncomingOrders(10);
        $late     = $service->getLateOrders(10);

        $serialize = fn ($lines) => $lines->map(fn ($line) => [
            'orders_id'     => $line->orders_id,
            'delivery_date' => $line->delivery_date,
            'order'         => $line->order ? [
                'id'   => $line->order->id,
                'code' => $line->order->code,
            ] : null,
        ])->values();

        return response()->json([
            'incoming'      => $serialize($incoming),
            'incoming_more' => $service->getIncomingOrdersCount(),
            'late'          => $serialize($late),
            'late_more'     => $service->getLateOrdersCount(),
            'week'          => $service->getWeekDeliveries(),
        ]);
    }

    /**
     * GET /kpi/quotes/rate?year=2026&company_id=42
     *
     * Returns quote counts grouped by status for a given year.
     * Shape: { year, data: [{ statu, QuoteCountRate }] }
     */
    public function quoteRate(Request $request, QuoteKPIService $service)
    {
        $year      = $request->integer('year', Carbon::now()->year);
        $companyId = $request->integer('company_id') ?: null;

        return response()->json([
            'year' => $year,
            'data' => $service->getQuotesDataRate($year, $companyId),
        ]);
    }

    /**
     * GET /kpi/orders/monthly?year=2026
     *
     * Returns monthly breakdown of orders, deliveries, invoices, purchases and target.
     * All series: [{ month: int, orderSum|purchaseSum: float }]
     * Target: { amount1..amount12 } (null if not configured)
     * Purchases: null if user lacks purchases-menu permission.
     *
     * Shape:
     * {
     *   year,
     *   orders:     [{ month, orderSum }],
     *   deliveries: [{ month, orderSum }],
     *   invoices:   [{ month, orderSum }],
     *   purchases:  [{ month, purchaseSum }] | null,
     *   target:     { amount1..amount12 }   | null,
     * }
     */
    public function ordersMonthly(
        Request         $request,
        OrderKPIService   $orders,
        DeliveryKPIService $deliveries,
        InvoiceKPIService  $invoices,
        PurchaseKPIService $purchases,
    ) {
        $factory  = app('Factory');
        $fiscal   = $factory?->getCurrentFiscalYear();
        $fiscalStart = $fiscal['start'] ?? Carbon::now()->startOfYear();
        $fiscalEnd   = $fiscal['end']   ?? Carbon::now()->endOfYear();
        $fiscalYearStartMonth = (int) ($factory?->fiscal_year_start_month ?? 1);

        $year   = (int) $fiscalStart->format('Y');
        $target = EstimatedBudgets::where('year', $request->integer('year', $year))->first();

        return response()->json([
            'year'                 => $year,
            'fiscalYearStartMonth' => $fiscalYearStartMonth,
            'orders'     => $orders->getOrderMonthlyRecap($year, null, $fiscalStart, $fiscalEnd),
            'deliveries' => $deliveries->getDeliveryMonthlyRecap($year, $fiscalStart, $fiscalEnd),
            'invoices'   => $invoices->getInvoiceMonthlyRecap($year, $fiscalStart, $fiscalEnd),
            'purchases'  => Gate::allows('purchases-menu')
                                ? $purchases->getPurchaseMonthlyRecap($year, $fiscalStart, $fiscalEnd)
                                : null,
            'target'     => $target,
        ]);
    }

    /**
     * GET /kpi/recent/invoices?limit=8
     */
    public function recentInvoices(Request $request)
    {
        $limit = min($request->integer('limit', 8), 20);

        return response()->json(
            Invoices::with('companie:id,label')
                ->where('invoice_type', 1)
                ->orderByDesc('id')
                ->take($limit)
                ->get()
                ->map(fn ($i) => [
                    'id'                    => $i->id,
                    'code'                  => $i->code,
                    'label'                 => $i->label,
                    'statu'                 => $i->statu,
                    'companies_id'          => $i->companies_id,
                    'companie_label'        => $i->companie?->label,
                    'formatted_total_price' => $i->formatted_total_price,
                    'created_at_human'      => $i->GetPrettyCreatedAttribute(),
                ])
        );
    }

    /**
     * GET /kpi/recent/deliveries?limit=8
     */
    public function recentDeliveries(Request $request)
    {
        $limit = min($request->integer('limit', 8), 20);

        return response()->json(
            Deliverys::with('companie:id,label')
                ->orderByDesc('id')
                ->take($limit)
                ->get()
                ->map(fn ($d) => [
                    'id'                    => $d->id,
                    'code'                  => $d->code,
                    'label'                 => $d->label,
                    'statu'                 => $d->statu,
                    'companies_id'          => $d->companies_id,
                    'companie_label'        => $d->companie?->label,
                    'formatted_total_price' => $d->formatted_total_price,
                    'created_at_human'      => $d->GetPrettyCreatedAttribute(),
                ])
        );
    }

    /**
     * GET /kpi/recent/purchases?limit=8
     * Retourne les commandes d'achat en attente de réception (statu 1, 2, 3)
     */
    public function recentPurchases(Request $request)
    {
        abort_unless(Gate::allows('purchases-menu'), 403);

        $limit = min($request->integer('limit', 8), 20);

        return response()->json(
            Purchases::with('companie:id,label')
                ->whereIn('statu', [1, 2, 3])
                ->orderByDesc('id')
                ->take($limit)
                ->get()
                ->map(fn ($p) => [
                    'id'                    => $p->id,
                    'code'                  => $p->code,
                    'statu'                 => $p->statu,
                    'companies_id'          => $p->companies_id,
                    'companie_label'        => $p->companie?->label,
                    'formatted_total_price' => $p->formatted_total_price,
                    'created_at_human'      => $p->GetPrettyCreatedAttribute(),
                ])
        );
    }

    /**
     * GET /kpi/top-clients
     * Top 5 clients par CA facturé (toutes années confondues)
     */
    public function topClients(InvoiceKPIService $service)
    {
        $clients = $service->getTopClients()->load('companie:id,label');

        return response()->json(
            $clients->map(fn ($c) => [
                'companies_id' => $c->companies_id,
                'total_amount' => (float) $c->total_amount,
                'companie'     => $c->companie ? ['label' => $c->companie->label] : null,
            ])
        );
    }

    /**
     * GET /kpi/nc-stats
     * Statistiques qualité : NC ouvertes, actions ouvertes, dérogations + taux interne/externe
     */
    public function ncStats(QualityKPIService $service)
    {
        $stats = $service->getGeneralStatistics();
        $rates = $service->getInternalExternalRates();

        return response()->json(array_merge($stats, [
            'internalNonConformityRate' => round($rates['internalNonConformityRate'], 1),
            'externalNonConformityRate' => round($rates['externalNonConformityRate'], 1),
        ]));
    }

    /**
     * GET /kpi/supplier-delays
     * Délai moyen de réception par fournisseur (trié par délai croissant)
     */
    public function supplierDelays(PurchaseKPIService $service)
    {
        abort_unless(Gate::allows('purchases-menu'), 403);

        return response()->json(
            $service->getAverageReceptionDelayBySupplier()->values()
        );
    }

    /**
     * GET /kpi/mood
     * Humeurs du jour : mon humeur + résumé équipe
     *
     * Shape: {
     *   myMood: 'happy'|'neutral'|'sad'|null,
     *   date:   '2026-04-11',
     *   team:   [{ user_id, name, mood }],
     *   counts: { happy: int, neutral: int, sad: int },
     * }
     */
    public function mood()
    {
        $date = now()->toDateString();

        $teamMoods = Mood::where('date', $date)
            ->with('user:id,name')
            ->get();

        $myMood = $teamMoods->firstWhere('user_id', Auth::id());

        $counts = [
            'happy'   => $teamMoods->where('mood', 'happy')->count(),
            'neutral' => $teamMoods->where('mood', 'neutral')->count(),
            'sad'     => $teamMoods->where('mood', 'sad')->count(),
        ];

        return response()->json([
            'myMood' => $myMood?->mood,
            'date'   => $date,
            'team'   => $teamMoods->map(fn ($m) => [
                'user_id' => $m->user_id,
                'name'    => $m->user?->name ?? '?',
                'mood'    => $m->mood,
            ])->values(),
            'counts' => $counts,
        ]);
    }

    /**
     * POST /kpi/mood
     * Enregistre ou met à jour l'humeur de l'utilisateur connecté pour aujourd'hui
     *
     * Body: { "mood": "happy"|"neutral"|"sad" }
     * Returns: same shape as GET /kpi/mood
     */
    public function setMood(Request $request)
    {
        $request->validate([
            'mood' => ['required', 'in:happy,neutral,sad'],
        ]);

        $date = now()->toDateString();

        Mood::updateOrCreate(
            ['user_id' => Auth::id(), 'date' => $date],
            ['mood' => $request->input('mood')]
        );

        return $this->mood();
    }

    /**
     * GET /kpi/otd
     * Taux de service OTD (On-Time Delivery) — livraisons à l'heure vs total livré
     */
    public function otd(OrderKPIService $service)
    {
        $total  = OrderLines::articles()->where('delivery_status', 3)->count();
        $onTime = OrderLines::articles()->where('delivery_status', 3)
            ->whereHas('DeliveryLines', function ($q) {
                $q->whereColumn('delivery_lines.created_at', '<=', 'order_lines.delivery_date');
            })->count();

        $rate = $total > 0 ? round(($onTime / $total) * 100, 2) : 0;

        // Mesure par rapport à la date promise, servie À CÔTÉ de la mesure
        // historique (rate/onTime/total, inchangés) le temps de comparer les deux.
        return response()->json([
            'rate'     => $rate,
            'onTime'   => $onTime,
            'total'    => $total,
            'promised' => $service->getPromisedDateServiceRate(),
        ]);
    }

    /**
     * GET /kpi/invoice-reminders
     * Clients dont une facture échue attend une relance (niveau proposé), le plus en
     * retard d'abord. Lecture seule : l'envoi reste sur l'écran des relances.
     */
    public function invoiceReminders(InvoiceReminderService $service)
    {
        abort_unless(Gate::allows('invoices-menu'), 403);

        $overdue = $service->overdue();
        $toRemind = $overdue->whereNotNull('proposed_level');

        $companies = $toRemind->groupBy('companies_id')
            ->map(function ($invoices) {
                $highest = $invoices->sortByDesc('proposed_level')->first();

                return [
                    'companies_id'   => $highest['companies_id'],
                    'company_label'  => $highest['company_label'],
                    'invoices'       => $invoices->count(),
                    'balance'        => round((float) $invoices->sum('balance'), 2),
                    'days_late'      => (int) $invoices->max('days_late'),
                    'proposed_label' => $highest['proposed_label'],
                    'proposed_color' => $highest['proposed_color'],
                ];
            })
            ->sortByDesc('days_late')
            ->values();

        return response()->json([
            'overdue_total'   => round((float) $overdue->sum('balance'), 2),
            'to_remind_total' => round((float) $toRemind->sum('balance'), 2),
            'invoices'        => $toRemind->count(),
            'companies_count' => $companies->count(),
            'companies'       => $companies->take(8)->values(),
        ]);
    }

    /**
     * GET /kpi/non-quality-cost
     * Coût de non-qualité des 12 derniers mois, par mois (NonConformityImpact).
     */
    public function nonQualityCost(NonConformityImpact $impact)
    {
        abort_unless(Gate::allows('quality-menu'), 403);

        return response()->json($impact->nonQualityCosts(12, null, 3));
    }

    /**
     * GET /kpi/subcontracting
     * Pièces encore chez les sous-traitants (bons d'envoi envoyés − réceptions),
     * retours en retard d'abord.
     */
    public function subcontracting(SubcontractShipments $shipments)
    {
        abort_unless(Gate::allows('purchases-menu'), 403);

        $rows = $shipments->outstanding()
            ->sortBy(fn ($r) => [$r['late'] ? 0 : 1, $r['planned_return_date']?->timestamp ?? PHP_INT_MAX])
            ->values();

        return response()->json([
            'pieces'    => (int) $rows->sum('at_supplier'),
            'suppliers' => $rows->pluck('companies_id')->unique()->count(),
            'late'      => $rows->where('late', true)->count(),
            'rows'      => $rows->take(8)->map(fn ($r) => [
                'supplier'            => $r['supplier'],
                'of_code'             => $r['of_code'],
                'order_code'          => $r['order_code'],
                'orders_id'           => $r['orders_id'],
                'task_label'          => $r['task_label'],
                'at_supplier'         => $r['at_supplier'],
                'planned_return_date' => $r['planned_return_date']?->toDateString(),
                'late'                => $r['late'],
            ])->values(),
        ]);
    }

    /**
     * GET /kpi/my-tasks
     * Tâches de la GTD attribuées à l'utilisateur (principal ou second), non terminées,
     * par priorité puis échéance.
     */
    public function myTasks()
    {
        $userId = Auth::id();
        $doneIds = Status::all()
            ->filter(fn ($s) => in_array(mb_strtolower((string) $s->title), ['finished', 'done', 'completed'], true))
            ->pluck('id');

        $query = Task::query()
            ->whereNull('quote_lines_id')
            ->whereNull('order_lines_id')
            ->whereNull('products_id')
            ->whereNull('sub_assembly_id')
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('secondary_user_id', $userId))
            ->where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', $doneIds));

        $total = (clone $query)->count();
        $today = Carbon::today();

        $tasks = $query->with('status:id,title')
            ->orderBy('priority')
            ->orderByRaw('due_date IS NULL, due_date')
            ->take(10)
            ->get(['id', 'label', 'priority', 'due_date', 'status_id'])
            ->map(fn ($t) => [
                'id'       => $t->id,
                'label'    => $t->label,
                'priority' => $t->priority,
                'due_date' => $t->due_date?->toDateString(),
                'late'     => $t->due_date !== null && $t->due_date->lt($today),
                'status'   => $t->status?->title,
            ]);

        return response()->json([
            'total'      => $total,
            'tasks'      => $tasks,
            'priorities' => Task::priorityLabels(),
        ]);
    }

    /**
     * GET /kpi/late-orders
     * Commandes dont une ligne n'est pas livrée à sa date, les plus en retard d'abord.
     * Shape: { total, orders: [{ orders_id, code, companie_label, delivery_date, days_late, late_lines }] }
     */
    public function lateOrders(OrderLinesService $service)
    {
        return response()->json($service->getLateOrdersSummary(10));
    }

    /**
     * GET /kpi/my-quotes
     * Devis envoyés dont l'utilisateur est responsable, en attente de réponse ;
     * ceux qui expirent le plus tôt d'abord.
     */
    public function myQuotes()
    {
        abort_unless(Gate::allows('quotes-menu'), 403);

        $query = Quotes::where('user_id', Auth::id())->where('statu', 2);
        $total = (clone $query)->count();
        $today = Carbon::today();

        $quotes = $query->with('companie:id,label')
            ->orderByRaw('validity_date IS NULL, validity_date')
            ->take(8)
            ->get()
            ->map(function ($q) use ($today) {
                $validity = $q->validity_date ? Carbon::parse($q->validity_date)->startOfDay() : null;

                return [
                    'id'             => $q->id,
                    'code'           => $q->code,
                    'label'          => $q->label,
                    'companie_label' => $q->companie?->label,
                    'validity_date'  => $validity?->toDateString(),
                    'days_left'      => $validity ? (int) $today->diffInDays($validity, false) : null,
                ];
            });

        return response()->json(['total' => $total, 'quotes' => $quotes]);
    }

    /**
     * GET /kpi/my-leads
     * Pistes nouvelles attribuées à l'utilisateur, les plus anciennes d'abord.
     */
    public function myLeads()
    {
        abort_unless(Gate::allows('leads-menu'), 403);

        $query = Leads::where('user_id', Auth::id())->where('statu', 1);
        $total = (clone $query)->count();

        $leads = $query->with('companie:id,label')
            ->orderByRaw('COALESCE(received_at, created_at)')
            ->take(8)
            ->get()
            ->map(function ($l) {
                $received = $l->received_at ?? $l->created_at;

                return [
                    'id'             => $l->id,
                    'subject'        => $l->subject,
                    'companie_label' => $l->companie?->label,
                    'received_at'    => $received?->toDateString(),
                    'age_days'       => $received ? (int) $received->copy()->startOfDay()->diffInDays(Carbon::today()) : null,
                ];
            });

        return response()->json(['total' => $total, 'leads' => $leads]);
    }

    /**
     * GET /kpi/absences-to-validate
     * Demandes d'absence à valider : toutes pour les RH, celles de son équipe directe
     * (users.supervisor_id) pour un responsable. Jamais les siennes.
     */
    public function absencesToValidate()
    {
        $user = Auth::user();
        $isHr = $user->can('human-resources-menu');

        $query = TimesAbsence::where('statu', 1)
            ->where('user_id', '!=', $user->id)
            ->when(! $isHr, fn ($q) => $q->whereHas('User', fn ($u) => $u->where('supervisor_id', $user->id)));

        $total = (clone $query)->count();

        $absences = $query->with(['User:id,name', 'leaveType:id,label'])
            ->orderBy('start_date')
            ->take(8)
            ->get()
            ->map(fn ($a) => [
                'id'         => $a->id,
                'user'       => $a->User?->name,
                'type'       => $a->leaveType?->label,
                'start_date' => $a->start_date,
                'end_date'   => $a->end_date,
                'days_count' => $a->days_count !== null ? (float) $a->days_count : null,
            ]);

        return response()->json([
            'total'    => $total,
            'absences' => $absences,
            // Les RH valident depuis l'écran Temps, un responsable depuis son profil.
            'url'      => $isHr ? route('times') : route('user.profile', ['id' => $user->id]) . '#LeaveRequest',
        ]);
    }
}

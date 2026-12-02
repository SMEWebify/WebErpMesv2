<?php

namespace App\Services\AI\Tools;

use App\Services\Purchases\SupplierAcknowledgement;
use App\Services\Purchases\SupplierOnTimeDelivery;
use App\Services\Purchases\SupplierQualification;
use App\Services\Purchases\SupplierReceiptRating;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Outil achats de l'assistant : retards, AR manquants, reste à recevoir, comparaison
 * des fournisseurs et des offres d'une consultation.
 *
 * Lecture seule. Réutilise les calculs des écrans (date de référence des retards,
 * note glissante, taux à l'heure, liste « sans AR ») pour que l'assistant dise la
 * même chose qu'eux. Aucune coordonnée de contact n'est renvoyée : une relance se
 * rédige à partir des lignes, l'acheteur l'envoie lui-même.
 *
 * Nombre de requêtes constant pour chaque vue.
 */
class PurchaseQueryTool
{
    public const VIEWS = ['late_lines', 'missing_ack', 'open_lines', 'supplier_scores', 'rfq_comparison'];

    private const MAX_LIMIT = 50;

    /** Commande en cours (pas encore passée) et annulée : rien n'est attendu du fournisseur. */
    private const NOT_EXPECTED_STATUSES = [1, 5];

    private const STATUTS = [
        1 => 'En cours',
        2 => 'Commandée',
        3 => 'Partiellement reçue',
        4 => 'Reçue',
        5 => 'Annulée',
    ];

    public function __construct(
        private readonly SupplierAcknowledgement $acknowledgement,
        private readonly SupplierOnTimeDelivery $onTime,
        private readonly SupplierReceiptRating $rating,
        private readonly SupplierQualification $qualification,
    ) {}

    public function fetch(string $view, ?string $supplier = null, ?string $reference = null, int $limit = 15): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));

        if (! in_array($view, self::VIEWS, true)) {
            return ['error' => 'Vue inconnue : ' . $view . '. Vues possibles : ' . implode(', ', self::VIEWS) . '.'];
        }

        $supplierIds = null;
        if ($supplier !== null && trim($supplier) !== '') {
            $supplierIds = $this->supplierIds(trim($supplier));
            if ($supplierIds === []) {
                return ['found' => false, 'message' => "Aucun fournisseur ne correspond à « {$supplier} »."];
            }
        }

        return match ($view) {
            'late_lines'      => $this->lines($supplierIds, $limit, lateOnly: true),
            'open_lines'      => $this->lines($supplierIds, $limit, lateOnly: false),
            'missing_ack'     => $this->missingAck($supplierIds, $limit),
            'supplier_scores' => $this->supplierScores($supplierIds, $limit),
            'rfq_comparison'  => $this->rfqComparison($reference, $limit),
        };
    }

    /**
     * Lignes d'achat pas entièrement reçues (même règle que l'écran « En attente de
     * réception »), sur des commandes passées et non annulées. En retard = date de
     * référence (confirmée par l'AR, sinon demandée) avant aujourd'hui.
     */
    private function lines(?array $supplierIds, int $limit, bool $lateOnly): array
    {
        $reference = SupplierAcknowledgement::REFERENCE_SQL;
        $today = now()->toDateString();

        $rows = DB::table('purchase_lines')
            ->join('purchases', 'purchases.id', '=', 'purchase_lines.purchases_id')
            ->leftJoin('companies', 'companies.id', '=', 'purchases.companies_id')
            ->whereNull('purchase_lines.deleted_at')
            ->whereNull('purchases.deleted_at')
            ->whereNotIn('purchases.statu', self::NOT_EXPECTED_STATUSES)
            ->whereColumn('purchase_lines.receipt_qty', '<', 'purchase_lines.qty')
            ->when($supplierIds !== null, fn ($q) => $q->whereIn('purchases.companies_id', $supplierIds))
            ->when($lateOnly, fn ($q) => $q->whereRaw("{$reference} < ?", [$today]))
            ->orderByRaw("CASE WHEN {$reference} IS NULL THEN 1 ELSE 0 END")
            ->orderByRaw($reference)
            ->limit($limit + 1)
            ->get([
                'purchase_lines.code',
                'purchase_lines.label',
                'purchase_lines.qty',
                'purchase_lines.receipt_qty',
                'purchase_lines.delivery_date',
                'purchase_lines.confirmed_delivery_date',
                'purchase_lines.supplier_ack_at',
                'purchases.id as purchase_id',
                'purchases.code as purchase_code',
                'purchases.statu',
                'companies.code as supplier_code',
                'companies.label as supplier_label',
            ]);

        if ($rows->isEmpty()) {
            return ['found' => false, 'message' => $lateOnly
                ? 'Aucune livraison fournisseur en retard.'
                : 'Aucune ligne d\'achat en attente de réception.'];
        }

        $truncated = $rows->count() > $limit;
        $todayDate = Carbon::parse($today);

        return [
            'found'     => true,
            'count'     => min($rows->count(), $limit),
            'truncated' => $truncated,
            'note'      => 'Date de référence = date confirmée par le fournisseur (AR), sinon date demandée.',
            'lines'     => $rows->take($limit)->map(function ($row) use ($todayDate) {
                $referenceDate = SupplierAcknowledgement::referenceDate($row);

                return [
                    'purchase'        => $row->purchase_code,
                    'statut'          => self::STATUTS[(int) $row->statu] ?? "Statut {$row->statu}",
                    'supplier'        => $this->supplierName($row->supplier_code, $row->supplier_label),
                    'code'            => $row->code,
                    'label'           => $row->label,
                    'qty_ordered'     => (float) $row->qty,
                    'qty_received'    => (float) $row->receipt_qty,
                    'qty_remaining'   => (float) $row->qty - (float) $row->receipt_qty,
                    'requested_date'  => $this->date($row->delivery_date),
                    'confirmed_date'  => $this->date($row->confirmed_delivery_date),
                    'acknowledged'    => $row->supplier_ack_at !== null,
                    'days_late'       => $referenceDate && Carbon::parse($referenceDate)->lt($todayDate)
                        ? (int) Carbon::parse($referenceDate)->diffInDays($todayDate)
                        : 0,
                    'url'             => route('purchases.show', ['id' => $row->purchase_id]),
                ];
            })->values()->all(),
        ];
    }

    /** Commandes passées depuis N jours dont une ligne attend l'AR du fournisseur. */
    private function missingAck(?array $supplierIds, int $limit): array
    {
        $query = $this->acknowledgement->overdueQuery()
            ->when($supplierIds !== null, fn ($q) => $q->whereIn('purchases.companies_id', $supplierIds));

        $list = $this->acknowledgement->overdueList();
        if ($supplierIds !== null) {
            $ids = $query->pluck('purchases.id')->flip();
            $list = $list->filter(fn (array $row) => isset($ids[$row['id']]))->values();
        }

        if ($list->isEmpty()) {
            return ['found' => false, 'message' => 'Aucune commande n\'attend d\'accusé de réception.'];
        }

        return [
            'found'     => true,
            'count'     => min($list->count(), $limit),
            'truncated' => $list->count() > $limit,
            'note'      => "Commandes passées depuis au moins {$this->acknowledgement->overdueDays()} jours avec une ligne sans AR.",
            'purchases' => $list->take($limit)->map(fn (array $row) => [
                'purchase'             => $row['code'],
                'label'                => $row['label'],
                'supplier'             => $row['supplier'],
                'statut'               => self::STATUTS[$row['statu']] ?? "Statut {$row['statu']}",
                'ordered_at'           => $this->date($row['ordered_at']),
                'days_without_ack'     => $row['days'],
                'awaiting_lines_count' => $row['awaiting_lines_count'],
                'lines_count'          => $row['lines_count'],
                'next_delivery_date'   => $this->date($row['next_delivery_date']),
                'url'                  => $row['url'],
            ])->values()->all(),
        ];
    }

    /**
     * Note glissante et taux de livraison à l'heure par fournisseur, moins ponctuels
     * d'abord. État de qualification seulement si l'option est active (comme à l'écran).
     */
    private function supplierScores(?array $supplierIds, int $limit): array
    {
        $ratings = $this->rating->rolling($supplierIds);
        $onTime = $this->onTime->summary($supplierIds);

        $ids = $ratings->keys()->merge($onTime['suppliers']->keys())->unique()->values();
        if ($ids->isEmpty()) {
            return ['found' => false, 'message' => 'Aucune réception ni évaluation fournisseur sur la période.'];
        }

        $companies = DB::table('companies')->whereIn('id', $ids->all())->get(['id', 'code', 'label'])->keyBy('id');
        $qualification = $this->qualification->statusMap($ids->all());

        $suppliers = $ids->map(function (int $id) use ($ratings, $onTime, $companies, $qualification) {
            $rating = $ratings->get($id);
            $delivery = $onTime['suppliers']->get($id);
            $company = $companies->get($id);

            return array_filter([
                'supplier'           => $this->supplierName($company?->code, $company?->label),
                'rating_out_of_5'    => $rating['rating'] ?? null,
                'quality'            => $rating['quality'] ?? null,
                'logistics'          => $rating['logistics'] ?? null,
                'service'            => $rating['service'] ?? null,
                'ratings_count'      => $rating['ratings_count'] ?? 0,
                'nc_receipts'        => $rating['nc_receipts'] ?? 0,
                'on_time_rate'       => $delivery['rate'] ?? null,
                'lines_on_time'      => $delivery['on_time'] ?? 0,
                'lines_late'         => $delivery['late'] ?? 0,
                'lines_undated'      => $delivery['undated'] ?? 0,
                'qualification'      => $qualification[$id] ?? null,
                'url'                => route('companies.show', ['id' => $id]),
            ], fn ($value) => $value !== null);
        })
            // Moins ponctuel d'abord, puis moins bien noté ; sans mesure en fin de liste
            ->sortBy(fn (array $row) => [
                $row['on_time_rate'] ?? 1000,
                $row['rating_out_of_5'] ?? 1000,
            ])
            ->values();

        return [
            'found'     => true,
            'count'     => min($suppliers->count(), $limit),
            'truncated' => $suppliers->count() > $limit,
            'period'    => [
                'since'          => $onTime['global']['since'],
                'window_months'  => $onTime['global']['window_months'],
                'tolerance_days' => $onTime['global']['tolerance_days'],
            ],
            'global_on_time_rate' => $onTime['global']['rate'],
            'note'      => 'Note sur 5 (qualité, logistique, service), réception non conforme comptée en qualité. '
                . 'Taux à l\'heure : lignes entièrement reçues, dernière réception ≤ date confirmée (sinon demandée) + tolérance.',
            'suppliers' => $suppliers->take($limit)->all(),
        ];
    }

    /**
     * Offres d'une consultation (groupe de demandes de prix), dernier indice de chaque
     * offre seulement. Sans référence : les dernières consultations.
     */
    private function rfqComparison(?string $reference, int $limit): array
    {
        $reference = $reference !== null ? trim($reference) : '';

        if ($reference === '') {
            return $this->recentRfqGroups($limit);
        }

        $group = DB::table('purchase_rfq_groups')
            ->where('code', 'like', "%{$reference}%")
            ->orWhere('label', 'like', "%{$reference}%")
            ->orderByDesc('id')
            ->first(['id', 'code', 'label']);

        $quotationIds = null;
        if ($group === null) {
            // Code d'une demande de prix : sa consultation, sinon elle seule
            $quotation = DB::table('purchases_quotations')
                ->whereNull('deleted_at')
                ->where('code', 'like', "%{$reference}%")
                ->orderByDesc('id')
                ->first(['id', 'rfq_group_id']);

            if ($quotation === null) {
                return ['found' => false, 'message' => "Aucune consultation ni demande de prix ne correspond à « {$reference} »."];
            }

            if ($quotation->rfq_group_id) {
                $group = DB::table('purchase_rfq_groups')->where('id', $quotation->rfq_group_id)->first(['id', 'code', 'label']);
            } else {
                $quotationIds = [(int) $quotation->id];
            }
        }

        $quotations = DB::table('purchases_quotations')
            ->leftJoin('companies', 'companies.id', '=', 'purchases_quotations.companies_id')
            ->whereNull('purchases_quotations.deleted_at')
            ->whereNull('purchases_quotations.superseded_at')
            ->when($group !== null, fn ($q) => $q->where('purchases_quotations.rfq_group_id', $group->id))
            ->when($quotationIds !== null, fn ($q) => $q->whereIn('purchases_quotations.id', $quotationIds))
            ->get([
                'purchases_quotations.id',
                'purchases_quotations.code',
                'purchases_quotations.statu',
                'purchases_quotations.supplier_offer_reference',
                'purchases_quotations.supplier_offer_revision',
                'purchases_quotations.supplier_offer_validity',
                'companies.code as supplier_code',
                'companies.label as supplier_label',
            ])
            ->keyBy('id');

        if ($quotations->isEmpty()) {
            return ['found' => false, 'message' => 'Cette consultation n\'a aucune offre en cours.'];
        }

        $lines = DB::table('purchase_quotation_lines')
            ->whereNull('deleted_at')
            ->whereIn('purchases_quotation_id', $quotations->keys()->all())
            ->orderBy('ordre')
            ->orderBy('id')
            ->get([
                'id', 'purchases_quotation_id', 'tasks_id', 'product_id', 'code', 'label',
                'qty_to_order', 'unit_price', 'total_price', 'lead_time_days', 'retained_at',
            ]);

        // Même regroupement que l'écran de comparaison : une opération, sinon un article
        $groups = $lines->groupBy(fn ($line) => $line->tasks_id ? 'task-' . $line->tasks_id
            : ($line->product_id ? 'product-' . $line->product_id : 'line-' . $line->id));

        $items = $groups->take($limit)->map(function (Collection $offers) use ($quotations) {
            $first = $offers->first();
            $priced = $offers->filter(fn ($line) => (float) $line->unit_price > 0);
            $best = $priced->sortBy(fn ($line) => (float) $line->unit_price)->first();

            return [
                'label'   => $first->label ?? $first->code,
                'qty'     => (float) $first->qty_to_order,
                'offers'  => $offers->map(fn ($line) => [
                    'supplier'       => $this->quotationSupplier($quotations->get($line->purchases_quotation_id)),
                    'unit_price'     => (float) $line->unit_price,
                    'total_price'    => (float) $line->total_price,
                    'lead_time_days' => $line->lead_time_days !== null ? (int) $line->lead_time_days : null,
                    'retained'       => $line->retained_at !== null,
                ])->values()->all(),
                'lowest_unit_price_supplier' => $best
                    ? $this->quotationSupplier($quotations->get($best->purchases_quotation_id))
                    : null,
            ];
        })->values();

        $totals = $lines->groupBy('purchases_quotation_id')
            ->map(fn (Collection $rows) => round((float) $rows->sum('total_price'), 2));

        return [
            'found'       => true,
            'rfq'         => $group ? trim($group->code . ' - ' . $group->label, ' -') : null,
            'compare_url' => $group ? route('purchases.quotations.compare', ['group' => $group->id]) : null,
            'note'        => 'Prix hors taxes. Seul le dernier indice de chaque offre fournisseur est comparé ; prix à 0 = pas encore chiffré.',
            'quotations'  => $quotations->map(fn ($quotation) => [
                'code'           => $quotation->code,
                'supplier'       => $this->quotationSupplier($quotation),
                'offer'          => trim(($quotation->supplier_offer_reference ?? '') . ' ' . ($quotation->supplier_offer_revision ? 'ind. ' . $quotation->supplier_offer_revision : '')) ?: null,
                'valid_until'    => $this->date($quotation->supplier_offer_validity),
                'total'          => $totals->get($quotation->id, 0.0),
                'url'            => route('purchases.quotations.show', ['id' => $quotation->id]),
            ])->values()->all(),
            'lines'          => $items->all(),
            'lines_truncated' => $groups->count() > $limit,
        ];
    }

    private function recentRfqGroups(int $limit): array
    {
        $groups = DB::table('purchase_rfq_groups')
            ->leftJoin('purchases_quotations', fn ($join) => $join
                ->on('purchases_quotations.rfq_group_id', '=', 'purchase_rfq_groups.id')
                ->whereNull('purchases_quotations.deleted_at')
                ->whereNull('purchases_quotations.superseded_at'))
            ->groupBy('purchase_rfq_groups.id', 'purchase_rfq_groups.code', 'purchase_rfq_groups.label', 'purchase_rfq_groups.created_at')
            ->orderByDesc('purchase_rfq_groups.created_at')
            ->limit($limit)
            ->get([
                'purchase_rfq_groups.id',
                'purchase_rfq_groups.code',
                'purchase_rfq_groups.label',
                'purchase_rfq_groups.created_at',
                DB::raw('COUNT(purchases_quotations.id) AS offers_count'),
            ]);

        if ($groups->isEmpty()) {
            return ['found' => false, 'message' => 'Aucune consultation fournisseurs.'];
        }

        return [
            'found'   => true,
            'message' => 'Aucune consultation précisée : voici les dernières. Rappeler l\'outil avec `reference` = code de la consultation ou de la demande de prix.',
            'rfq_groups' => $groups->map(fn ($group) => [
                'code'         => $group->code,
                'label'        => $group->label,
                'created_at'   => $this->date($group->created_at),
                'offers_count' => (int) $group->offers_count,
                'compare_url'  => route('purchases.quotations.compare', ['group' => $group->id]),
            ])->all(),
        ];
    }

    /** @return int[] */
    private function supplierIds(string $search): array
    {
        return DB::table('companies')
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('label', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
            ->limit(20)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function quotationSupplier(?object $quotation): ?string
    {
        return $quotation ? $this->supplierName($quotation->supplier_code, $quotation->supplier_label) : null;
    }

    private function supplierName(?string $code, ?string $label): ?string
    {
        $name = trim(($code ?? '') . ' - ' . ($label ?? ''), ' -');

        return $name !== '' ? $name : null;
    }

    private function date(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->format('d/m/Y') : null;
    }

    /** Définition JSON Schema pour Claude */
    public static function definition(): array
    {
        return [
            'name'        => 'get_purchasing',
            'description' => 'Données achats de l\'ERP, en lecture seule. Choisir la vue : '
                . '`late_lines` = livraisons fournisseurs en retard ; '
                . '`missing_ack` = commandes d\'achat sans accusé de réception du fournisseur ; '
                . '`open_lines` = tout ce qui reste à recevoir ; '
                . '`supplier_scores` = comparer les fournisseurs (note sur 5, taux de livraison à l\'heure), moins ponctuels d\'abord ; '
                . '`rfq_comparison` = comparer les offres d\'une consultation (prix, délais), dernier indice de chaque offre. '
                . 'Ne renvoie aucune coordonnée de contact : pour une relance, rédiger le texte à partir des lignes, l\'acheteur l\'envoie lui-même.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'view' => [
                        'type'        => 'string',
                        'enum'        => self::VIEWS,
                        'description' => 'Vue à renvoyer.',
                    ],
                    'supplier' => [
                        'type'        => 'string',
                        'description' => 'Nom ou code (ou partie) du fournisseur. Filtre late_lines, missing_ack, open_lines et supplier_scores.',
                    ],
                    'reference' => [
                        'type'        => 'string',
                        'description' => 'Pour rfq_comparison : code ou libellé de la consultation, ou code d\'une demande de prix. Omettre pour lister les dernières consultations.',
                    ],
                    'limit' => [
                        'type'        => 'integer',
                        'description' => 'Nombre maximum de résultats (défaut 15, max 50).',
                        'default'     => 15,
                    ],
                ],
                'required' => ['view'],
            ],
        ];
    }
}

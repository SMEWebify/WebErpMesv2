<?php

namespace App\Services\AI\Tools;

use App\Models\Purchases\PurchaseReceipt;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Orders;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Outil Journal quotidien.
 *
 * Agrège en une seule requête les événements de la veille :
 *  - Nouvelles commandes clients reçues
 *  - Bons de livraison créés/expédiés
 *  - Réceptions d'achat enregistrées
 */
class DailyJournalTool
{
    /** Permission de menu exigée par section (une section non autorisée est omise). */
    public const SECTION_PERMISSIONS = [
        'orders'    => 'orders-menu',
        'deliverys' => 'deliverys-menu',
        'receipts'  => 'purchases-menu',
    ];

    /**
     * @param  string|null  $date  Date cible au format YYYY-MM-DD (défaut : hier)
     */
    public function fetch(?string $date = null): array
    {
        $target = $date
            ? Carbon::parse($date)->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $end = $target->copy()->endOfDay();

        $journal = [
            'date' => $target->locale('fr')->isoFormat('dddd D MMMM YYYY'),
        ];

        foreach (self::SECTION_PERMISSIONS as $section => $permission) {
            if (Gate::allows($permission)) {
                $journal[$section] = match ($section) {
                    'orders'    => $this->newOrders($target, $end),
                    'deliverys' => $this->deliverys($target, $end),
                    'receipts'  => $this->receipts($target, $end),
                };
            }
        }

        return $journal;
    }

    // ─── Nouvelles commandes ───────────────────────────────────────────────────

    private function newOrders(Carbon $start, Carbon $end): array
    {
        $rows = Orders::with(['companie:id,label', 'contact:id,first_name,name'])
            ->select(['id', 'code', 'label', 'statu', 'companies_id', 'companies_contacts_id', 'validity_date', 'created_at'])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at')
            ->get();

        if ($rows->isEmpty()) {
            return ['count' => 0, 'items' => []];
        }

        return [
            'count' => $rows->count(),
            'items' => $rows->map(fn ($o) => [
                'code'           => $o->code,
                'label'          => $o->label,
                'client'         => $o->companie?->label,
                'contact'        => $o->contact
                    ? trim($o->contact->first_name . ' ' . $o->contact->name)
                    : null,
                'validity_date'  => $o->validity_date
                    ? Carbon::parse($o->validity_date)->format('d/m/Y')
                    : null,
                'url'            => ToolLinks::to("orders/{$o->id}"),
            ])->toArray(),
        ];
    }

    // ─── Bons de livraison ─────────────────────────────────────────────────────

    private function deliverys(Carbon $start, Carbon $end): array
    {
        $rows = Deliverys::with(['companie:id,label', 'Orders:id,code'])
            ->select(['id', 'code', 'label', 'statu', 'companies_id', 'order_id', 'created_at'])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at')
            ->get();

        if ($rows->isEmpty()) {
            return ['count' => 0, 'items' => []];
        }

        $statuts = [
            1 => 'Brouillon',
            2 => 'Expédié',
            3 => 'Livré',
            4 => 'Annulé',
        ];

        return [
            'count' => $rows->count(),
            'items' => $rows->map(fn ($d) => [
                'code'    => $d->code,
                'label'   => $d->label,
                'statut'  => $statuts[$d->statu] ?? "Statut {$d->statu}",
                'client'  => $d->companie?->label,
                'commande' => $d->Orders?->code,
                'url'     => ToolLinks::to("deliverys/{$d->id}"),
            ])->toArray(),
        ];
    }

    // ─── Réceptions d'achat ────────────────────────────────────────────────────

    private function receipts(Carbon $start, Carbon $end): array
    {
        $rows = PurchaseReceipt::with(['companie:id,label'])
            ->select(['id', 'code', 'label', 'statu', 'companies_id', 'delivery_note_number', 'created_at'])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at')
            ->get();

        if ($rows->isEmpty()) {
            return ['count' => 0, 'items' => []];
        }

        $statuts = [
            1 => 'En attente',
            2 => 'Reçu',
            3 => 'Contrôlé',
            4 => 'Litige',
        ];

        return [
            'count' => $rows->count(),
            'items' => $rows->map(fn ($r) => [
                'code'                => $r->code,
                'label'               => $r->label,
                'statut'              => $statuts[$r->statu] ?? "Statut {$r->statu}",
                'fournisseur'         => $r->companie?->label,
                'delivery_note_number' => $r->delivery_note_number,
                'url'                 => ToolLinks::to("purchases/receipt/{$r->id}"),
            ])->toArray(),
        ];
    }

    // ─── Définition JSON Schema pour Claude ───────────────────────────────────

    public static function definition(): array
    {
        return [
            'name'        => 'get_daily_journal',
            'description' => 'Génère le journal quotidien de l\'ERP : nouvelles commandes clients reçues, bons de livraison créés, et réceptions d\'achat enregistrées. Si `date` est fourni, retourne les données de ce jour ; sinon retourne les données de la veille.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'date' => [
                        'type'        => 'string',
                        'description' => 'Date cible au format YYYY-MM-DD. Omettez pour obtenir les données de la veille.',
                    ],
                ],
                'required' => [],
            ],
        ];
    }
}

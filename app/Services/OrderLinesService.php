<?php

namespace App\Services;

use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use Carbon\Carbon;

class OrderLinesService
{
    /**
     * Récupère les commandes à livrer dans les 2 prochains jours à partir des lignes de commande.
     */
    public function getIncomingOrders($limit = 10)
    {
        return OrderLines::where([
                ['delivery_date', '>=', Carbon::now()->toDateString()],
                ['delivery_date', '<=', Carbon::now()->addDays(2)->toDateString()],
            ])
            ->where('delivery_status', '<', 3)
            ->whereHas('order', function ($q) {
                $q->whereNotIn('statu', [5, 6]);
            })
            ->groupBy('orders_id')
            ->orderBy('id', 'desc')
            ->take($limit)
            ->get();
    }

    /**
     * Récupère le nombre de commandes à livrer sous 2 jours (excédant 4)
     */
    public function getIncomingOrdersCount()
    {
        $count = OrderLines::where([
                ['delivery_date', '>', Carbon::now()->toDateString()],
                ['delivery_date', '<', Carbon::now()->addDays(2)->toDateString()],
            ])
            ->where('delivery_status', '<', 3)
            ->whereHas('order', function ($q) {
                $q->whereNotIn('statu', [5, 6]);
            })
            ->groupBy('orders_id')
            ->count();

        return max($count - 4, 0);
    }

    /**
     * Livraisons des 5 prochains jours ouvrés (aujourd'hui compris), une colonne par jour.
     *
     * Une ligne datée d'un samedi ou d'un dimanche tombe dans la colonne du jour ouvré
     * suivant (elle garde sa date). Une commande apparaît une fois par jour, avec le nombre
     * de ses lignes à livrer ce jour-là.
     *
     * @return array<int, array{date: string, orders: array<int, array>, more: int}>
     */
    public function getWeekDeliveries(int $days = 5, int $perDay = 8): array
    {
        $today = Carbon::today();
        $columns = [];
        $day = $today->copy();
        while (count($columns) < $days) {
            if (! $day->isWeekend()) {
                $columns[] = $day->toDateString();
            }
            $day->addDay();
        }

        $lines = OrderLines::with('order.companie')
            ->whereBetween('delivery_date', [$today->toDateString(), end($columns)])
            ->where('delivery_status', '<', 3)
            ->whereHas('order', function ($q) {
                $q->whereNotIn('statu', [5, 6]);
            })
            ->orderBy('delivery_date')
            ->orderBy('orders_id')
            ->get(['id', 'orders_id', 'delivery_date']);

        $byDay = array_fill_keys($columns, []);
        foreach ($lines as $line) {
            $date = Carbon::parse($line->delivery_date)->toDateString();
            $column = collect($columns)->first(fn ($c) => $c >= $date) ?? end($columns);

            $entry = &$byDay[$column][$line->orders_id];
            if ($entry === null) {
                $entry = [
                    'orders_id'      => $line->orders_id,
                    'code'           => $line->order?->code ?? '#' . $line->orders_id,
                    'companie_label' => $line->order?->companie?->label,
                    'delivery_date'  => $date,
                    'lines'          => 0,
                ];
            }
            $entry['lines']++;
            unset($entry);
        }

        return array_map(fn ($date) => [
            'date'   => $date,
            'orders' => array_slice(array_values($byDay[$date]), 0, $perDay),
            'more'   => max(count($byDay[$date]) - $perDay, 0),
        ], $columns);
    }

    /**
     * Récupère les commandes en retard à partir des lignes de commande.
     */
    public function getLateOrders($limit = 10)
    {
        return OrderLines::where('delivery_date', '<', Carbon::now()->toDateString())
            ->where('delivery_status', '<', 3)
            ->whereHas('order', function ($q) {
                $q->whereNotIn('statu', [5, 6]);
            })
            ->groupBy('orders_id')
            ->orderBy('id', 'desc')
            ->take($limit)
            ->get();
    }

    /**
     * Commandes en retard, une ligne par commande, les plus en retard d'abord :
     * date de livraison la plus ancienne non tenue, nombre de lignes en retard, jours de retard.
     *
     * @return array{total: int, orders: array<int, array>}
     */
    public function getLateOrdersSummary(int $limit = 10): array
    {
        $today = Carbon::today();

        $query = OrderLines::query()
            ->where('delivery_date', '<', $today->toDateString())
            ->where('delivery_status', '<', 3)
            ->whereHas('order', function ($q) {
                $q->whereNotIn('statu', [5, 6]);
            });

        $total = (clone $query)->distinct()->count('orders_id');

        $rows = $query
            ->selectRaw('orders_id, MIN(delivery_date) as oldest_date, COUNT(*) as late_lines')
            ->groupBy('orders_id')
            ->orderBy('oldest_date')
            ->orderBy('orders_id')
            ->take($limit)
            ->get();

        $orders = Orders::with('companie:id,label')
            ->whereIn('id', $rows->pluck('orders_id'))
            ->get(['id', 'code', 'companies_id'])
            ->keyBy('id');

        return [
            'total'  => $total,
            'orders' => $rows->map(function ($row) use ($orders, $today) {
                $order = $orders->get($row->orders_id);
                $date = Carbon::parse($row->oldest_date)->startOfDay();

                return [
                    'orders_id'      => $row->orders_id,
                    'code'           => $order?->code ?? '#' . $row->orders_id,
                    'companie_label' => $order?->companie?->label,
                    'delivery_date'  => $date->toDateString(),
                    'days_late'      => (int) $date->diffInDays($today),
                    'late_lines'     => (int) $row->late_lines,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Récupère le nombre de commandes en retard (excédant 4)
     */
    public function getLateOrdersCount()
    {
        $count = OrderLines::where('delivery_date', '<', Carbon::now()->toDateString())
            ->where('delivery_status', '<', 3)
            ->whereHas('order', function ($q) {
                $q->whereNotIn('statu', [5, 6]);
            })
            ->groupBy('orders_id')
            ->count();

        return max($count - 4, 0);
    }

    /**
     * Récupère les commandes prêtes à partir des lignes de commande.
     */
    public function getReadyOrders($limit = 10)
    {
        return OrderLines::where('tasks_status', '=', 4)
            ->groupBy('orders_id')
            ->orderBy('id', 'desc')
            ->take($limit)
            ->get();
    }
}

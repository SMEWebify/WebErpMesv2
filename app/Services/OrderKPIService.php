<?php

namespace App\Services;

use Carbon\Carbon;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Deliverys;
use Illuminate\Support\Facades\DB;
use App\Models\Workflow\OrderLines;
use App\Models\Planning\Task;
use Illuminate\Support\Facades\Cache;

class OrderKPIService
{

    /**
    * Calculates the percentage of orders fully delivered for the current year.
    *
    * An order is considered fully delivered if the delivered quantity (`delivered_qty`)
    * is greater than or equal to the ordered quantity (`qty`) for all associated order lines.
    *
    * @return float The percentage of orders delivered for the current year.
    */
    public function getDeliveredOrdersPercentage()
    {
        $cacheKey = 'delivered_orders_percentage_' . now()->year;
        return Cache::remember($cacheKey, now()->addMinutes(10), function () {
            $totalOrders = OrderLines::articles()->whereYear('created_at', now()->year)
                ->whereHas('order', fn ($q) => $q->where('statu', '!=', 0))
                ->count();

            if ($totalOrders === 0) {
                return 0;
            }

            $deliveredOrders = OrderLines::articles()->whereYear('created_at', now()->year)
                ->whereHas('order', fn ($q) => $q->where('statu', '!=', 0))
                ->where('delivery_status', '=', 3)
                ->count();

            return round(($deliveredOrders / $totalOrders) * 100, 2);
        });
    }

    /**
    * Calculates the percentage of orders that are fully invoiced for the current year.
    *
    * An order is considered fully invoiced if all of its order lines
    * have an `invoice_status` of 5, meaning that the line has been fully invoiced.
    *
    * @return float The percentage of orders that are invoiced for the current year.
    */
    public function getInvoicedOrdersPercentage()
    {
        $cacheKey = 'invoiced_orders_percentage_' . now()->year;
        return Cache::remember($cacheKey, now()->addMinutes(10), function () {
            $totalOrders = OrderLines::articles()->whereYear('created_at', now()->year)
                ->whereHas('order', fn ($q) => $q->where('statu', '!=', 0))
                ->count();

            if ($totalOrders === 0) {
                return 0;
            }

            $invoicedOrders = OrderLines::articles()->whereYear('created_at', now()->year)
                ->whereHas('order', fn ($q) => $q->where('statu', '!=', 0))
                ->where('invoice_status', 3)
                ->count();

            return round(($invoicedOrders / $totalOrders) * 100,2);
        });
    }

    /**
    * Get the number of backorders for the current year.
    *
    * An order is considered backordered if the expected delivery date
    * has passed and it has not yet been fully delivered (delivered quantity < ordered quantity).
    *
    * @return int The number of backorders for the current year.
    */
    public function getLateOrdersCount()
    {
        $cacheKey = 'late_orders_count_' . now()->year;
        return Cache::remember($cacheKey, now()->addMinutes(10), function () {
            return Orders::whereYear('created_at', now()->year)
                ->whereNotIn('statu', [0, 6])
                ->whereHas('orderLines', function ($query) {
                    $query->where('delivery_status', 1)
                          ->where('delivery_date', '<', now());
                })->count();
        });
    }

    /**
    * Retrieve all orders that have quantities still to be delivered for the current year.
    *
    * An order is considered to have a pending delivery if statu != 3
    *
     * @return int  of orders with pending deliveries for the current year.
    */
    public function getPendingDeliveries()
    {
        return Cache::remember('pending_deliveries_' . now()->year, now()->addMinutes(10), function () {
            return Orders::whereNotIn('statu', [0, 3])->count();
        });
    }

    /**
     * Retrieves the monthly summary of orders for the current year, filtered by company.
     *
     * @param int $year
     * @param int|null $companyId
     * @return \Illuminate\Support\Collection
     */
    public function getOrderMonthlyRecap($year, $companyId = null, ?Carbon $start = null, ?Carbon $end = null)
    {
        $cacheKey = $start
            ? 'order_monthly_recap_fiscal_' . $start->format('Ymd') . '_company_' . ($companyId ?? 'all')
            : 'order_monthly_recap_' . $year . '_company_' . ($companyId ?? 'all');

        return Cache::remember($cacheKey, now()->addHours(1), function () use ($year, $companyId, $start, $end) {
            $query = DB::table('order_lines')
                ->selectRaw('
                    MONTH(delivery_date) AS month,
                    SUM((selling_price * qty)-(selling_price * qty)*(discount/100)) AS orderSum
                ')
                ->join('orders', function ($join) {
                    $join->on('order_lines.orders_id', '=', 'orders.id')
                        ->where('orders.type', '=', 1)
                        ->whereNotIn('orders.statu', [0, 6]);
                });

            if ($start && $end) {
                $query->whereBetween('order_lines.created_at', [$start->startOfDay(), $end->endOfDay()]);
            } else {
                $query->whereYear('order_lines.created_at', $year);
            }

            $query->groupByRaw('MONTH(order_lines.delivery_date)');

            if ($companyId) {
                $query->where('orders.companies_id', $companyId);
            }

            return $query->get();
        });
    }

    /**
     * Retrieves the monthly summary of order for the last year.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getOrderMonthlyRecapPreviousYear($year, ?Carbon $start = null, ?Carbon $end = null)
    {
        $lastyear = $year - 1;
        $cacheKey = $start
            ? 'order_monthly_recap_fiscal_prev_' . $start->format('Ymd')
            : 'order_monthly_recap_lastyear_' . $lastyear;

        return Cache::remember($cacheKey, now()->addHours(1), function () use ($lastyear, $start, $end) {
            $query = DB::table('order_lines')
                        ->selectRaw('
                            MONTH(delivery_date) AS month,
                            SUM((selling_price * qty)-(selling_price * qty)*(discount/100)) AS orderSum
                        ')
                        ->join('orders', function ($join) {
                            $join->on('order_lines.orders_id', '=', 'orders.id')
                                ->where('orders.type', '=', 1)
                                ->whereNotIn('orders.statu', [0, 6]);
                        });

            if ($start && $end) {
                $query->whereBetween('order_lines.created_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);
            } else {
                $query->whereYear('order_lines.created_at', $lastyear);
            }

            return $query->groupByRaw('MONTH(order_lines.delivery_date)')->get();
        });
    }

    /**
     * Retrieves the monthly summary of order for the current month.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getOrderMonthlyRemainingToDelivery($month ,$year)
    {
        $cacheKey = 'order_remaining_delivery_' . $month .'_'.  $year;
        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($year, $month) {
            $result = DB::table('order_lines')
                        ->selectRaw('
                            FLOOR(SUM((selling_price * delivered_remaining_qty)-(selling_price * delivered_remaining_qty)*(discount/100))) AS orderSum
                        ')
                        ->whereYear('delivery_date', '=', $year)
                        ->whereMonth('delivery_date', $month)
                        ->groupByRaw('MONTH(delivery_date) ')
                        ->first();

            if (!$result || $result->orderSum === null) {
                return (object) ['orderSum' => 0];
            }

            return $result;
        });
    }

    /**
     * Retrieves the monthly summary of order for the current month.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getOrderMonthlyRemainingToInvoice($companyId = null)
    {
        $cacheKey = 'order_remaining_invoice_' . now()->year . '_company_' . ($companyId ?? 'all');
        
        return Cache::remember($cacheKey, now()->addMinutes(1), function () use ($companyId) {
            $query = DB::table('order_lines')
                        ->selectRaw('
                            FLOOR(SUM((selling_price * invoiced_remaining_qty)-(selling_price * invoiced_remaining_qty)*(discount/100))) AS orderSum
                        ')
                        ->join('orders', 'order_lines.orders_id', '=', 'orders.id');

                        $query->where('orders.statu', '!=', 0)
                              ->where(function ($subQuery) {
                                  $subQuery->where('order_lines.invoice_status', 1)
                                           ->orWhere('order_lines.invoice_status', 2);
                              });

                        if ($companyId) {
                            $query->where('orders.companies_id', $companyId);
                        }

                        $result = $query->first();

                        if (!$result || $result->orderSum === null) {
                            return (object) ['orderSum' => 0];
                        }

                        return $result;
        });
    }

    /**
     * Retrieves the monthly summary of orders remaining to invoice for a given month.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getOrderMonthlyRemainingToInvoiceByMonth($month, $year, $companyId = null)
    {
        $cacheKey = 'order_remaining_invoice_' . $year . '_month_' . $month . '_company_' . ($companyId ?? 'all');

        return Cache::remember($cacheKey, now()->addMinutes(1), function () use ($companyId, $month, $year) {
            $query = DB::table('order_lines')
                        ->selectRaw('
                            FLOOR(SUM((selling_price * invoiced_remaining_qty)-(selling_price * invoiced_remaining_qty)*(discount/100))) AS orderSum
                        ')
                        ->join('orders', 'order_lines.orders_id', '=', 'orders.id');

                        $query->where('orders.statu', '!=', 0)
                              ->where(function ($subQuery) {
                                  $subQuery->where('order_lines.invoice_status', 1)
                                           ->orWhere('order_lines.invoice_status', 2);
                              })
                              ->whereYear('order_lines.delivery_date', $year)
                              ->whereMonth('order_lines.delivery_date', $month);

                        if ($companyId) {
                            $query->where('orders.companies_id', $companyId);
                        }

                        $result = $query->first();

                        if (!$result || $result->orderSum === null) {
                            return (object) ['orderSum' => 0];
                        }

                        return $result;
        });
    }

    /**
     * Retrieves the forecast total for the next months starting from a date.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getOrderForecastNextMonths($months = 3, $startDate = null)
    {
        $startDate = $startDate ? Carbon::parse($startDate)->startOfMonth() : now()->startOfMonth();
        $endDate = (clone $startDate)->addMonths($months)->endOfMonth();
        $cacheKey = 'order_forecast_next_months_' . $startDate->format('Y_m') . '_' . $months;

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($startDate, $endDate) {
            $result = DB::table('order_lines')
                        ->selectRaw('
                            ROUND(SUM((selling_price * qty)-(selling_price * qty)*(discount/100)),2) AS orderSum
                        ')
                        ->join('orders', function ($join) {
                            $join->on('order_lines.orders_id', '=', 'orders.id')
                                ->where('orders.type', '=', 1)
                                ->whereNotIn('orders.statu', [0, 6]);
                        })
                        ->whereIn('delivery_status', [1, 2])
                        ->whereBetween('order_lines.delivery_date', [
                            $startDate->toDateString(),
                            $endDate->toDateString()
                        ])
                        ->first();

            if (!$result || $result->orderSum === null) {
                return (object) ['orderSum' => 0];
            }

            return $result;
        });
    }

    /**
     * Retrieves the total amount summary of order for the comming current year.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getOrderTotalForCast($year)
    {
        $cacheKey = 'order_total_forcast_' . now()->year;
        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($year) {
            return DB::table('order_lines')
                        ->selectRaw('
                            ROUND(SUM((selling_price * qty)-(selling_price * qty)*(discount/100)),2) AS orderTotalForCast
                        ')
                        ->leftJoin('orders', function($join) {
                            $join->on('order_lines.orders_id', '=', 'orders.id')
                                ->where('orders.type', '=', 1)
                                ->where('orders.statu', '!=', 6);
                        })
                        ->where('delivery_status', '=', 1)
                        ->orWhere('delivery_status', '=', 2)
                        ->whereYear('order_lines.delivery_date', $year)
                        ->get();
        });
    }

    /**
     * Retrieves the rate of grouped orders by status.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getOrdersDataRate()
    {
        return Cache::remember('orders_data_rate_' . now()->year, now()->addHours(1), function () {
            return DB::table('orders')
                ->select('statu', DB::raw('count(*) as OrderCountRate'))
                ->whereNull('deleted_at')
                ->whereNotIn('statu', [0, 6])
                ->groupBy('statu')
                ->get();
        });
    }

    /**
    * Calculate the order completion rate for the current year.
    *
    * An order is considered completed if all of its lines are fully delivered.
    *
    * @return float The order completion rate in percentage.
    */
    public function getOrderCompletionRate()
    {
        $totalOrders = Orders::whereYear('created_at', now()->year)->count();
        
        if ($totalOrders === 0) {
            return 0;
        }

        $completedOrders = Orders::whereYear('created_at', now()->year)
            ->where('statu', 3)
            ->count();

        return ($completedOrders / $totalOrders) * 100;
    }

    /**
    * Calculate the average processing time of an order for the current year.
    *
    * The processing time is the difference between the order creation date
    * and the date of the last associated delivery.
    *
    * @return float The average processing time in days.
    */
    public function getAverageOrderProcessingTime()
    {
        $cacheKey = 'average_order_processing_time_' . now()->year;
        return Cache::remember($cacheKey, now()->addHours(1), function () {
            $orders = Orders::whereYear('created_at', now()->year)
                ->whereHas('orderLines', function($query) {
                    $query->whereColumn('delivered_qty', '>=', 'qty');
                })->get();

            if ($orders->isEmpty()) {
                return 0;
            }

            $totalDays = $orders->map(function($order) {
                $lastDeliveryDate = Deliverys::where('order_id', $order->id)
                    ->latest('created_at')
                    ->value('created_at');
                
                return $lastDeliveryDate ? $lastDeliveryDate->diffInDays($order->created_at) : 0;
            })->sum();

            return $totalDays / $orders->count(); 
        });
    }

    /**
    * Retrieve customers sorted by order volume for the current year.
    *
    * @param int $limit The number of customers to retrieve (default 5).
    * @return \Illuminate\Database\Eloquent\Collection Collection of customers sorted by order volume.
    */
    public function getTopCustomersByOrderVolume($limit = 5)
    {
        $cacheKey = 'order_top_customers_' . now()->year . '_limit_' . $limit;
        return Cache::remember($cacheKey, now()->addHours(1), function () use ($limit) {
            return Orders::select('companies_id', DB::raw('COUNT(*) as order_count'))
                            ->whereYear('created_at', now()->year)
                            ->whereNull('deleted_at')
                            ->whereNotIn('statu', [0, 6])
                            ->groupBy('companies_id')
                            ->orderBy('order_count', 'desc')
                            ->take($limit)
                            ->with('companie:id,label,code')
                            ->get();
        });
    }

    /**
    * Get the number of pending orders for the current year.
    *
    * An order is pending if it is not fully delivered and the remaining quantity to be delivered is > 0.
    *
    * @return int The number of pending orders.
    */
    public function getPendingOrdersCount()
    {
        return Orders::whereYear('created_at', now()->year)->whereNotIn('statu', [0, 3, 6])->count();
    }

    /**
    * Get the number of pending orders for a specific company for the current year.
    *
    * An order is pending if it has at least one order line that is not fully delivered.
    *
    * @param int $companyId
    * @return int The number of pending orders for the company.
    */
    public function getPendingOrdersCountForCompany(int $companyId)
    {
        $cacheKey = 'pending_orders_count_' . now()->year . '_company_' . $companyId;

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($companyId) {
            return Orders::where('companies_id', $companyId)
                ->whereYear('created_at', now()->year)
                ->whereHas('orderLines', function ($query) {
                    $query->whereIn('delivery_status', [1, 2]);
                })
                ->count();
        });
    }

    /**
    * Calculate the Service Rate.
    *
    * The Service Rate is calculated by dividing the number of requests (order lines)
    * fulfilled on time (those with a delivery date less than or equal to the
    * expected date) by the total number of requests, then multiplying the result by 100
    *
    * @param int|null $companyId
    * @return float Service Rate as a percentage
    */
    public function getServiceRate($companyId = null)
    {
        $cacheKey = 'service_rate_' . now()->year . '_company_' . ($companyId ?? 'all');
        return Cache::remember($cacheKey, now()->addHours(1), function () use ($companyId) {
            $totalOrderLinesQuery = OrderLines::articles()->where('delivery_status', 3);

            $onTimeDeliveriesQuery = OrderLines::articles()->where('delivery_status', 3)
                ->whereHas('DeliveryLines', function ($query) {
                    $query->whereColumn('delivery_lines.created_at', '<=', 'order_lines.delivery_date');
                });

            if ($companyId) {
                $totalOrderLinesQuery->whereHas('order', function ($query) use ($companyId) {
                    $query->where('companies_id', $companyId);
                });

                $onTimeDeliveriesQuery->whereHas('order', function ($query) use ($companyId) {
                    $query->where('companies_id', $companyId);
                });
            }

            $totalOrderLines = $totalOrderLinesQuery->count();
            $onTimeDeliveries = $onTimeDeliveriesQuery->count();

            if ($totalOrderLines === 0) {
                return 0; // Éviter la division par zéro
            }

            $serviceRate = round(($onTimeDeliveries / $totalOrderLines) * 100,2);

            return $serviceRate;
        });
    }

    /**
     * Taux de service mesuré par rapport à la date PROMISE au client
     * (promised_delivery_date), et non à la dernière date saisie.
     *
     * Mêmes règles que getServiceRate() / KpiController::otd() pour que les
     * deux mesures se comparent : lignes article livrées (delivery_status 3),
     * à l'heure si au moins une ligne de BL est créée au plus tard à la date
     * de référence. Seule la date de référence change.
     *
     * Une ligne sans date promise (antérieure à la colonne, pas encore reprise
     * par wem:orders:backfill-promised-dates) retombe sur delivery_date ; elle
     * est comptée dans `fallback` pour que l'écart reste visible.
     *
     * @return array{rate: float, onTime: int, total: int, fallback: int}
     */
    public function getPromisedDateServiceRate($companyId = null): array
    {
        $delivered = function () use ($companyId) {
            $query = OrderLines::articles()->where('order_lines.delivery_status', 3);
            if ($companyId) {
                $query->whereHas('order', fn ($q) => $q->where('companies_id', $companyId));
            }

            return $query;
        };

        $total    = $delivered()->count();
        $fallback = $delivered()->whereNull('order_lines.promised_delivery_date')->count();
        $onTime   = $delivered()
            ->whereHas('DeliveryLines', function ($query) {
                $query->whereRaw('delivery_lines.created_at <= COALESCE(order_lines.promised_delivery_date, order_lines.delivery_date)');
            })
            ->count();

        return [
            'rate'     => $total > 0 ? round(($onTime / $total) * 100, 2) : 0,
            'onTime'   => $onTime,
            'total'    => $total,
            'fallback' => $fallback,
        ];
    }

    /**
     * Calculate the average processing cost of a customer's orders for a given period and service.
     *
     * This method filters orders by company and date range, retrieves the related tasks for the
     * specified service, sums their realized costs, then divides by the number of orders.
     * The result is cached like other KPIs.
     *
     * @param int $companyId   The ID of the customer company.
     * @param Carbon $start    The start date of the period.
     * @param Carbon $end      The end date of the period.
     * @param int $serviceId   The ID of the service.
     * @return float           The average processing cost per order, or 0 if no orders are found.
     */
    public function getCustomerProcessingCost(int $companyId, Carbon $start, Carbon $end, int $serviceId)
    {
        $cacheKey = 'customer_processing_cost_' . $companyId . '_' . $start->toDateString() . '_' . $end->toDateString() . '_' . $serviceId;

        return Cache::remember($cacheKey, now()->addHours(1), function () use ($companyId, $start, $end, $serviceId) {
            $orderCount = Orders::where('companies_id', $companyId)
                                ->whereBetween('created_at', [$start, $end])
                                ->count();

            if ($orderCount === 0) {
                return 0;
            }

            // Phase 7 : inclure aussi les tâches rangées sous un sous-ensemble
            // descendant (multi-niveau). On résout d'abord les lignes du client
            // dans la fenêtre, puis tous les sous-ensembles qui en descendent
            // via la CTE récursive.
            $orderLineIds = \App\Models\Workflow\OrderLines::query()
                ->whereHas('order', function ($query) use ($companyId, $start, $end) {
                    $query->where('companies_id', $companyId)
                          ->whereBetween('created_at', [$start, $end]);
                })
                ->pluck('id')->all();
            $subAssemblyIds = empty($orderLineIds) ? [] :
                app(\App\Services\Planning\SubAssemblyTree::class)
                    ->descendantIds('order_lines_id', $orderLineIds);

            $tasks = Task::where('methods_services_id', $serviceId)
                        ->where(function ($q) use ($orderLineIds, $subAssemblyIds) {
                            $q->whereIn('order_lines_id', $orderLineIds);
                            if (!empty($subAssemblyIds)) {
                                $q->orWhereIn('sub_assembly_id', $subAssemblyIds);
                            }
                        })
                        ->get();

            $totalCost = $tasks->sum(function (Task $task) {
                return $task->getTotalRealizedCost();
            });

            return $totalCost / $orderCount;
        });
    }

    /**
     * Calculates the average order price for a specific company or for all orders if no company ID is provided.
     * 
     * This function retrieves the valid orders either for a given company (if $companyId is provided) or for all orders
     * if no company is specified. It then calculates the total price for each order using the `OrderCalculatorService`
     * and returns the average order price.
     *
     * @param int|null $companyId The ID of the company for which to calculate the average order price. If null, the function calculates the average for all orders.
     * @return float The average price of the orders for the given company or all orders. Returns 0 if no orders are found.
     */
    public function getAverageOrderPriceAttribute($companyId = null)
    {
        $cacheKey = 'order_average_price_company_' . ($companyId ?? 'all');
        return Cache::remember($cacheKey, now()->addHours(1), function () use ($companyId) {
            $query = DB::table('orders')
                ->leftJoin('order_lines', 'order_lines.orders_id', '=', 'orders.id')
                ->leftJoin('accounting_vats', 'accounting_vats.id', '=', 'order_lines.accounting_vats_id')
                ->whereNull('orders.deleted_at')
                ->whereNotIn('orders.statu', [0, 6])
                ->selectRaw('orders.id, COALESCE(SUM(
                    order_lines.selling_price * order_lines.qty * (1 - order_lines.discount / 100) *
                    (1 + COALESCE(accounting_vats.rate, 0) / 100)
                ), 0) as order_total')
                ->groupBy('orders.id');

            if ($companyId) {
                $query->where('orders.companies_id', $companyId);
            }

            $result = $query->pluck('order_total');

            return $result->isEmpty() ? 0 : $result->avg();
        });
    }

    /**
     * Calculate the lead time for a given order.
     *
     * The lead time is the number of days between the order creation date
     * and the date of the last associated delivery.
     *
     * @param Orders $order The order for which to calculate the lead time.
     * @return int|null The lead time in days, or null if the order has no deliveries.
     */
    public function getLeadTime(Orders $order)
    {
        $lastDeliveryLine = $order->OrderLines->flatMap->DeliveryLines->sortByDesc('created_at')->first();

        if ($lastDeliveryLine && $order->created_at) {
            return Ceil(Carbon::parse($order->created_at)->diffInDays(Carbon::parse($lastDeliveryLine->created_at)));
        }

        return 'N/A';
    }
}

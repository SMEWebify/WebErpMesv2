<?php

namespace App\Services\Production;

use App\Models\User;
use App\Services\TaskKPIService;

/**
 * Accueil de l'écran tâche (bureau et atelier) : indicateurs, productivité, heures par
 * ressource et textes de l'écran React. Une seule liste de textes pour les deux écrans.
 */
class TaskStatusScreen
{
    public static function viewData(?User $user, TaskKPIService $taskKPIService): array
    {
        // Option « masquer les temps » : ni heures ni TRS sur l'accueil de l'écran tâche.
        $timesHidden = app(\App\Services\Production\ProductionTimesVisibility::class)->hiddenFor($user);
        $rawResourceHours = $timesHidden ? [] : $taskKPIService->getResourceHours();

        $kpi = [
            'tasksOpen'             => $taskKPIService->getOpenTasksCount(),
            'tasksInProgress'       => $taskKPIService->getInProgressTasksCount(),
            'tasksPending'          => $taskKPIService->getPendingTasksCount(),
            'tasksOngoing'          => $taskKPIService->getSuppliedTasksCount(),
            'tasksCompleted'        => $taskKPIService->getFinishedTasksCount(),
            'averageProcessingTime' => $timesHidden ? null : $taskKPIService->getAverageProcessingTime(),
            'totalProducedHours'    => $timesHidden ? null : $taskKPIService->getTotalProducedHoursCurrentMonth(),
            'averageTRS'            => $timesHidden ? null : $taskKPIService->getMonthlyAverageTRS(),
            'timesHidden'           => $timesHidden,
        ];

        $userProductivity = $taskKPIService->getUserProductivity()->values();

        $resourceHours = collect($rawResourceHours)
            ->map(fn ($hours, $name) => ['name' => $name, 'hours' => round($hours, 2)])
            ->values();

        $trans = [
            'search_task_trans_key'              => __('general_content.search_task_trans_key'),
            'current_count_task_trans_key'       => __('general_content.current_count_task_trans_key'),
            'total_hours_per_month_trans_key'    => __('general_content.total_hours_per_month_trans_key'),
            'goal_task_trans_key'                => __('general_content.goal_task_trans_key'),
            'open_trans_key'                     => __('general_content.open_trans_key'),
            'suspended_trans_key'                => __('general_content.suspended_trans_key'),
            'supplied_trans_key'                 => __('general_content.supplied_trans_key'),
            'finished_trans_key'                 => __('general_content.finished_trans_key'),
            'average_time_task_trans_key'        => __('general_content.average_time_task_trans_key'),
            'trs_per_month_trans_key'            => __('general_content.trs_per_month_trans_key'),
            'user_productivity_trans_key'        => __('general_content.user_productivity_trans_key'),
            'user_trans_key'                     => __('general_content.user_trans_key'),
            'task_count_trans_key'               => __('general_content.task_count_trans_key'),
            'total_hours_per_resource_trans_key' => __('general_content.total_hours_per_resource_trans_key'),
            'ressource_trans_key'                => __('general_content.ressource_trans_key'),
            'total_time_trans_key'               => __('general_content.total_time_trans_key'),
            // task detail
            'quote_task_trans_key'               => __('general_content.quote_task_trans_key'),
            'task_detail_trans_key'              => __('general_content.task_detail_trans_key'),
            'informations_trans_key'             => __('general_content.informations_trans_key'),
            'line_trans_key'                     => __('general_content.line_trans_key'),
            'finish_part_qty_trans_key'          => __('general_content.finish_part_qty_trans_key'),
            'bad_part_qty_trans_key'             => __('general_content.bad_part_qty_trans_key'),
            'net_production_qty_trans_key'       => __('general_content.net_production_qty_trans_key'),
            'statu_trans_key'                    => __('general_content.statu_trans_key'),
            'qty_trans_key'                      => __('general_content.qty_trans_key'),
            'cost_trans_key'                     => __('general_content.cost_trans_key'),
            'margin_trans_key'                   => __('general_content.margin_trans_key'),
            'price_trans_key'                    => __('general_content.price_trans_key'),
            'setting_time_trans_key'             => __('general_content.setting_time_trans_key'),
            'unit_time_trans_key'                => __('general_content.unit_time_trans_key'),
            'trs_trans_key'                      => __('general_content.trs_trans_key'),
            'progress_trans_key'                 => __('general_content.progress_trans_key'),
            'logs_activity_trans_key'            => __('general_content.logs_activity_trans_key'),
            'task_trans_key'                     => __('general_content.task_trans_key'),
            'component_trans_key'                => __('general_content.component_trans_key'),
            'play_trans_key'                     => __('general_content.play_trans_key'),
            'pause_trans_key'                    => __('general_content.pause_trans_key'),
            'end_trans_key'                      => __('general_content.end_trans_key'),
            'new_purchase_document_trans_key'    => __('general_content.new_purchase_document_trans_key'),
            'remove_from_stock_trans_key'        => __('general_content.remove_from_stock_trans_key'),
            'consumed_batches_trans_key'         => __('batches.consumed_batches'),
            'task_remnant_trans_key'             => __('stock_remnants.task_remnant'),
            'cut_declaration_link_trans_key'     => __('cut_declaration.title'),
            'task_remnant_hint_trans_key'        => __('stock_remnants.task_remnant_hint'),
            'task_remnant_length_trans_key'      => __('stock_remnants.length'),
            'task_remnant_hint_bar_trans_key'    => __('stock_remnants.remnants_hint_bar'),
            'heat_trans_key'                     => __('batches.heat_short'),
            'good_rejected_trans_key'            => __('general_content.good_rejected_trans_key'),
            'quantity_rejected_trans_key'        => __('general_content.quantity_rejected_trans_key'),
            'end_date_trans_key'                 => __('general_content.end_date_trans_key'),
            'select_ressource_trans_key'         => __('general_content.select_ressource_trans_key'),
            'user_choise_trans_key'              => __('general_content.user_choise_trans_key'),
            'labor_resource_trans_key'           => __('general_content.labor_resource_trans_key'),
            'new_non_conformitie_trans_key'      => __('general_content.new_non_conformitie_trans_key'),
            'drawing_trans_key'                  => __('general_content.drawing_trans_key'),
            'scheduling_trans_key'               => __('general_content.scheduling_trans_key'),
            'quality_trans_key'                  => __('general_content.quality_trans_key'),
            'no_data_trans_key'                  => __('general_content.no_data_trans_key'),
        ];

        return compact('kpi', 'userProductivity', 'resourceHours', 'trans');
    }
}

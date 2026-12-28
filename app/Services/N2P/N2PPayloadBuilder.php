<?php

namespace App\Services\N2P;

use Carbon\Carbon;
use Illuminate\Support\Arr;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Workflow\Orders;
use App\Models\Workflow\OrderLines;

class N2PPayloadBuilder
{
    /**
     * Prefix used to build a deterministic operation_code when task.code is empty.
     * The return channel (Task::resolveByExternalRef) recognises it to reverse-lookup.
     */
    public const OPERATION_CODE_FALLBACK_PREFIX = 'op-';

    public function build(Orders $order, array $settings): array
    {
        $jobs = [];
        $jobStatus = Arr::get($settings, 'n2p_job_status_on_send', 'released');
        $defaultPriority = (int) Arr::get($settings, 'n2p_priority_default', 3);
        $sendTasks = (bool) Arr::get($settings, 'n2p_send_tasks', true);

        // Un OF par article : une section ou un texte ne se fabrique pas.
        foreach ($order->OrderLines->filter->isArticle() as $orderLine) {
            $jobs[] = $this->buildJob($order, $orderLine, $jobStatus, $defaultPriority, $sendTasks);
        }

        return [
            'jobs' => array_values(array_filter($jobs)),
        ];
    }

    private function buildJob(Orders $order, OrderLines $orderLine, string $jobStatus, int $defaultPriority, bool $sendTasks): array
    {
        $priority = $this->clampPriority($order->priority ?? $defaultPriority);

        $dueDate = $orderLine->delivery_date ?? $order->validity_date ?? null;
        // Phase 8 : inclure aussi les tâches rangées sous un sous-ensemble descendant.
        // Sans ça, le MES recevait un OF tronqué (plannedStart/End faux, tasks[] partiel).
        $tasks = $this->allProductiveTasksForOrderLine($orderLine);
        $plannedStartAt = optional(
            $tasks
                ->filter(fn (Task $task) => (bool) $task->start_date)
                ->sortBy('start_date')
                ->first()
        )->start_date;
        $plannedEndAt = optional(
            $tasks
                ->filter(fn (Task $task) => (bool) $task->end_date)
                ->sortByDesc('end_date')
                ->first()
        )->end_date;

        $product = $orderLine->Product;
        $details = $orderLine->OrderLineDetails;
        $company = $order->companie;

        $job = [
            'of_code' => "OF" . $orderLine->id,
            'line_ref' => (string) $orderLine->getKey(),
            'status' => $this->resolveJobStatus($orderLine, $jobStatus),
            'priority' => $priority,
            'due_date' => $this->nullableDate($dueDate),
            "alias_erp" => $product?->code ?? $orderLine->code,
            'customer_code' => $company?->code,
            'customer_name' => $company?->label,
            'order_ref' => $order->code ?? null,
            "label"=> $orderLine->label,
            "cad_file_path"=> $details?->cad_file_path ?? $product?->cad_file_path,
            "cam_file_path"=> $details?->cam_file_path ?? $product?->cam_file_path,
            'picture_base64' => $this->pictureBase64($details?->picture, $product?->picture),
            'required_qty' => (float) $orderLine->qty,
            'product_ref' => $product?->code ?? $orderLine->code,
            'material' => $details?->material ?? $product?->material,
            'thickness' => $this->nullableNumber($details?->thickness ?? $product?->thickness),
            'bend_count' => $details?->bend_count ?? $product?->bend_count,
            'part_type' => $this->resolvePartType($orderLine, $details, $product),
            'dimension_x' => $this->nullableNumber($details?->x_size ?? $product?->x_size),
            'dimension_y' => $this->nullableNumber($details?->y_size ?? $product?->y_size),
            'dimension_z' => $this->nullableNumber($details?->z_size ?? $product?->z_size),
            'weight' => $this->nullableNumber($details?->weight ?? $product?->weight),
            'notes' => $orderLine->comment ?? $order->comment,
            'planned_start_at' => $this->nullableDateTime($plannedStartAt),
            'planned_end_at' => $this->nullableDateTime($plannedEndAt),
        ];

        // Bon pour fabrication : envoyé à chaque envoi tant que l'option est active
        // (le MES remet « pas de contrôle » si le champ manque), absent sinon.
        if (\App\Services\Production\ProductionRelease::enabled()) {
            $job['production_released'] = $orderLine->released_for_production_at !== null;
        }

        if (!$job['due_date']) {
            unset($job['due_date']);
        }

        if ($job['thickness'] === null) {
            unset($job['thickness']);
        }

        if (!$job['notes']) {
            unset($job['notes']);
        }


        if ($sendTasks) {
            $tasksPayload = $this->mapTasks($orderLine, $tasks);

            $job['tasks'] = $tasksPayload;
        }

        return array_filter($job, fn ($value) => !is_null($value) && $value !== '');
    }

    /**
     * Tâches productives (type 1 et 7) d'une ligne de commande, sous-ensembles
     * multi-niveau inclus. Shortcircuit si la ligne n'a aucun sous-ensemble.
     * Phase 8 — le MES Nest2Prod a besoin de l'arbre complet pour planifier.
     */
    private function allProductiveTasksForOrderLine(OrderLines $orderLine)
    {
        $direct = ($orderLine->Task ?? collect())->filter(fn (Task $t) => in_array((int) $t->type, [1, 7], true));

        $hasSA = \App\Models\Planning\SubAssembly::where('order_lines_id', $orderLine->id)->exists();
        if (! $hasSA) {
            return $direct;
        }

        $subAssemblyIds = app(\App\Services\Planning\SubAssemblyTree::class)
            ->descendantIds('order_lines_id', [$orderLine->id]);
        if (empty($subAssemblyIds)) {
            return $direct;
        }

        $nested = Task::whereIn('sub_assembly_id', $subAssemblyIds)
            ->whereIn('type', [1, 7])
            ->with(['service', 'MethodsTools'])
            ->get();
        // planned_time_min (TotalTime) : quantités en une requête par niveau
        Task::preloadLineQuantities($nested);

        return $direct->concat($nested);
    }

    private function mapTasks(OrderLines $orderLine, $tasks): array
    {
        return $tasks->map(function (Task $task) use ($orderLine) {
            $operationCode = self::operationCode($task);

            $plannedTimeMinutes = null;
            if ($task->seting_time !== null || $task->unit_time !== null) {
                $calculated = (int) max(0, round($task->TotalTime() * 60));
                $plannedTimeMinutes = $calculated > 0 ? $calculated : null;
            }

            $workcenterCode = $task->MethodsTools?->code ?? $task->service?->code;
            $requiredQty = $this->nullableNumber($task->qty ?? $task->qty_init ?? $orderLine->qty);

            return array_filter([
                'operation_code' => $operationCode,
                // Rang de l'opération dans la gamme : avec operation_code, désigne
                // la tâche sans ambiguïté (deux PLI sur une ligne). Lu par le MES
                // et repris dans les codes de scan N2P:{of}*{ligne}*{op}*{seq}.
                // Entier >= 1 exigé par le MES (422 sinon) ; absent, il prend la position.
                'seq' => (int) $task->ordre >= 1 ? (int) $task->ordre : null,
                'workcenter_code' => $workcenterCode,
                'planned_start_at' => $this->nullableDateTime($task->start_date),
                'planned_end_at' => $this->nullableDateTime($task->end_date),
                'status' => 'planned',
                'planned_time_min' => $plannedTimeMinutes,
                'required_qty' => $requiredQty,
            ], fn ($value) => !is_null($value) && $value !== '');
        })->values()->all();
    }

    /**
     * operation_code de la clé métier : code de la tâche, sinon du poste, sinon
     * « op-{id} ». Partagé avec les codes de scan (ScanCode) et relu par
     * Task::resolveByExternalRef().
     */
    public static function operationCode(Task $task): string
    {
        return (string) ($task->code
            ?: ($task->service?->code
                ?: self::OPERATION_CODE_FALLBACK_PREFIX . $task->getKey()));
    }

    private function clampPriority(?int $priority): int
    {
        $priority = $priority ?? 3;
        return max(1, min(5, $priority));
    }

    /**
     * Statut du job côté N2P dérivé de l'état de livraison ERP.
     *
     * OrderLines.delivery_status : 1=Non livrée, 2=Partielle, 3=Livrée.
     * Un OF entièrement livré remonte en 'completed' — N2P peut alors clôturer
     * son suivi. Une ligne partielle ou non livrée garde le statut par défaut
     * (metadata.job_status_on_send, 'released' de base) : N2P conserve son
     * propre cycle in_progress → completed piloté par les événements atelier.
     */
    private function resolveJobStatus(OrderLines $orderLine, string $default): string
    {
        return ((int) $orderLine->delivery_status === 3) ? 'completed' : $default;
    }

    private function nullableDate($date): ?string
    {
        if (!$date || $date === '') {
            return null;
        }

        if ($date instanceof \DateTimeInterface) {
            return Carbon::instance($date)->toDateString();
        }

        try {
            return Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullableDateTime($date): ?string
    {
        if (!$date || $date === '') {
            return null;
        }

        if ($date instanceof \DateTimeInterface) {
            return Carbon::instance($date)->format('Y-m-d H:i:s');
        }

        try {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullableNumber($number): ?float
    {
        if ($number === null || $number === '') {
            return null;
        }

        return (float) $number;
    }

    private function resolvePartType(OrderLines $orderLine, $details, $product): string
    {
        $explicit = $details?->part_type ?? $product?->part_type ?? null;
        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        if ($this->hasSubAssemblies($orderLine, $product)) {
            return 'Assembly';
        }

        $cadFile = $details?->cad_file_path ?? $product?->cad_file_path;
        $camFile = $details?->cam_file_path ?? $product?->cam_file_path;
        if ($this->isSymFile($camFile) || $this->isSymFile($cadFile)) {
            return 'SymbolPart';
        }

        if ($product instanceof Products && (int) $product->purchased === 1) {
            return 'StandardPart';
        }

        $thickness = $details?->thickness ?? $product?->thickness;
        if ((float) $thickness > 0 || !empty($cadFile) || !empty($camFile)) {
            return 'SymbolPart';
        }

        return 'StandardPart';
    }

    private function isSymFile(?string $path): bool
    {
        if (!is_string($path) || $path === '') {
            return false;
        }

        return str_ends_with(strtolower($path), '.sym');
    }

    private function hasSubAssemblies(OrderLines $orderLine, $product): bool
    {
        if ($orderLine->relationLoaded('SubAssembly')
            && $orderLine->getRelation('SubAssembly')?->isNotEmpty()) {
            return true;
        }

        if ($product instanceof Products
            && $product->relationLoaded('SubAssembly')
            && $product->getRelation('SubAssembly')?->isNotEmpty()) {
            return true;
        }

        return false;
    }

    private function pictureBase64(?string $detailPicture, ?string $productPicture): ?string
    {
        $candidates = array_filter([
            $detailPicture  ? public_path('images/order-lines/' . $detailPicture) : null,
            $detailPicture  ? public_path('images/quote-lines/' . $detailPicture) : null,
            $productPicture ? public_path('images/products/' . $productPicture)   : null,
        ]);

        foreach ($candidates as $path) {
            if (is_file($path)) {
                $data = @file_get_contents($path);
                if ($data !== false) {
                    return base64_encode($data);
                }
            }
        }

        return null;
    }
}

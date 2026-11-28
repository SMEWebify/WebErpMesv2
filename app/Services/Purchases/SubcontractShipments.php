<?php

namespace App\Services\Purchases;

use App\Events\TaskChangeStatu;
use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\SubcontractShipment;
use App\Models\Purchases\SubcontractShipmentLine;
use App\Models\User;
use App\Models\Workflow\OrderLineDetails;
use App\Services\DocumentCodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bons d'envoi au sous-traitant (opérations de type 7 : traitement de surface,
 * peinture, traitement thermique…). Seule porte d'écriture de
 * `subcontract_shipments` / `subcontract_shipment_lines`.
 *
 * - Une ligne = une tâche sous-traitée et sa ligne de commande d'achat chez ce
 *   fournisseur ; on n'envoie jamais plus que le commandé moins ce qui est déjà sur
 *   un bon (préparé ou envoyé).
 * - Envoyer fige les lignes et passe les tâches en « Outsourced » ; annuler un envoi
 *   rend aux tâches leur statut d'avant, tant qu'il ne reste rien d'autre chez le
 *   sous-traitant.
 * - Le retour reste la réception de la commande d'achat, **inchangée** : « chez le
 *   sous-traitant » = envoyé − reçu, calculé à la lecture, jamais stocké.
 */
class SubcontractShipments
{
    public const DOCUMENT_TYPE = 'subcontract-shipment';
    public const STATUS_OUTSOURCED = 'Outsourced';
    private const STATUS_FINISHED = 'Finished';
    /** Commande d'achat annulée : rien n'y est envoyé. */
    private const PURCHASE_CANCELLED = 5;

    public function __construct(private DocumentCodeGenerator $codes)
    {
    }

    /**
     * Bon en préparation pour un fournisseur ; depuis une commande d'achat, ses lignes
     * sous-traitées sont reprises avec ce qui reste à envoyer.
     *
     * Sans commande, le fournisseur doit avoir des pièces à envoyer : un bon vide ne se
     * remplirait jamais (son fournisseur ne se change pas).
     *
     * @throws SubcontractShipmentException commande ou fournisseur sans rien à envoyer
     */
    public function create(int $companyId, User $by, ?Purchases $purchase = null): SubcontractShipment
    {
        $candidates = $purchase ? $this->candidates((int) $purchase->companies_id, (int) $purchase->id) : collect();
        if ($purchase && $candidates->isEmpty()) {
            throw new SubcontractShipmentException(__('subcontracting.refused.nothing_to_ship'), 422);
        }
        if (! $purchase && $this->candidates($companyId)->isEmpty()) {
            throw new SubcontractShipmentException(__('subcontracting.refused.supplier_nothing_to_ship'), 422);
        }
        $companyId = $purchase ? (int) $purchase->companies_id : $companyId;

        return DB::transaction(function () use ($companyId, $by, $purchase, $candidates) {
            $shipment = new SubcontractShipment([
                'companies_id'           => $companyId,
                'companies_addresses_id' => $purchase?->companies_addresses_id ?: $this->defaultId(CompaniesAddresses::class, $companyId),
                'companies_contacts_id'  => $purchase?->companies_contacts_id ?: $this->defaultId(CompaniesContacts::class, $companyId),
                'user_id'                => $by->id,
            ]);
            $shipment->forceFill(['code' => $this->codes->generateDocumentCode(self::DOCUMENT_TYPE), 'statu' => SubcontractShipment::STATU_DRAFT]);
            $shipment->save();

            $ordre = 10;
            foreach ($candidates as $candidate) {
                $shipment->lines()->create([
                    'tasks_id'         => $candidate['task_id'],
                    'purchase_line_id' => $candidate['purchase_line_id'],
                    'ordre'            => $ordre,
                    'qty'              => $candidate['remaining'],
                    'weight_kg'        => $this->weightFor($candidate['unit_weight'], $candidate['remaining']),
                ]);
                $ordre += 10;
            }

            return $shipment;
        });
    }

    /**
     * En-tête : adresse, contact, transporteur, retour prévu. Reste modifiable après
     * l'envoi (le n° de suivi est souvent connu ensuite), pas après une annulation.
     *
     * @throws SubcontractShipmentException bon annulé (409), adresse ou contact d'un autre tiers
     */
    public function update(SubcontractShipment $shipment, array $data): SubcontractShipment
    {
        if ($shipment->isCancelled()) {
            throw new SubcontractShipmentException(__('subcontracting.refused.cancelled'), 409);
        }

        $clean = [];
        foreach (SubcontractShipment::EDITABLE as $field) {
            if (array_key_exists($field, $data)) {
                $value = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
                $clean[$field] = $value === '' ? null : $value;
            }
        }
        foreach (['companies_addresses_id' => CompaniesAddresses::class, 'companies_contacts_id' => CompaniesContacts::class] as $field => $model) {
            if (! empty($clean[$field]) && (int) $model::whereKey($clean[$field])->value('companies_id') !== (int) $shipment->companies_id) {
                throw new SubcontractShipmentException(__('subcontracting.refused.other_company'), 422);
            }
        }

        $shipment->fill($clean)->save();

        return $shipment;
    }

    /**
     * @throws SubcontractShipmentException bon envoyé (409), ligne d'achat non proposée,
     *         opération déjà sur le bon, quantité au-delà du reste à envoyer
     */
    public function addLine(SubcontractShipment $shipment, int $purchaseLineId, int $qty, ?float $weight = null, ?string $comment = null): SubcontractShipmentLine
    {
        $this->assertDraft($shipment);

        $candidate = $this->candidates((int) $shipment->companies_id)->firstWhere('purchase_line_id', $purchaseLineId);
        if ($candidate === null) {
            throw new SubcontractShipmentException(__('subcontracting.refused.not_candidate'), 422);
        }
        if ($shipment->lines()->where('tasks_id', $candidate['task_id'])->exists()) {
            throw new SubcontractShipmentException(__('subcontracting.refused.task_already_on_shipment'), 422);
        }
        $this->assertQty($qty, $candidate['remaining']);

        return $shipment->lines()->create([
            'tasks_id'         => $candidate['task_id'],
            'purchase_line_id' => $purchaseLineId,
            'ordre'            => ((int) $shipment->lines()->max('ordre')) + 10,
            'qty'              => $qty,
            'weight_kg'        => $weight ?? $this->weightFor($candidate['unit_weight'], $qty),
            'comment'          => filled($comment) ? trim($comment) : null,
        ]);
    }

    /**
     * @throws SubcontractShipmentException bon envoyé (409), quantité au-delà du reste à envoyer
     */
    public function updateLine(SubcontractShipmentLine $line, int $qty, ?float $weight, ?string $comment): SubcontractShipmentLine
    {
        $this->assertDraft($line->shipment);
        $this->assertQty($qty, $this->remainingFor($line->purchaseLine, $line->subcontract_shipment_id));

        $line->fill(['qty' => $qty, 'weight_kg' => $weight, 'comment' => filled($comment) ? trim($comment) : null])->save();

        return $line;
    }

    /** @throws SubcontractShipmentException bon envoyé (409) */
    public function removeLine(SubcontractShipmentLine $line): void
    {
        $this->assertDraft($line->shipment);
        $line->delete();
    }

    /** Un bon en préparation se supprime ; envoyé, il s'annule. */
    public function delete(SubcontractShipment $shipment): void
    {
        $this->assertDraft($shipment);
        $shipment->delete();
    }

    /**
     * Envoi : lignes figées, tâches en « Outsourced » (une tâche terminée n'est pas
     * touchée ; sans ce statut dans le Kanban, les statuts restent tels quels).
     *
     * @throws SubcontractShipmentException déjà envoyé (409), bon vide, ligne d'achat
     *         supprimée, annulée, entièrement reçue ou dépassée
     */
    public function ship(SubcontractShipment $shipment, User $by): SubcontractShipment
    {
        return DB::transaction(function () use ($shipment, $by) {
            $shipment = SubcontractShipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($shipment);

            $lines = $shipment->lines()->with(['purchaseLine.purchase', 'task'])->get();
            if ($lines->isEmpty()) {
                throw new SubcontractShipmentException(__('subcontracting.refused.empty'), 422);
            }

            foreach ($lines as $line) {
                $purchaseLine = $line->purchaseLine;
                if ($purchaseLine === null || $purchaseLine->purchase === null
                    || (int) $purchaseLine->purchase->statu === self::PURCHASE_CANCELLED
                    || (int) $purchaseLine->receipt_qty >= (int) $purchaseLine->qty) {
                    throw new SubcontractShipmentException(__('subcontracting.refused.line_unavailable', ['task' => $this->taskLabel($line->task)]), 422);
                }
                $this->assertQty((int) $line->qty, $this->remainingFor($purchaseLine, $shipment->id));
            }

            $outsourced = Status::where('title', self::STATUS_OUTSOURCED)->value('id');
            $finished = Status::where('title', self::STATUS_FINISHED)->value('id');

            foreach ($lines as $line) {
                $task = $line->task;
                $line->forceFill(['previous_status_id' => $task?->status_id])->save();
                if ($task && $outsourced && (int) $task->status_id !== (int) $finished && (int) $task->status_id !== (int) $outsourced) {
                    $task->status_id = $outsourced;
                    $task->save();
                    event(new TaskChangeStatu($task->id));
                }
            }

            $shipment->forceFill([
                'statu'      => SubcontractShipment::STATU_SHIPPED,
                'shipped_at' => Carbon::now(),
                'shipped_by' => $by->id,
            ])->save();

            return $shipment;
        });
    }

    /**
     * Annulation d'un bon envoyé (erreur, envoi qui n'est pas parti) : les tâches encore
     * en « Outsourced » sans autre pièce chez le sous-traitant reprennent leur statut
     * d'avant. Un bon en préparation se supprime.
     *
     * @throws SubcontractShipmentException bon non envoyé, motif manquant
     */
    public function cancel(SubcontractShipment $shipment, User $by, string $reason): SubcontractShipment
    {
        if (mb_strlen(trim($reason)) < 3) {
            throw new SubcontractShipmentException(__('subcontracting.refused.reason_required'), 422);
        }

        return DB::transaction(function () use ($shipment, $by, $reason) {
            $shipment = SubcontractShipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if (! $shipment->isShipped()) {
                throw new SubcontractShipmentException(__('subcontracting.refused.not_shipped'), 409);
            }

            $shipment->forceFill([
                'statu'         => SubcontractShipment::STATU_CANCELLED,
                'cancelled_at'  => Carbon::now(),
                'cancelled_by'  => $by->id,
                'cancel_reason' => mb_substr(trim($reason), 0, 255),
            ])->save();

            $outsourced = Status::where('title', self::STATUS_OUTSOURCED)->value('id');
            $lines = $shipment->lines()->with('task')->get();
            $stillOut = $this->outstandingByTask($lines->pluck('tasks_id')->all());

            foreach ($lines as $line) {
                $task = $line->task;
                if ($task && $outsourced && (int) $task->status_id === (int) $outsourced
                    && ($stillOut[$task->id] ?? 0) <= 0 && $line->previous_status_id) {
                    $task->status_id = $line->previous_status_id;
                    $task->save();
                    event(new TaskChangeStatu($task->id));
                }
            }

            return $shipment;
        });
    }

    /**
     * Lignes de commande d'achat sous-traitées d'un fournisseur (tous si null) où il reste des pièces
     * à envoyer : commande non annulée, ligne pas entièrement reçue, opération de type 7
     * non terminée. Reste = commandé − déjà sur un bon préparé ou envoyé.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function candidates(?int $companyId, ?int $purchaseId = null): Collection
    {
        $finished = Status::where('title', self::STATUS_FINISHED)->value('id');

        $lines = PurchaseLines::query()
            ->select('purchase_lines.*', 'purchases.companies_id as supplier_id')
            ->join('purchases', 'purchases.id', '=', 'purchase_lines.purchases_id')
            ->whereNull('purchases.deleted_at')
            ->when($companyId !== null, fn ($q) => $q->where('purchases.companies_id', $companyId))
            ->where('purchases.statu', '!=', self::PURCHASE_CANCELLED)
            ->when($purchaseId, fn ($q) => $q->where('purchase_lines.purchases_id', $purchaseId))
            ->whereColumn('purchase_lines.receipt_qty', '<', 'purchase_lines.qty')
            ->whereHas('tasks', function ($task) use ($finished) {
                $task->whereHas('service', fn ($s) => $s->where('type', MethodsServices::TYPE_SUB_CONTRACTING))
                    ->when($finished, fn ($q) => $q->where(fn ($q) => $q->whereNull('status_id')->orWhere('status_id', '!=', $finished)));
            })
            ->with([
                'purchase:id,code',
                'tasks:id,ordre,label,order_lines_id,status_id,qty',
                'tasks.OrderLines:id,orders_id,ordre,code,label,product_id,ind',
                'tasks.OrderLines.order:id,code',
            ])
            ->orderBy('purchase_lines.purchases_id')
            ->orderBy('purchase_lines.ordre')
            ->get();

        if ($lines->isEmpty()) {
            return collect();
        }

        $sent = $this->reservedByPurchaseLine($lines->pluck('id')->all());
        $weights = $this->unitWeights($lines->pluck('tasks.OrderLines')->filter());

        return $lines->map(function (PurchaseLines $line) use ($sent, $weights) {
            $task = $line->tasks;
            $orderLine = $task?->OrderLines;
            $remaining = (int) $line->qty - (int) ($sent[$line->id] ?? 0);

            return [
                'purchase_line_id' => $line->id,
                'purchase_id'      => $line->purchases_id,
                'companies_id'     => (int) $line->supplier_id,
                'purchase_code'    => $line->purchase?->code,
                'task_id'          => $task->id,
                'task_label'       => $this->taskLabel($task),
                'order_code'       => $orderLine?->order?->code,
                'order_line'       => $orderLine ? trim($orderLine->ordre . ' ' . $orderLine->label) : null,
                'of_code'          => $orderLine ? 'OF' . $orderLine->id : null,
                'ordered'          => (int) $line->qty,
                'sent'             => (int) ($sent[$line->id] ?? 0),
                'remaining'        => $remaining,
                'unit_weight'      => $orderLine ? ($weights[$orderLine->id] ?? null) : null,
            ];
        })->filter(fn ($c) => $c['remaining'] > 0)->values();
    }

    /**
     * Fournisseurs qui ont des pièces à envoyer, pour la création d'un bon : id => nombre
     * d'opérations. Requêtes en nombre constant, quel que soit le nombre de fournisseurs.
     *
     * @return Collection<int, int>
     */
    public function suppliersToShip(): Collection
    {
        return $this->candidates(null)
            ->groupBy('companies_id')
            ->map(fn (Collection $rows) => $rows->pluck('task_id')->unique()->count());
    }

    /**
     * Pièces chez les sous-traitants : par (tâche, fournisseur), envoyé sur des bons
     * envoyés − reçu sur les réceptions de ce fournisseur. Requêtes en nombre constant.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function outstanding(?int $companyId = null): Collection
    {
        $sent = DB::table('subcontract_shipment_lines as l')
            ->join('subcontract_shipments as s', 's.id', '=', 'l.subcontract_shipment_id')
            ->where('s.statu', SubcontractShipment::STATU_SHIPPED)
            ->when($companyId, fn ($q) => $q->where('s.companies_id', $companyId))
            ->groupBy('l.tasks_id', 's.companies_id')
            ->selectRaw('l.tasks_id, s.companies_id, SUM(l.qty) as sent, SUM(l.weight_kg) as weight, MIN(s.shipped_at) as first_shipped_at, MAX(s.planned_return_date) as planned_return_date')
            ->get();

        if ($sent->isEmpty()) {
            return collect();
        }

        $received = $this->receivedByTaskAndCompany($sent->pluck('tasks_id')->unique()->all());
        $tasks = Task::with(['OrderLines:id,orders_id,ordre,code,label,product_id', 'OrderLines.order:id,code', 'OrderLines.Product:id,code'])
            ->whereIn('id', $sent->pluck('tasks_id')->unique())
            ->get(['id', 'ordre', 'label', 'order_lines_id'])
            ->keyBy('id');
        $companies = Companies::whereIn('id', $sent->pluck('companies_id')->unique())->pluck('label', 'id');
        $today = Carbon::today();

        return $sent->map(function ($row) use ($received, $tasks, $companies, $today) {
            $back = (int) ($received[$row->tasks_id . ':' . $row->companies_id] ?? 0);
            $atSupplier = max(0, (int) $row->sent - $back);
            $task = $tasks[$row->tasks_id] ?? null;
            $orderLine = $task?->OrderLines;
            $plannedReturn = $row->planned_return_date ? Carbon::parse($row->planned_return_date) : null;

            return [
                'task_id'             => (int) $row->tasks_id,
                'companies_id'        => (int) $row->companies_id,
                'supplier'            => $companies[$row->companies_id] ?? null,
                'task_label'          => $this->taskLabel($task),
                'order_code'          => $orderLine?->order?->code,
                'orders_id'           => $orderLine?->orders_id,
                'of_code'             => $orderLine ? 'OF' . $orderLine->id : null,
                'order_line'          => $orderLine ? trim($orderLine->ordre . ' ' . $orderLine->label) : null,
                'product_code'        => $orderLine?->Product?->code,
                'sent'                => (int) $row->sent,
                'returned'            => $back,
                'at_supplier'         => $atSupplier,
                'weight_sent'         => $row->weight !== null ? (float) $row->weight : null,
                'first_shipped_at'    => $row->first_shipped_at ? Carbon::parse($row->first_shipped_at) : null,
                'planned_return_date' => $plannedReturn,
                'late'                => $plannedReturn !== null && $plannedReturn->lt($today),
            ];
        })
            ->filter(fn ($r) => $r['at_supplier'] > 0)
            ->sortBy(fn ($r) => [$r['supplier'], $r['first_shipped_at']?->timestamp ?? 0])
            ->values();
    }

    /**
     * Carte « Sous-traitance » de la fiche commande d'achat ; null si la commande n'a
     * aucune ligne sur une opération sous-traitée.
     *
     * @return array{shipments: Collection, can_ship: bool}|null
     */
    public function purchaseCard(Purchases $purchase): ?array
    {
        $lineIds = PurchaseLines::where('purchases_id', $purchase->id)
            ->whereHas('tasks.service', fn ($s) => $s->where('type', MethodsServices::TYPE_SUB_CONTRACTING))
            ->pluck('id');

        if ($lineIds->isEmpty()) {
            return null;
        }

        return [
            'shipments' => SubcontractShipment::whereHas('lines', fn ($l) => $l->whereIn('purchase_line_id', $lineIds))
                ->orderByDesc('id')
                ->get(['id', 'code', 'statu', 'shipped_at', 'planned_return_date']),
            'can_ship'  => (int) $purchase->statu !== self::PURCHASE_CANCELLED
                && $this->candidates((int) $purchase->companies_id, (int) $purchase->id)->isNotEmpty(),
        ];
    }

    /** PDF du bon d'envoi (aucun prix). */
    public function pdf(SubcontractShipment $shipment): \Barryvdh\DomPDF\PDF
    {
        $shipment->loadMissing([
            'companie', 'address', 'contact', 'user:id,name', 'shippedBy:id,name',
            'lines.task:id,ordre,label,order_lines_id',
            'lines.task.OrderLines:id,orders_id,ordre,code,label,product_id,ind',
            'lines.task.OrderLines.Product:id,code,label',
            'lines.purchaseLine.purchase:id,code',
        ]);

        return Pdf::loadView('print/subcontract-shipment', [
            'shipment' => $shipment,
            'factory'  => Factory::first(),
        ])->setPaper('a4');
    }

    // ------------------------------------------------------------------

    private function assertDraft(SubcontractShipment $shipment): void
    {
        if (! $shipment->isDraft()) {
            throw new SubcontractShipmentException(__('subcontracting.refused.not_draft'), 409);
        }
    }

    private function assertQty(int $qty, int $remaining): void
    {
        if ($qty < 1) {
            throw new SubcontractShipmentException(__('subcontracting.refused.qty_min'), 422);
        }
        if ($qty > $remaining) {
            throw new SubcontractShipmentException(__('subcontracting.refused.qty_over', ['remaining' => max(0, $remaining)]), 422);
        }
    }

    /** Commandé − déjà sur un autre bon préparé ou envoyé. */
    private function remainingFor(?PurchaseLines $purchaseLine, int $exceptShipmentId): int
    {
        if ($purchaseLine === null) {
            return 0;
        }

        $reserved = SubcontractShipmentLine::query()
            ->where('purchase_line_id', $purchaseLine->id)
            ->where('subcontract_shipment_id', '!=', $exceptShipmentId)
            ->whereHas('shipment', fn ($s) => $s->whereIn('statu', [SubcontractShipment::STATU_DRAFT, SubcontractShipment::STATU_SHIPPED]))
            ->sum('qty');

        return (int) $purchaseLine->qty - (int) $reserved;
    }

    /** @return array<int, int> purchase_line_id => pièces sur un bon préparé ou envoyé */
    private function reservedByPurchaseLine(array $purchaseLineIds): array
    {
        return DB::table('subcontract_shipment_lines as l')
            ->join('subcontract_shipments as s', 's.id', '=', 'l.subcontract_shipment_id')
            ->whereIn('s.statu', [SubcontractShipment::STATU_DRAFT, SubcontractShipment::STATU_SHIPPED])
            ->whereIn('l.purchase_line_id', $purchaseLineIds)
            ->groupBy('l.purchase_line_id')
            ->selectRaw('l.purchase_line_id, SUM(l.qty) as qty')
            ->pluck('qty', 'purchase_line_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** @return array<string, int> "tâche:fournisseur" => pièces reçues */
    private function receivedByTaskAndCompany(array $taskIds): array
    {
        return DB::table('purchase_receipt_lines as r')
            ->join('purchase_lines as pl', 'pl.id', '=', 'r.purchase_line_id')
            ->join('purchases as p', 'p.id', '=', 'pl.purchases_id')
            ->whereNull('r.deleted_at')
            ->whereNull('pl.deleted_at')
            ->whereIn('pl.tasks_id', $taskIds)
            ->groupBy('pl.tasks_id', 'p.companies_id')
            ->selectRaw('pl.tasks_id, p.companies_id, SUM(r.receipt_qty) as qty')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->tasks_id . ':' . $r->companies_id => (int) $r->qty])
            ->all();
    }

    /** @return array<int, int> tâche => pièces encore chez un sous-traitant (bons envoyés) */
    private function outstandingByTask(array $taskIds): array
    {
        $sent = DB::table('subcontract_shipment_lines as l')
            ->join('subcontract_shipments as s', 's.id', '=', 'l.subcontract_shipment_id')
            ->where('s.statu', SubcontractShipment::STATU_SHIPPED)
            ->whereIn('l.tasks_id', $taskIds)
            ->groupBy('l.tasks_id', 's.companies_id')
            ->selectRaw('l.tasks_id, s.companies_id, SUM(l.qty) as qty')
            ->get();
        $received = $this->receivedByTaskAndCompany($taskIds);

        $out = [];
        foreach ($sent as $row) {
            $out[$row->tasks_id] = ($out[$row->tasks_id] ?? 0)
                + max(0, (int) $row->qty - (int) ($received[$row->tasks_id . ':' . $row->companies_id] ?? 0));
        }

        return $out;
    }

    /**
     * Poids d'une pièce : détail de la ligne de commande, sinon article.
     *
     * @return array<int, float> order_lines_id => kg
     */
    private function unitWeights(Collection $orderLines): array
    {
        if ($orderLines->isEmpty()) {
            return [];
        }

        $details = OrderLineDetails::whereIn('order_lines_id', $orderLines->pluck('id'))
            ->where('weight', '>', 0)
            ->pluck('weight', 'order_lines_id');
        $products = Products::whereIn('id', $orderLines->pluck('product_id')->filter()->unique())
            ->where('weight', '>', 0)
            ->pluck('weight', 'id');

        $weights = [];
        foreach ($orderLines as $orderLine) {
            $weight = $details[$orderLine->id] ?? ($orderLine->product_id ? ($products[$orderLine->product_id] ?? null) : null);
            if ($weight !== null) {
                $weights[$orderLine->id] = (float) $weight;
            }
        }

        return $weights;
    }

    private function weightFor(?float $unitWeight, int $qty): ?float
    {
        return $unitWeight !== null ? round($unitWeight * $qty, 3) : null;
    }

    private function taskLabel(?Task $task): string
    {
        return $task ? trim($task->ordre . ' ' . $task->label) : '';
    }

    /** @param class-string $model */
    private function defaultId(string $model, int $companyId): ?int
    {
        $id = $model::where('companies_id', $companyId)->orderByDesc('default')->orderBy('id')->value('id');

        return $id ? (int) $id : null;
    }
}

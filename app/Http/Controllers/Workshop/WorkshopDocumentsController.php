<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PrintController;
use App\Models\Planning\Task;
use App\Models\Purchases\SubcontractShipment;
use App\Models\Workflow\Orders;
use App\Services\Documents\ProductionSheetBuilder;
use App\Services\Production\ScanCode;
use App\Services\Purchases\SubcontractShipments;
use Illuminate\Http\Request;

/**
 * Documents de l'atelier, en lecture : fiche suiveuse des commandes en cours et bons
 * d'envoi en sous-traitance. Mêmes PDF que le bureau, servis sous une route
 * workshop.* pour que l'opérateur « atelier seulement » puisse les ouvrir.
 */
class WorkshopDocumentsController extends Controller
{
    /** Commandes dont la fiche suiveuse sert encore : ouverte, en cours, livrée en partie. */
    private const ORDER_STATUSES = [1, 2, 3];

    private const LIMIT = 30;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';

        // Code d'opération douché sur la fiche suiveuse (N2P:…) : sa commande, quel que soit son statut.
        $scannedOrderId = ScanCode::parse($search) !== null
            ? (int) ($this->orderIdOf(ScanCode::resolveTask($search)) ?? 0)
            : null;

        $orders = Orders::with('companie:id,label')
            ->when($scannedOrderId !== null,
                fn ($q) => $q->whereKey($scannedOrderId),
                fn ($q) => $q->whereIn('statu', self::ORDER_STATUSES)
                    ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                        ->whereRaw("code LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("label LIKE ? ESCAPE '!'", [$like]))))
            ->latest('id')
            ->limit(self::LIMIT)
            ->get(['id', 'code', 'label', 'companies_id', 'statu']);

        $shipments = SubcontractShipment::with('companie:id,label')
            ->withCount('lines')
            ->whereIn('statu', [SubcontractShipment::STATU_DRAFT, SubcontractShipment::STATU_SHIPPED])
            ->when($scannedOrderId !== null, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($search !== '', fn ($q) => $q->whereRaw("code LIKE ? ESCAPE '!'", [$like]))
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        return view('workshop/workshop-documents', compact('orders', 'shipments', 'search'));
    }

    private function orderIdOf(?Task $task): ?int
    {
        if (! $task) {
            return null;
        }

        return $task->OrderLines?->orders_id ?? $task->SubAssembly?->OrderLines?->orders_id;
    }

    public function productionSheet(Orders $order, ProductionSheetBuilder $builder)
    {
        return app(PrintController::class)->printOrderManufacturingInstruction($order, $builder);
    }

    public function subcontractShipment(SubcontractShipment $shipment, SubcontractShipments $shipments)
    {
        return $shipments->pdf($shipment)->stream($shipment->code . '.pdf');
    }
}

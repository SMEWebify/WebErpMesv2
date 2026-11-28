<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\SubcontractShipment;
use App\Models\Purchases\SubcontractShipmentLine;
use App\Services\Files\FileRole;
use App\Services\Purchases\SubcontractShipmentException;
use App\Services\Purchases\SubcontractShipments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Achats → Sous-traitance : bons d'envoi et pièces chez les sous-traitants. Même
 * droit que le module Achats (menu). Toute écriture passe par
 * App\Services\Purchases\SubcontractShipments.
 */
class SubcontractShipmentsController extends Controller
{
    public function __construct(private SubcontractShipments $shipments)
    {
    }

    public function index(Request $request)
    {
        $companyId = (int) $request->query('companies_id') ?: null;
        $statu = in_array((int) $request->query('statu'), [1, 2, 3], true) ? (int) $request->query('statu') : null;

        $shipments = SubcontractShipment::with('companie:id,label')
            ->withCount('lines')
            ->withSum('lines', 'qty')
            ->withSum('lines', 'weight_kg')
            ->when($companyId, fn ($q) => $q->where('companies_id', $companyId))
            ->when($statu, fn ($q) => $q->where('statu', $statu))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        // Création : seulement les fournisseurs qui ont des pièces à envoyer (id => opérations),
        // même s'ils ne sont plus marqués fournisseurs (la commande d'achat existe)
        $toShip = $this->shipments->suppliersToShip();

        return view('purchases/subcontract-shipments', [
            'shipments'   => $shipments,
            'outstanding' => $this->shipments->outstanding($companyId),
            'suppliers'   => Companies::where('statu_supplier', 2)->orderBy('label')->get(['id', 'code', 'label']),
            'toShip'      => $toShip,
            'shipSuppliers' => $toShip->isEmpty() ? collect() : Companies::whereIn('id', $toShip->keys())->orderBy('label')->get(['id', 'code', 'label']),
            'filters'     => ['companies_id' => $companyId, 'statu' => $statu],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'purchases_id' => 'nullable|exists:purchases,id',
            'companies_id' => 'required_without:purchases_id|nullable|exists:companies,id',
        ]);

        $purchase = ! empty($validated['purchases_id']) ? Purchases::findOrFail($validated['purchases_id']) : null;

        try {
            $shipment = $this->shipments->create((int) ($validated['companies_id'] ?? 0), $request->user(), $purchase);
        } catch (SubcontractShipmentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('purchases.subcontracting.show', $shipment)->with('success', __('subcontracting.created'));
    }

    public function show(SubcontractShipment $shipment)
    {
        $shipment->load([
            'companie:id,code,label', 'user:id,name', 'shippedBy:id,name', 'cancelledBy:id,name',
            'lines.task:id,ordre,label,order_lines_id,status_id',
            'lines.task.status:id,title',
            'lines.task.OrderLines:id,orders_id,ordre,code,label,product_id',
            'lines.task.OrderLines.order:id,code',
            'lines.purchaseLine:id,purchases_id,qty,receipt_qty',
            'lines.purchaseLine.purchase:id,code',
        ]);

        return view('purchases/subcontract-shipment-show', [
            'shipment'   => $shipment,
            'candidates' => $shipment->isDraft()
                ? $this->shipments->candidates((int) $shipment->companies_id)
                    ->reject(fn ($c) => $shipment->lines->contains('tasks_id', $c['task_id']))
                    ->values()
                : collect(),
            'addresses'  => CompaniesAddresses::where('companies_id', $shipment->companies_id)->orderBy('ordre')->get(['id', 'label', 'adress', 'zipcode', 'city']),
            'contacts'   => CompaniesContacts::where('companies_id', $shipment->companies_id)->orderBy('ordre')->get(['id', 'first_name', 'name']),
            'fileRoles'  => [FileRole::OTHER, FileRole::PHOTO, FileRole::CERTIFICATE],
        ]);
    }

    public function update(Request $request, SubcontractShipment $shipment): RedirectResponse
    {
        $validated = $request->validate([
            'companies_addresses_id' => 'nullable|integer',
            'companies_contacts_id'  => 'nullable|integer',
            'planned_return_date'    => 'nullable|date',
            'carrier'                => 'nullable|string|max:100',
            'tracking_number'        => 'nullable|string|max:100',
            'packages_count'         => 'nullable|integer|min:0|max:9999',
            'comment'                => 'nullable|string|max:5000',
        ]);

        return $this->attempt($shipment, fn () => $this->shipments->update($shipment, $validated), 'subcontracting.updated');
    }

    public function storeLine(Request $request, SubcontractShipment $shipment): RedirectResponse
    {
        $validated = $request->validate([
            'purchase_line_id' => 'required|integer',
            'qty'              => 'required|integer|min:1',
            'weight_kg'        => 'nullable|numeric|min:0|max:999999',
            'comment'          => 'nullable|string|max:255',
        ]);

        return $this->attempt($shipment, fn () => $this->shipments->addLine(
            $shipment,
            (int) $validated['purchase_line_id'],
            (int) $validated['qty'],
            isset($validated['weight_kg']) ? (float) $validated['weight_kg'] : null,
            $validated['comment'] ?? null,
        ), 'subcontracting.line_added');
    }

    public function updateLine(Request $request, SubcontractShipment $shipment, SubcontractShipmentLine $line): RedirectResponse
    {
        abort_unless((int) $line->subcontract_shipment_id === (int) $shipment->id, 404);
        $validated = $request->validate([
            'qty'       => 'required|integer|min:1',
            'weight_kg' => 'nullable|numeric|min:0|max:999999',
            'comment'   => 'nullable|string|max:255',
        ]);

        return $this->attempt($shipment, fn () => $this->shipments->updateLine(
            $line,
            (int) $validated['qty'],
            isset($validated['weight_kg']) ? (float) $validated['weight_kg'] : null,
            $validated['comment'] ?? null,
        ), 'subcontracting.line_updated');
    }

    public function destroyLine(SubcontractShipment $shipment, SubcontractShipmentLine $line): RedirectResponse
    {
        abort_unless((int) $line->subcontract_shipment_id === (int) $shipment->id, 404);

        return $this->attempt($shipment, fn () => $this->shipments->removeLine($line), 'subcontracting.line_removed');
    }

    public function ship(Request $request, SubcontractShipment $shipment): RedirectResponse
    {
        return $this->attempt($shipment, fn () => $this->shipments->ship($shipment, $request->user()), 'subcontracting.shipped');
    }

    public function cancel(Request $request, SubcontractShipment $shipment): RedirectResponse
    {
        $validated = $request->validate(['cancel_reason' => 'required|string|max:255']);

        return $this->attempt($shipment, fn () => $this->shipments->cancel($shipment, $request->user(), $validated['cancel_reason']), 'subcontracting.cancelled');
    }

    public function destroy(SubcontractShipment $shipment): RedirectResponse
    {
        try {
            $this->shipments->delete($shipment);
        } catch (SubcontractShipmentException $e) {
            return redirect()->route('purchases.subcontracting.show', $shipment)->with('error', $e->getMessage());
        }

        return redirect()->route('purchases.subcontracting')->with('success', __('subcontracting.deleted'));
    }

    public function pdf(SubcontractShipment $shipment)
    {
        return $this->shipments->pdf($shipment)->stream($shipment->code . '.pdf');
    }

    private function attempt(SubcontractShipment $shipment, callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (SubcontractShipmentException $e) {
            return redirect()->route('purchases.subcontracting.show', $shipment)->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('purchases.subcontracting.show', $shipment)->with('success', __($message));
    }
}

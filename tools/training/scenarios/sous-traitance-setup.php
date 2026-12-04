<?php
// Données du guide « Envoyer des pièces en sous-traitance », rejouées par sous-traitance.mjs
// via `artisan tinker` :
// - un poste de charge [FORMATION] de type 7 (sous-traitance) : galvanisation à chaud ;
// - un sous-traitant [FORMATION] actif, avec adresse et contact par défaut et une évaluation
//   « Approuvé » (l'option « fournisseur qualifié obligatoire » ne bloque donc pas la commande) ;
// - une commande client [FORMATION] propre au guide et, à chaque passage, une ligne neuve de
//   20 garde-corps dont la gamme passe par la galvanisation (tâches « Open »).
// Postes, tiers et commande sont réutilisés d'un passage à l'autre.
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Companies\SupplierRating;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Purchases\Purchases;
use App\Models\Workflow\OrderLineDetails;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use Illuminate\Support\Str;

$open = Status::where('title', 'Open')->value('id');

// Poste de sous-traitance [FORMATION] (jamais un poste existant).
$galva = MethodsServices::firstOrCreate(['code' => 'FORM-GALVA'], [
    'label' => '[FORMATION] Galvanisation à chaud', 'ordre' => 80, 'type' => MethodsServices::TYPE_SUB_CONTRACTING,
    'hourly_rate' => 0, 'margin' => 20, 'color' => '#6c757d', 'is_nesting' => 0,
]);

// Sous-traitant [FORMATION], copié d'un fournisseur [FORMATION] existant pour les champs obligatoires.
$supplier = Companies::where('code', 'FORM-GALVA')->first();
if (! $supplier) {
    $model = Companies::where('label', 'like', '[FORMATION]%')->where('statu_supplier', 2)->latest('id')->firstOrFail();
    $supplier = $model->replicate();
    $supplier->code = 'FORM-GALVA';
    $supplier->label = '[FORMATION] Galva Bretagne';
    $supplier->statu_customer = 1;
    $supplier->statu_supplier = 2;
    $supplier->save();
}
CompaniesAddresses::firstOrCreate(['companies_id' => $supplier->id, 'label' => 'Usine'], [
    'ordre' => 1, 'adress' => '8 rue du Zinc', 'zipcode' => '35000', 'city' => 'Rennes', 'country' => 'France', 'default' => 1,
]);
CompaniesContacts::firstOrCreate(['companies_id' => $supplier->id, 'name' => 'Guillou'], [
    'ordre' => 1, 'civility' => 'M.', 'first_name' => 'Yann', 'mail' => 'atelier@galva-bretagne.example', 'default' => 1,
]);
// La table exige une commande d'achat : celle d'un autre fournisseur [FORMATION] (donnée locale de formation).
$anyPurchase = Purchases::whereHas('companie', fn ($q) => $q->where('label', 'like', '[FORMATION]%'))->latest('id')->value('id');
SupplierRating::firstOrCreate(['companies_id' => $supplier->id, 'purchase_receipt_id' => null, 'evaluation_status' => 'approved'], [
    'purchases_id' => $anyPurchase,
    'rating' => 4, 'comment' => '[FORMATION] Audit du bain et éprouvettes conformes.',
    'approved_at' => now(), 'next_review_at' => now()->addYear()->toDateString(),
    'evaluation_score_quality' => 85, 'evaluation_score_logistics' => 80, 'evaluation_score_service' => 85,
]);

// Passage précédent interrompu : bons en préparation et commandes d'achat [FORMATION] de ce
// sous-traitant pas entièrement reçues mis à la corbeille, pour que seule la commande de ce
// passage propose des pièces à envoyer et à recevoir.
// Bons des passages précédents (sous-traitant [FORMATION] seulement) effacés : l'index ne montre
// que ceux de ce passage.
$oldShipments = App\Models\Purchases\SubcontractShipment::where('companies_id', $supplier->id)->pluck('id');
App\Models\Purchases\SubcontractShipmentLine::whereIn('subcontract_shipment_id', $oldShipments)->delete();
App\Models\Purchases\SubcontractShipment::whereIn('id', $oldShipments)->delete();
Purchases::where('companies_id', $supplier->id)
    ->whereHas('PurchaseLines', fn ($l) => $l->whereColumn('receipt_qty', '<', 'qty'))->get()->each->delete();

// Commande client [FORMATION] réservée au guide.
$order = Orders::where('label', '[FORMATION] Sous-traitance')->first();
if (! $order) {
    $model = Orders::whereHas('companie', fn ($q) => $q->where('label', 'like', '[FORMATION]%'))->latest('id')->firstOrFail();
    $order = $model->replicate(['reviewed_by', 'reviewed_at', 'review_decision', 'review_gaps', 'review_checklist',
        'quotes_id', 'n2p_last_push_at', 'n2p_last_push_status', 'n2p_last_push_error', 'n2p_last_status_event_at']);
    $order->uuid = (string) Str::uuid();
    $order->code = 'OR-FORM-SST';
    $order->label = '[FORMATION] Sous-traitance';
    $order->statu = 1;
    $order->save();
}

$line = OrderLines::create([
    'orders_id' => $order->id, 'ordre' => (int) OrderLines::where('orders_id', $order->id)->max('ordre') + 1,
    'code' => 'FORM-GC', 'label' => '[FORMATION] Garde-corps galvanisé', 'qty' => 20,
    'delivered_qty' => 0, 'delivered_remaining_qty' => 20, 'invoiced_qty' => 0, 'invoiced_remaining_qty' => 20,
    'methods_units_id' => 3, 'selling_price' => 145, 'discount' => 0, 'accounting_vats_id' => 3,
    'delivery_date' => now()->addDays(21)->toDateString(), 'internal_delay' => now()->addDays(18)->toDateString(),
    'tasks_status' => 1, 'delivery_status' => 1, 'invoice_status' => 1,
]);
// Poids d'une pièce : repris par le bon d'envoi (poids × nombre de pièces).
OrderLineDetails::updateOrCreate(['order_lines_id' => $line->id], ['weight' => 6.5, 'material' => 'S235', 'thickness' => 4]);

$base = ['order_lines_id' => $line->id, 'status_id' => $open, 'priority' => 2, 'origin' => '1'];
$cut = Task::create($base + ['code' => 'LASER', 'label' => 'Découpe laser', 'ordre' => 10, 'type' => 1,
    'methods_services_id' => 2, 'seting_time' => 0.25, 'unit_time' => 0.05, 'unit_cost' => 13, 'unit_price' => 40]);
$sub = Task::create($base + ['code' => 'FORM-GALVA', 'label' => 'Galvanisation à chaud', 'ordre' => 20, 'type' => 7,
    'methods_services_id' => $galva->id, 'qty' => 1, 'unit_cost' => 9.5, 'unit_price' => 11.4]);
$pack = Task::create($base + ['code' => 'EMBA', 'label' => 'Emballage', 'ordre' => 30, 'type' => 1,
    'methods_services_id' => 11, 'seting_time' => 0.1, 'unit_time' => 0.01, 'unit_cost' => 3, 'unit_price' => 6]);

echo json_encode([
    'order' => $order->id, 'line' => $line->id, 'supplier' => $supplier->id, 'supplier_label' => $supplier->label,
    'service' => $galva->id, 'cut' => $cut->id, 'sub' => $sub->id, 'pack' => $pack->id,
]);

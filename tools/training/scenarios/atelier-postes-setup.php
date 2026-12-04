<?php
// Données du guide « La tablette d'atelier », rejouées par atelier-postes.mjs via `artisan tinker` :
// - un poste de charge [FORMATION] Pliage et sa ressource « [FORMATION] Presse plieuse 1 »,
//   avec deux opérations en file (l'une en cours, l'autre à suivre) ;
// - une tôle [FORMATION] au format 3000 × 1500 en stock sous un lot avec coulée, et une
//   opération de matière qui la consomme (déclaration de découpe) ;
// - une commande d'achat [FORMATION] passée chez un fournisseur [FORMATION], à réceptionner
//   (une tôle suivie par lot, un transport sans article).
// Commande client « [FORMATION] Atelier » partagée avec le guide « Atelier et production ».
// Chaque passage recrée les lignes ; les opérations de pliage des passages précédents sont
// passées « Finished » pour que la file du poste reste lisible.
use App\Models\Companies\Companies;
use App\Models\Methods\MethodsRessources;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\Planning\TaskResources;
use App\Models\Products\Batch;
use App\Models\Products\Products;
use App\Models\Products\StockLocation;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\SubcontractShipment;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Production\ProductionRelease;
use App\Services\Purchases\SubcontractShipments;
use Illuminate\Support\Str;

$open = Status::where('title', 'Open')->value('id');
$finished = Status::where('title', 'Finished')->value('id');
$stamp = now()->format('mdHis');

// Poste de charge et machine [FORMATION] (jamais un poste existant).
$service = MethodsServices::firstOrCreate(['code' => 'FORM-PLI'], [
    'label' => '[FORMATION] Pliage', 'ordre' => 91, 'type' => 1,
    'hourly_rate' => 55, 'margin' => 0, 'color' => '#20c997', 'is_nesting' => 0,
]);
$resource = MethodsRessources::firstOrCreate(['code' => 'FORM-PLIEUSE'], [
    'label' => '[FORMATION] Presse plieuse 1', 'ordre' => 99, 'methods_services_id' => $service->id,
    'capacity' => 7, 'mask_time' => 0, 'is_labor' => 0, 'color' => '#20c997',
]);

// Emplacement [FORMATION].
$location = StockLocation::where('label', 'like', '[FORMATION]%')->latest('id')->firstOrFail();

// Tôle [FORMATION] au format, suivie par lot, en stock (5 tôles entières).
$sheet = Products::firstOrCreate(['code' => 'FORM-TOLE-S235-2-3015'], [
    'label' => '[FORMATION] Tôle S235 ép. 2 — 3000 × 1500', 'methods_services_id' => 1, 'methods_units_id' => 3,
    'methods_families_id' => 2, 'purchased' => 1, 'purchased_price' => 95, 'sold' => 0, 'selling_price' => 0,
    'tracability_type' => 2, 'material' => 'S235', 'thickness' => 2, 'x_size' => 3000, 'y_size' => 1500,
]);
$sheetLine = StockLocationProducts::firstOrCreate(
    ['products_id' => $sheet->id, 'stock_locations_id' => $location->id],
    ['code' => 'FORM-TOLE-S235-2-3015', 'user_id' => 1, 'mini_qty' => 0, 'unit_cost' => 95],
);
$sheetBatch = Batch::firstOrCreate(['code' => 'FORM-LOT-0002'], [
    'product_id' => $sheet->id, 'heat_number' => 'F-30117', 'certificate_type' => '3.1',
]);
$balance = (float) StockMove::where('stock_location_products_id', $sheetLine->id)->selectRaw(
    'COALESCE(SUM(CASE WHEN typ_move IN (1,3,5,12,14) THEN qty WHEN typ_move IN (2,4,6,9,15) THEN -qty ELSE 0 END),0) AS b'
)->value('b');
if ($balance < 3) {
    StockMove::create(['user_id' => 1, 'qty' => 5, 'stock_location_products_id' => $sheetLine->id,
        'batch_id' => $sheetBatch->id, 'tracability' => $sheetBatch->code, 'typ_move' => 3,
        'component_price' => 95, 'x_size' => 3000, 'y_size' => 1500, 'z_size' => 2]);
}

// Commande client [FORMATION] partagée avec le guide « Atelier et production ».
$order = Orders::where('label', '[FORMATION] Atelier')->first();
if (! $order) {
    $model = Orders::whereHas('companie', fn ($q) => $q->where('label', 'like', '[FORMATION]%'))->latest('id')->firstOrFail();
    $order = $model->replicate(['reviewed_by', 'reviewed_at', 'review_decision', 'review_gaps', 'review_checklist',
        'quotes_id', 'n2p_last_push_at', 'n2p_last_push_status', 'n2p_last_push_error', 'n2p_last_status_event_at']);
    $order->uuid = (string) Str::uuid();
    $order->code = 'OR-FORM-ATELIER';
    $order->label = '[FORMATION] Atelier';
    $order->statu = 1;
    $order->save();
}

$newLine = fn (string $code, string $label, int $qty, float $price, int $days) => OrderLines::create([
    'orders_id' => $order->id, 'ordre' => (int) OrderLines::where('orders_id', $order->id)->max('ordre') + 1,
    'code' => $code, 'label' => $label, 'qty' => $qty,
    'delivered_qty' => 0, 'delivered_remaining_qty' => $qty, 'invoiced_qty' => 0, 'invoiced_remaining_qty' => $qty,
    'methods_units_id' => 3, 'selling_price' => $price, 'discount' => 0, 'accounting_vats_id' => 3,
    'delivery_date' => now()->addDays($days)->toDateString(), 'internal_delay' => now()->addDays($days - 3)->toDateString(),
    'tasks_status' => 1, 'delivery_status' => 1, 'invoice_status' => 1,
]);

// File du poste propre : les pliages des passages précédents sont terminés.
Task::where('methods_services_id', $service->id)->where('status_id', '!=', $finished)->update(['status_id' => $finished]);
Task::where('component_id', $sheet->id)->where('status_id', '!=', $finished)->update(['status_id' => $finished]);

$due = fn (int $days) => now()->addWeekdays($days)->setTime(16, 0);
$platine = $newLine('FORM-PLATINE', '[FORMATION] Platine pliée S235 ép. 2', 24, 18, 10);
$corniere = $newLine('FORM-CORNIERE', '[FORMATION] Cornière de renfort', 60, 4.5, 14);

$base = fn ($line) => ['order_lines_id' => $line->id, 'status_id' => $open, 'priority' => 2, 'origin' => '1'];
$material = Task::create($base($platine) + ['code' => 'MAT', 'label' => 'MATERIAL', 'ordre' => 5, 'type' => 3,
    'methods_services_id' => 1, 'component_id' => $sheet->id, 'qty' => 0.25, 'unit_cost' => 95, 'unit_price' => 95]);
$bendRunning = Task::create($base($platine) + ['code' => 'FORM-PLI', 'label' => '[FORMATION] Pliage', 'ordre' => 20, 'type' => 1,
    'methods_services_id' => $service->id, 'seting_time' => 0.3, 'unit_time' => 0.04, 'unit_cost' => 4, 'unit_price' => 8,
    'start_date' => now()->setTime(8, 0), 'end_date' => $due(1)]);
$bendNext = Task::create($base($corniere) + ['code' => 'FORM-PLI', 'label' => '[FORMATION] Pliage', 'ordre' => 20, 'type' => 1,
    'methods_services_id' => $service->id, 'seting_time' => 0.2, 'unit_time' => 0.02, 'unit_cost' => 2, 'unit_price' => 4,
    'start_date' => now()->addWeekdays(1)->setTime(8, 0), 'end_date' => $due(3)]);
foreach ([$bendRunning, $bendNext] as $task) {
    TaskResources::create(['task_id' => $task->id, 'methods_ressources_id' => $resource->id]);
}
// L'opération de la platine tourne depuis 25 minutes, 6 pièces bonnes déjà déclarées.
TaskActivities::create(['task_id' => $bendRunning->id, 'methods_ressources_id' => $resource->id, 'user_id' => 1,
    'type' => TaskActivities::TYPE_START, 'timestamp' => now()->subMinutes(25), 'good_qt' => 0, 'bad_qt' => 0]);
TaskActivities::create(['task_id' => $bendRunning->id, 'methods_ressources_id' => $resource->id, 'user_id' => 1,
    'type' => TaskActivities::TYPE_DECLARE_GOOD, 'timestamp' => now()->subMinutes(5), 'good_qt' => 6, 'bad_qt' => 0]);
$bendRunning->status_id = Status::where('title', 'In progress')->value('id') ?? $open;
$bendRunning->save();

$admin = User::findOrFail(1);
// Bon pour fabrication donné (option PRODUCTION_REQUIRE_RELEASE) : l'opération en cours n'est pas bloquée.
if (config('production.require_release')) {
    foreach ([$platine, $corniere] as $line) {
        app(ProductionRelease::class)->release($line->fresh(), $admin);
    }
}

// Thermolaquage sous-traité : commande d'achat [FORMATION] et bon d'envoi en préparation (une fois).
$painter = Companies::where('label', 'like', '[FORMATION] Laquage%')->latest('id')->first();
if ($painter && ! SubcontractShipment::where('companies_id', $painter->id)->whereIn('statu', [1, 2])->exists()) {
    $paintService = MethodsServices::where('type', 7)->orderBy('id')->firstOrFail();
    $paintTask = Task::create($base($platine) + ['code' => $paintService->code, 'label' => '[FORMATION] Thermolaquage RAL 7016',
        'ordre' => 30, 'type' => 7, 'methods_services_id' => $paintService->id, 'qty' => 1, 'unit_cost' => 3, 'unit_price' => 5]);
    $paintPurchase = Purchases::create([
        'code' => 'ACH-FORM-LAQ-' . $stamp, 'label' => '[FORMATION] Thermolaquage ' . $stamp,
        'companies_id' => $painter->id, 'companies_contacts_id' => $painter->Contacts()->value('id'),
        'companies_addresses_id' => $painter->Addresses()->value('id'), 'statu' => 1, 'user_id' => 1,
    ]);
    PurchaseLines::create(['purchases_id' => $paintPurchase->id, 'tasks_id' => $paintTask->id, 'ordre' => 1,
        'code' => 'FORM-LAQ', 'label' => '[FORMATION] Thermolaquage platine RAL 7016', 'product_id' => null, 'qty' => 24,
        'selling_price' => 3, 'discount' => 0, 'unit_price_after_discount' => 3, 'total_selling_price' => 72,
        'receipt_qty' => 0, 'invoiced_qty' => 0, 'methods_units_id' => 3, 'accounting_vats_id' => 1,
        'delivery_date' => now()->addDays(7)->toDateString()]);
    $paintPurchase->statu = 2;
    $paintPurchase->save();
    app(SubcontractShipments::class)->create($painter->id, $admin, $paintPurchase->fresh());
}

// Commande d'achat [FORMATION] passée, à réceptionner à l'atelier.
$supplier = Companies::where('label', 'like', "[FORMATION] Aciers de l'Ouest%")->latest('id')->firstOrFail();
$purchase = Purchases::create([
    'code' => 'ACH-FORM-ATELIER-' . $stamp, 'label' => '[FORMATION] Tôles atelier ' . $stamp,
    'companies_id' => $supplier->id,
    'companies_contacts_id' => $supplier->Contacts()->value('id'),
    'companies_addresses_id' => $supplier->Addresses()->value('id'),
    'statu' => 1, 'user_id' => 1,
]);
$oldTole = Products::where('code', 'FORM-TOLE-S235-3')->first();
$lines = [
    ['code' => 'FORM-TOLE-S235-2-3015', 'label' => '[FORMATION] Tôle S235 ép. 2 — 3000 × 1500', 'product_id' => $sheet->id, 'qty' => 4, 'selling_price' => 95, 'certificate_type' => '3.1'],
    ['code' => 'FORM-TRANSPORT', 'label' => '[FORMATION] Frais de transport', 'product_id' => null, 'qty' => 1, 'selling_price' => 45, 'certificate_type' => null],
];
if ($oldTole) {
    array_splice($lines, 1, 0, [['code' => $oldTole->code, 'label' => $oldTole->label, 'product_id' => $oldTole->id, 'qty' => 10, 'selling_price' => 12, 'certificate_type' => '3.1']]);
}
foreach ($lines as $i => $l) {
    PurchaseLines::create($l + [
        'purchases_id' => $purchase->id, 'tasks_id' => 0, 'ordre' => $i + 1, 'discount' => 0,
        'unit_price_after_discount' => $l['selling_price'], 'total_selling_price' => $l['selling_price'] * $l['qty'],
        'receipt_qty' => 0, 'invoiced_qty' => 0, 'methods_units_id' => 3, 'accounting_vats_id' => 1,
        'delivery_date' => now()->addDays(1)->toDateString(),
    ]);
}
$purchase->statu = 2;
$purchase->save();

echo json_encode([
    'order' => $order->id, 'resource' => $resource->id, 'service' => $service->id,
    'material' => $material->id, 'bend_running' => $bendRunning->id, 'bend_next' => $bendNext->id,
    'sheet' => $sheet->id, 'supplier' => $supplier->id, 'supplier_label' => $supplier->label,
    'purchase' => $purchase->code,
]);

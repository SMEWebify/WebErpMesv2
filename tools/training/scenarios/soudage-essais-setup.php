<?php
// Données du guide « Soudage, qualifications des soudeurs et essais / CND », rejouées par
// soudage-essais.mjs via `artisan tinker` : un poste [FORMATION] de soudage, une commande
// [FORMATION] propre au guide et, à chaque passage, une ligne neuve dont la gamme passe par
// ce poste (opération « Soudage » sans mode opératoire : le guide le choisit à l'écran).
// Le BPF de la ligne est donné ici quand l'option PRODUCTION_REQUIRE_RELEASE est active,
// pour que l'écran tâche ne montre que ce qui concerne le soudage.
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Quality\QualityControlDevice;
use App\Models\User;
use App\Models\Welding\WelderQualification;
use App\Models\Welding\WeldingProcedure;
use Illuminate\Support\Facades\DB;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Production\ProductionRelease;
use Illuminate\Support\Str;

$open = Status::where('title', 'Open')->value('id');

// Un seul jeu [FORMATION] de soudage à l'écran : modes opératoires et qualifications d'un
// passage précédent sont retirés (seulement eux : libellé / n° de certificat [FORMATION]).
$oldProcedures = WeldingProcedure::where('label', 'like', '[FORMATION]%')->pluck('id');
$oldProcedures = $oldProcedures->diff(DB::table('task_activities')->whereIn('welding_procedure_id', $oldProcedures)->pluck('welding_procedure_id'));
Task::whereIn('welding_procedure_id', $oldProcedures)->update(['welding_procedure_id' => null]);
DB::table('fileables')->where('fileable_type', WeldingProcedure::class)->whereIn('fileable_id', $oldProcedures)->delete();
WeldingProcedure::whereIn('id', $oldProcedures)->delete();
$oldQualifications = WelderQualification::where('certificate_number', 'like', '[FORMATION]%')->pluck('id');
DB::table('welder_qualification_confirmations')->whereIn('welder_qualification_id', $oldQualifications)->delete();
DB::table('fileables')->where('fileable_type', WelderQualification::class)->whereIn('fileable_id', $oldQualifications)->delete();
WelderQualification::whereIn('id', $oldQualifications)->delete();

// Poste de charge [FORMATION] de soudage (jamais un poste existant).
$weld = MethodsServices::firstOrCreate(['code' => 'FORM-SOUD'], [
    'label' => '[FORMATION] Soudage MAG', 'ordre' => 40, 'type' => 1,
    'hourly_rate' => 55, 'margin' => 0, 'color' => '#fd7e14', 'is_nesting' => 0,
    'equipment_kind' => 'welding',
]);

// Commande [FORMATION] réservée au guide.
$order = Orders::where('label', '[FORMATION] Soudage')->first();
if (! $order) {
    $model = Orders::whereHas('companie', fn ($q) => $q->where('label', 'like', '[FORMATION]%'))->latest('id')->firstOrFail();
    $order = $model->replicate(['reviewed_by', 'reviewed_at', 'review_decision', 'review_gaps', 'review_checklist',
        'quotes_id', 'n2p_last_push_at', 'n2p_last_push_status', 'n2p_last_push_error', 'n2p_last_status_event_at']);
    $order->uuid = (string) Str::uuid();
    $order->code = 'OR-FORM-SOUDAGE';
    $order->label = '[FORMATION] Soudage';
    $order->statu = 1;
    $order->save();
}

$line = OrderLines::create([
    'orders_id' => $order->id, 'ordre' => (int) OrderLines::where('orders_id', $order->id)->max('ordre') + 1,
    'code' => 'FORM-CUVE', 'label' => '[FORMATION] Cuve de rétention S235 ép. 6', 'qty' => 2,
    'delivered_qty' => 0, 'delivered_remaining_qty' => 2, 'invoiced_qty' => 0, 'invoiced_remaining_qty' => 2,
    'methods_units_id' => 3, 'selling_price' => 640, 'discount' => 0, 'accounting_vats_id' => 3,
    'delivery_date' => now()->addDays(15)->toDateString(), 'internal_delay' => now()->addDays(12)->toDateString(),
    'tasks_status' => 1, 'delivery_status' => 1, 'invoice_status' => 1,
]);

$base = ['order_lines_id' => $line->id, 'status_id' => $open, 'priority' => 2, 'origin' => '1'];
$cut = Task::create($base + ['code' => 'LASER', 'label' => 'Découpe laser', 'ordre' => 10, 'type' => 1,
    'methods_services_id' => 2, 'seting_time' => 0.25, 'unit_time' => 0.2, 'unit_cost' => 13, 'unit_price' => 40]);
$welding = Task::create($base + ['code' => 'FORM-SOUD', 'label' => 'Soudage cuve', 'ordre' => 20, 'type' => 1,
    'methods_services_id' => $weld->id, 'seting_time' => 0.5, 'unit_time' => 2, 'unit_cost' => 110, 'unit_price' => 160]);

// Manomètre [FORMATION] étalonné (les appareils [FORMATION] existants sont échus).
$trainer = User::where('email', env('TRAINING_EMAIL'))->firstOrFail();
$device = QualityControlDevice::firstOrCreate(['code' => 'F-MANO-01'], [
    'label' => '[FORMATION] Manomètre 0-16 bar', 'service_id' => $weld->id, 'user_id' => $trainer->id,
    'serial_number' => 'FORMATION-0001',
]);
$device->forceFill(['calibrated_at' => now()->subMonths(2), 'calibration_due_at' => now()->addMonths(10)])->save();

if (config('production.require_release')) {
    app(ProductionRelease::class)->release($line, $trainer);
}

echo json_encode(['order' => $order->id, 'order_code' => $order->code, 'line' => $line->id, 'cut' => $cut->id,
    'welding' => $welding->id, 'device' => $device->id]);

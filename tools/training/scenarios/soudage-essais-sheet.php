<?php
// Documents du guide soudage rendus en HTML (même vue et mêmes données que le PDF) pour que
// le navigateur du scénario les capture : un PDF ne s'affiche pas dans le navigateur sans
// interface. Attend $orderId (fiche suiveuse) ou $testId (PV d'essai) ; écrit le fichier
// dans storage/logs et renvoie son chemin.
use App\Models\Admin\Factory;
use App\Models\Quality\QualityTest;
use App\Models\Workflow\Orders;
use App\Services\Documents\ProductionSheetBuilder;
use App\Services\PdfThemeResolver;

app()->setLocale('fr');

if (isset($testId)) {
    $test = QualityTest::with(['orderLine.order.companie', 'task', 'welder', 'operator', 'device', 'approvedBy', 'createdBy', 'nonConformity'])
        ->findOrFail($testId);
    $html = view('print/quality-test', ['test' => $test, 'factory' => Factory::first()])->render();
    $file = storage_path('logs/training-pv-soudage.html');
} else {
    $order = Orders::findOrFail($orderId);
    $view = app(PdfThemeResolver::class)->customView('print/production-sheet') ?? 'print/production-sheet';
    $html = view($view, app(ProductionSheetBuilder::class)->build($order))->render();
    $file = storage_path('logs/training-sheet-soudage.html');
}

file_put_contents($file, $html);
echo json_encode(['file' => $file]);

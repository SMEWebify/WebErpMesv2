<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\EnergyConsumptionController;
use App\Http\Controllers\Api\ExportSalesOrderController;
use App\Http\Controllers\Api\InboundLeadController;
use App\Http\Controllers\Api\InboundNestController;
use App\Http\Controllers\Api\InboundProspectController;
use App\Http\Controllers\Api\RemnantController;
use App\Http\Controllers\Api\Integrations\IntegrationInboundController;
use App\Http\Controllers\Api\Integrations\PdpIntegrationController;
use App\Http\Controllers\Api\Integrations\QontoIntegrationController;
use App\Http\Controllers\Api\N2P\SheetLotStockController;
use App\Http\Controllers\Files\FileApiController;
use App\Http\Controllers\Integrations\ESignatureWebhookController;
use App\Http\Controllers\Integrations\QontoWebhookController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('integrations/qonto')->name('api.integrations.qonto.')->withoutMiddleware('auth:api')->group(function () {
    Route::get('/callback', [QontoIntegrationController::class, 'callback'])->name('callback');
    // Webhook Qonto → sans auth, signature HMAC vérifiée dans le contrôleur
    Route::post('/webhook/invoice', [QontoWebhookController::class, 'handle'])->name('webhook.invoice');
});

// Notification DocuSign Connect : HMAC vérifié par le driver, et l'enveloppe est
// toujours relue par l'API avant d'être appliquée (voir ESignatureWebhookController).
Route::post('integrations/esignature/webhook', [ESignatureWebhookController::class, 'handle'])
    ->withoutMiddleware('auth:api')
    ->middleware('throttle:120,1')
    ->name('api.integrations.esignature.webhook');

// Endpoint générique entrant : auth par HMAC/bearer via middleware integration.inbound.
// Résout l'endpoint par system_code (ex: n2p, xxx-erp, autre partenaire futur).
// throttle:120,1 = plafond bruteforce/HMAC-burn : sans auth passable, un attaquant
// pourrait forcer le calcul hash_hmac en boucle.
Route::prefix('integrations')->name('api.integrations.inbound.')->withoutMiddleware('auth:api')->group(function () {
    Route::post('/{system_code}/inbound', [IntegrationInboundController::class, 'handle'])
        ->where('system_code', '[a-z0-9_-]+')
        ->middleware(['integration.inbound', 'throttle:120,1'])
        ->name('handle');
});

// Routes externes — authentification par token Bearer (Sanctum). Chaque route exige une
// capacité du jeton + la permission métier de son propriétaire (api.ability,
// config/api_tokens.php) ; limite d'appels par jeton (RouteServiceProvider).
Route::middleware('auth:sanctum')->group(function () {
    // Nest2Prod — lecture stock ERP d'un lot tôle (rattrapage désync du mirror N2P).
    Route::get('n2p/sheet-lots/{ref}/stock', [SheetLotStockController::class, 'show'])
        ->where('ref', '[A-Za-z0-9_-]+')
        ->middleware('api.ability:stock:read')
        ->name('api.n2p.sheet-lots.stock');

    Route::get('clients',            [CompanyController::class, 'clients'])->middleware('api.ability:clients:read')->name('api.clients.index');

    // Demandes entrantes : un e-mail relevé par n8n (ou autre) devient une piste.
    Route::post('leads/inbound', [InboundLeadController::class, 'store'])
        ->middleware(['api.ability:leads:inbound', 'throttle:60,1'])
        ->name('api.leads.inbound');

    // Prospects : formulaire du site, salon, CRM tiers → société / contact (et piste).
    Route::post('prospects', [InboundProspectController::class, 'store'])
        ->middleware(['api.ability:prospects:write', 'throttle:60,1'])
        ->name('api.prospects.store');

    // Imbrications réalisées d'une FAO tierce : tôle sortie, pièces par OF, chutes.
    Route::post('nests', [InboundNestController::class, 'store'])
        ->middleware(['api.ability:nests:write', 'throttle:60,1'])
        ->name('api.nests.store');

    // Chutes (et tôles) en stock, pour imbriquer dessus depuis une FAO tierce.
    Route::get('remnants', [RemnantController::class, 'index'])->middleware('api.ability:remnants:read')->name('api.remnants.index');

    Route::middleware('api.ability:quotes:write')->group(function () {
        Route::post('quote',             [QuoteController::class,   'store'])->middleware('idempotency')->name('api.quote.store');
        Route::put('quote/{quote}',      [QuoteController::class,   'update'])->name('api.quote.update');
    });
    Route::middleware('api.ability:products:write')->group(function () {
        Route::post('product',           [ProductController::class, 'store'])->name('api.product.store');
        Route::put('product/{product}',  [ProductController::class, 'update'])->name('api.product.update');
    });

    // GED — attache un fichier (DXF, SVG, PDF, STL...) à n'importe quelle entité déclarée
    // dans FileableRegistry, y compris quote-line et order-line. Multipart, pas de base64.
    // Le fichier reçu suit exactement le même flux que l'upload React (FileStorageService).
    Route::prefix('files/json')->group(function () {
        Route::get('/list',      [FileApiController::class, 'index'])->middleware('api.ability:files:read')->name('api.files.list');
        // Contenu d'un fichier (plan, dessin de chute…) : même FilePolicy::view et même
        // journal des consultations que files.download du navigateur.
        Route::get('/{file}/download', [FileApiController::class, 'download'])
            ->middleware(['api.ability:files:read', 'audit.access:file,file'])
            ->name('api.files.download');
        Route::middleware('api.ability:files:write')->group(function () {
            Route::post('/store',    [FileApiController::class, 'store'])->name('api.files.store');
            Route::patch('/{file}',  [FileApiController::class, 'update'])->name('api.files.update');
            Route::delete('/{file}', [FileApiController::class, 'destroy'])->name('api.files.destroy');
        });
    });
});

Route::middleware('auth:api')->group(function () {

    Route::apiResource('companies', CompanyController::class)->names('api.companies');

    Route::apiResource('quote', QuoteController::class)->only(['index', 'show']);
    Route::apiResource('order', OrderController::class);
    Route::apiResource('product', ProductController::class)->only(['index', 'show']);
    Route::apiResource('tasks', TaskController::class);
    Route::apiResource('energy-consumptions', EnergyConsumptionController::class)
        ->only(['index','store'])
        ->names('api.energy-consumptions');

    Route::get('/exports/sales-orders', ExportSalesOrderController::class);






    Route::prefix('integrations/qonto')->name('api.integrations.qonto.')->group(function () {
        Route::get('/status', [QontoIntegrationController::class, 'status'])->name('status');
        Route::get('/connect', [QontoIntegrationController::class, 'connect'])->name('connect');
        Route::post('/clients/sync', [QontoIntegrationController::class, 'sync'])->name('clients.sync');
        Route::post('/clients/reconcile', [QontoIntegrationController::class, 'reconcile'])->name('clients.reconcile');
        Route::post('/clients/{wemClientId}/push', [QontoIntegrationController::class, 'push'])->name('clients.push');
        Route::post('/clients/{reviewId}/resolve', [QontoIntegrationController::class, 'resolve'])->name('clients.resolve');
        Route::post('/settings', [QontoIntegrationController::class, 'settings'])->name('settings');
        Route::post('/disconnect', [QontoIntegrationController::class, 'disconnect'])->name('disconnect');
        Route::post('/invoices/{invoiceId}/submit', [QontoIntegrationController::class, 'submitInvoice'])->name('invoices.submit');
        Route::post('/invoices/{invoiceId}/poll', [QontoIntegrationController::class, 'pollInvoice'])->name('invoices.poll');
    });

    // Facturation électronique — indépendant de la plateforme (le driver actif
    // est résolu par PdpManager depuis config('services.pdp.default')).
    Route::prefix('integrations/pdp')->name('api.integrations.pdp.')->group(function () {
        Route::get('/status', [PdpIntegrationController::class, 'status'])->name('status');
        Route::post('/invoices/{invoiceId}/submit', [PdpIntegrationController::class, 'submitInvoice'])->name('invoices.submit');
        Route::post('/invoices/{invoiceId}/poll', [PdpIntegrationController::class, 'pollInvoice'])->name('invoices.poll');
    });
});

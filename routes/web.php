<?php
use App\Http\Controllers\Api\Collaboration\WhiteboardController as ApiWhiteboardController;
use App\Http\Controllers\Api\Collaboration\WhiteboardFileController;
use App\Http\Controllers\Api\Collaboration\WhiteboardSnapshotController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Collaboration\WhiteboardController as CollaborationWhiteboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\EnergyConsumptionController;
use App\Http\Controllers\Files\FileApiController;
use App\Http\Controllers\Files\LegacyFileController;
use App\Http\Controllers\ProductionTraceController;
use App\Http\Controllers\SpreadsheetController;
use App\Http\Controllers\SpreadsheetDataController;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::group(['prefix' => LaravelLocalization::setLocale(),
                            'middleware' => [ 'localeSessionRedirect', 'localizationRedirect', 'localeViewPath' ]], function(){

    Route::middleware(['throttle:60,1'])->group(function () {
        Route::get('/guest/quote/{uuid}', 'App\Http\Controllers\GuestController@ShowQuoteDocument')->name('guest.quote.show');
        Route::get('/guest/order/{uuid}', 'App\Http\Controllers\GuestController@ShowOrderDocument')->name('guest.order.show');
        Route::get('/guest/delivery/{uuid}', 'App\Http\Controllers\GuestController@ShowDeliveryDocument')->name('guest.delivery.show');
        Route::get('/guest/nonConformitie/{uuid}/{id}', 'App\Http\Controllers\Quality\QualityNonConformityController@createNCFromDelivery')->name('guest.nonConformitie.create');
        Route::get('/guest/', 'App\Http\Controllers\GuestController@index')->name('guest');
        // Chat pour page guest (sans auth, sécurisé via UUID du devis)
        Route::get('/guest/quote/{uuid}/chats', [\App\Http\Controllers\GuestChatController::class, 'index'])->name('guest.chats.index');
        Route::post('/guest/quote/{uuid}/chats', [\App\Http\Controllers\GuestChatController::class, 'store'])->name('guest.chats.store');
        // Signature électronique (DocuSign) depuis le lien public du devis
        Route::post('/guest/quote/{uuid}/signature', [\App\Http\Controllers\GuestQuoteSignatureController::class, 'start'])->middleware('throttle:10,1')->name('guest.quote.signature.start');
        Route::get('/guest/quote/{uuid}/signature/return', [\App\Http\Controllers\GuestQuoteSignatureController::class, 'return'])->name('guest.quote.signature.return');
    });
    Route::get('/integrations/qonto/callback', [\App\Http\Controllers\Integrations\QontoSettingsController::class, 'callback'])->name('admin.integrations.qonto.callback');

    // Badgeuse d'entrée : poste connecté avec un compte de poste (workshop-kiosk), jamais anonyme.
    Route::middleware(['auth', 'throttle:30,1'])->group(function () {
        Route::get('/pointage', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::post('/pointage', [AttendanceController::class, 'store'])->name('attendance.store');
    });
    //Rating
    Route::post('/order/ratings', 'App\Http\Controllers\Workflow\OrdersRatingController@store')->middleware('throttle:10,1')->name('order.ratings.store');

    Route::prefix('customer')->name('customer.')->group(function () {
        Route::middleware('guest:customer')->group(function () {
            Route::get('login', 'App\Http\Controllers\Customer\Auth\AuthenticatedSessionController@create')->name('login');
            Route::post('login', 'App\Http\Controllers\Customer\Auth\AuthenticatedSessionController@store')->name('login.store');
        });

        Route::middleware('customer')->group(function () {
            Route::post('logout', 'App\Http\Controllers\Customer\Auth\AuthenticatedSessionController@destroy')->name('logout');
            Route::get('/', 'App\Http\Controllers\Customer\PortalController@index')->name('dashboard');
            Route::get('/orders/{order}', 'App\Http\Controllers\Customer\PortalController@showOrder')->name('orders.show');
            Route::get('/deliveries/{delivery}', 'App\Http\Controllers\Customer\PortalController@showDelivery')->name('deliveries.show');
            Route::get('/invoices/{invoice}', 'App\Http\Controllers\Customer\PortalController@showInvoice')->name('invoices.show');

            Route::prefix('rgpd')->name('rgpd.')->group(function () {
                Route::get('/',         [\App\Http\Controllers\Customer\CustomerRgpdController::class, 'index'])->name('index');
                Route::get('/export',   [\App\Http\Controllers\Customer\CustomerRgpdController::class, 'export'])->name('export');
                Route::post('/erase',   [\App\Http\Controllers\Customer\CustomerRgpdController::class, 'eraseRequest'])->name('erase');
            });
        });
    });


    Route::get('/pending-role', fn () => view('pending-role'))->middleware(['auth', 'verified'])->name('pending.role');

    // --- Setup wizard (installation initiale) ---
    // setup.open ferme les endpoints dès que Factory + comptes de base sont créés,
    // pour qu'un utilisateur post-install ne puisse pas ré-écrire la config société.
    // Chaque groupe d'étapes se ferme pour son compte (App\Support\SetupState).
    Route::middleware(['auth'])->prefix('setup')->name('setup.')->group(function () {
        Route::get('/',                    'App\Http\Controllers\Setup\SetupController@index')->middleware('setup.open:page')->name('index');
        Route::middleware('setup.open')->group(function () {
            Route::post('/company',            'App\Http\Controllers\Setup\SetupController@saveCompany')->name('company');
            Route::post('/vat',                'App\Http\Controllers\Setup\SetupController@saveVat')->name('vat');
            Route::post('/payment-condition',  'App\Http\Controllers\Setup\SetupController@savePaymentCondition')->name('payment-condition');
            Route::post('/payment-method',     'App\Http\Controllers\Setup\SetupController@savePaymentMethod')->name('payment-method');
            Route::post('/delivery',           'App\Http\Controllers\Setup\SetupController@saveDelivery')->name('delivery');
            Route::post('/unit',               'App\Http\Controllers\Setup\SetupController@saveUnit')->name('unit');
        });
        Route::post('/role',               'App\Http\Controllers\Setup\SetupController@saveRole')->middleware('setup.open:role')->name('role');
        Route::post('/estimated-budget',   'App\Http\Controllers\Setup\SetupController@saveEstimatedBudget')->middleware('setup.open:budget')->name('estimated-budget');
    });

    Route::get('/dashboard', 'App\Http\Controllers\HomeController@index')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->name('dashboard');

    // KPI JSON endpoints (session auth, consommés par les widgets React)
    Route::prefix('kpi')->name('kpi.')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->group(function () {
        Route::get('/quotes/rate',    'App\Http\Controllers\Api\KpiController@quoteRate')->name('quotes.rate');
        Route::get('/orders/monthly', 'App\Http\Controllers\Api\KpiController@ordersMonthly')->name('orders.monthly');
        Route::get('/delivery/board', 'App\Http\Controllers\Api\KpiController@deliveryBoard')->name('delivery.board');
        Route::get('/late-orders',    'App\Http\Controllers\Api\KpiController@lateOrders')->name('late.orders');
        Route::get('/recent/orders',  'App\Http\Controllers\Api\KpiController@recentOrders')->name('recent.orders');
        Route::get('/recent/quotes',     'App\Http\Controllers\Api\KpiController@recentQuotes')->name('recent.quotes');
        Route::get('/recent/invoices',   'App\Http\Controllers\Api\KpiController@recentInvoices')->name('recent.invoices');
        Route::get('/recent/deliveries', 'App\Http\Controllers\Api\KpiController@recentDeliveries')->name('recent.deliveries');
        Route::get('/recent/purchases',  'App\Http\Controllers\Api\KpiController@recentPurchases')->name('recent.purchases');
        Route::get('/top-clients',       'App\Http\Controllers\Api\KpiController@topClients')->name('top.clients');
        Route::get('/nc-stats',          'App\Http\Controllers\Api\KpiController@ncStats')->name('nc.stats');
        Route::get('/supplier-delays',   'App\Http\Controllers\Api\KpiController@supplierDelays')->name('supplier.delays');
        Route::get('/otd',               'App\Http\Controllers\Api\KpiController@otd')->name('otd');
        Route::get('/invoice-reminders', 'App\Http\Controllers\Api\KpiController@invoiceReminders')->name('invoice.reminders');
        Route::get('/non-quality-cost',  'App\Http\Controllers\Api\KpiController@nonQualityCost')->name('non.quality.cost');
        Route::get('/subcontracting',    'App\Http\Controllers\Api\KpiController@subcontracting')->name('subcontracting');
        Route::get('/my-tasks',          'App\Http\Controllers\Api\KpiController@myTasks')->name('my.tasks');
        Route::get('/my-quotes',         'App\Http\Controllers\Api\KpiController@myQuotes')->name('my.quotes');
        Route::get('/my-leads',          'App\Http\Controllers\Api\KpiController@myLeads')->name('my.leads');
        Route::get('/absences-to-validate', 'App\Http\Controllers\Api\KpiController@absencesToValidate')->name('absences.to.validate');
        Route::get('/mood',              'App\Http\Controllers\Api\KpiController@mood')->name('mood');
        Route::post('/mood',             'App\Http\Controllers\Api\KpiController@setMood')->name('mood.set');
    });

    // Assistant IA ERP
    Route::middleware(['auth', 'verified', 'has.role'])->prefix('ai')->name('ai.')->group(function () {
        Route::post('/chat', [\App\Http\Controllers\AI\AssistantChatController::class, 'chat'])->middleware('throttle:20,1')->name('chat');
        // « Réécrire sans fautes » des textes destinés au client (proposition, rien n'est enregistré)
        Route::post('/rewrite', [\App\Http\Controllers\AI\TextRewriteController::class, 'rewrite'])->middleware('throttle:30,1')->name('rewrite');
    });

    // Chat direct (commentaires sur devis, commandes, etc.)
    Route::middleware(['auth', 'verified', 'has.role'])->group(function () {
        Route::get('/chats', [\App\Http\Controllers\ChatController::class, 'index'])->name('chats.index');
        Route::post('/chats', [\App\Http\Controllers\ChatController::class, 'store'])->name('chats.store');
    });

    // Dashboard config (personnalisation par utilisateur)
    Route::middleware(['auth', 'verified', 'has.role', 'check.factory'])->group(function () {
        Route::get('/dashboard/config', 'App\Http\Controllers\DashboardConfigController@show')->name('dashboard.config.show');
        Route::put('/dashboard/config', 'App\Http\Controllers\DashboardConfigController@update')->name('dashboard.config.update');
    });

    // Vue du jour
    Route::middleware(['auth', 'verified', 'has.role', 'check.factory'])->prefix('today')->group(function () {
        Route::get('/config',              'App\Http\Controllers\TodayController@configShow')->name('today.config.show');
        Route::put('/config',              'App\Http\Controllers\TodayController@configUpdate')->name('today.config.update');
        Route::get('/invoices-overdue',    'App\Http\Controllers\TodayController@invoicesOverdue')->name('today.invoices.overdue');
        Route::get('/orders-late',         'App\Http\Controllers\TodayController@ordersLate')->name('today.orders.late');
        Route::get('/orders-due-week',     'App\Http\Controllers\TodayController@ordersDueWeek')->name('today.orders.due.week');
        Route::get('/quotes-expiring',     'App\Http\Controllers\TodayController@quotesExpiring')->name('today.quotes.expiring');
        Route::get('/leads-pending',       'App\Http\Controllers\TodayController@leadsPending')->name('today.leads.pending');
        Route::get('/recent-activity',     'App\Http\Controllers\TodayController@recentActivity')->name('today.recent.activity');
    });

    Route::group(['prefix' => 'collaboration', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        Route::get('/whiteboards', [CollaborationWhiteboardController::class, 'show'])->name('collaboration.whiteboards.index');
        Route::get('/whiteboards/{whiteboard}', [CollaborationWhiteboardController::class, 'show'])->name('collaboration.whiteboards.show');
    });

    Route::prefix('api/collaboration/whiteboards')
        ->name('api.collaboration.whiteboards.')
        ->middleware(['auth', 'verified', 'has.role', 'check.factory'])
        ->group(function () {
            Route::get('/', [ApiWhiteboardController::class, 'index'])->name('index');
            Route::post('/', [ApiWhiteboardController::class, 'store'])->name('store');
            Route::get('/{whiteboard}', [ApiWhiteboardController::class, 'show'])->name('show');
            Route::put('/{whiteboard}', [ApiWhiteboardController::class, 'update'])->name('update');

            Route::get('/{whiteboard}/snapshots', [WhiteboardSnapshotController::class, 'index'])->name('snapshots.index');
            Route::post('/{whiteboard}/snapshots', [WhiteboardSnapshotController::class, 'store'])->name('snapshots.store');

            Route::get('/{whiteboard}/files', [WhiteboardFileController::class, 'index'])->name('files.index');
            Route::post('/{whiteboard}/files', [WhiteboardFileController::class, 'store'])->name('files.store');
        });


    // reports-menu / documents-menu ne masquaient que l'entrée de menu : tout rôle
    // ouvrait ces écrans par l'URL (même faille que GHSA-xc5j-gjjv-phcm).
    Route::get('/reports', 'App\\Http\\Controllers\\ReportsController@index')->middleware(['auth', 'verified', 'has.role', 'check.factory', 'permission:reports-menu'])->name('reports');
    Route::get('/reports/accounting', 'App\\Http\\Controllers\\ReportsController@accounting')->middleware(['auth', 'verified', 'has.role', 'check.factory', 'permission:reports-menu|accounting-menu'])->name('reports.accounting');

    Route::get('/documents', [DocumentController::class, 'index'])
        ->middleware(['auth', 'verified', 'has.role', 'check.factory', 'permission:documents-menu'])
        ->name('documents.index');

    // Guides utilisateur : un dossier par guide sous resources/guides (App\Services\Guides\GuideLibrary).
    Route::middleware(['auth', 'verified', 'has.role'])->prefix('guides')->name('guides.')->group(function () {
        Route::get('/', [GuideController::class, 'index'])->name('index');
        Route::get('/{slug}', [GuideController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('show');
        Route::get('/{slug}/media/{file}', [GuideController::class, 'media'])
            ->where(['slug' => '[a-z0-9-]+', 'file' => '[A-Za-z0-9._-]+'])
            ->name('media');
    });

    Route::group(['prefix' => 'spreadsheet', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:spreadsheet-menu']], function () {
        Route::get('/', [SpreadsheetController::class, 'index'])->name('spreadsheet.index');
        Route::get('/create', [SpreadsheetController::class, 'create'])->name('spreadsheet.create');
        Route::post('/', [SpreadsheetController::class, 'store'])->name('spreadsheet.store');
        Route::get('/{spreadsheet}/edit', [SpreadsheetController::class, 'edit'])->name('spreadsheet.edit');
        Route::put('/{spreadsheet}', [SpreadsheetController::class, 'update'])->name('spreadsheet.update');
        Route::delete('/{spreadsheet}', [SpreadsheetController::class, 'destroy'])->name('spreadsheet.destroy');
        Route::post('/{spreadsheet}/save', [SpreadsheetController::class, 'save'])->name('spreadsheet.save');
    });

    Route::group(['prefix' => 'workshop', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        Route::get('/', 'App\Http\Controllers\Workshop\WorkshopController@index')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->name('workshop');
        Route::get('/Task/Lines', 'App\Http\Controllers\Workshop\WorkshopController@taskLines')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->name('workshop.task.lines');
        Route::get('/Task/Lines/json/list', 'App\Http\Controllers\Workshop\WorkshopController@taskLinesJson')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->name('workshop.task.lines.json');
        Route::get('/Task/Statu/Id/{id}', 'App\Http\Controllers\Workshop\WorkshopController@statu')->name('workshop.task.statu.id');
        Route::get('/Task/Statu', 'App\Http\Controllers\Workshop\WorkshopController@statu')->name('workshop.task.statu');
        // Écran de scan (docs/pointage-scan.md) : douchette ou caméra, mode de factory.scan_mode.
        Route::get('/Scan', 'App\Http\Controllers\Workshop\ScanStationController@index')->name('workshop.scan');
        Route::post('/Scan', 'App\Http\Controllers\Workshop\ScanStationController@scan')->middleware('throttle:120,1')->name('workshop.scan.store');
        // Réception fournisseur et documents (fiche suiveuse, bon de sous-traitance) côté atelier.
        Route::get('/Receipt', 'App\Http\Controllers\Workshop\WorkshopReceiptController@index')->name('workshop.receipt');
        Route::post('/Receipt', 'App\Http\Controllers\Workshop\WorkshopReceiptController@store')->name('workshop.receipt.store');
        Route::get('/Receipt/{receipt}/Stock', 'App\Http\Controllers\Workshop\WorkshopReceiptController@stock')->whereNumber('receipt')->name('workshop.receipt.stock');
        Route::post('/Receipt/{receipt}/Stock/{line}', 'App\Http\Controllers\Workshop\WorkshopReceiptController@storeStock')->whereNumber(['receipt', 'line'])->name('workshop.receipt.stock.store');
        Route::get('/Task/{task}/NonConformity', 'App\Http\Controllers\Workshop\WorkshopNonConformityController@create')->whereNumber('task')->name('workshop.nc.create');
        Route::post('/Task/{task}/NonConformity', 'App\Http\Controllers\Workshop\WorkshopNonConformityController@store')->whereNumber('task')->name('workshop.nc.store');
        Route::get('/Station', 'App\Http\Controllers\Workshop\WorkstationController@index')->name('workshop.station');
        Route::get('/Station/{resource}', 'App\Http\Controllers\Workshop\WorkstationController@show')->whereNumber('resource')->name('workshop.station.show');
        Route::get('/Documents', 'App\Http\Controllers\Workshop\WorkshopDocumentsController@index')->name('workshop.documents');
        Route::get('/Documents/Order/{order}/ProductionSheet', 'App\Http\Controllers\Workshop\WorkshopDocumentsController@productionSheet')->whereNumber('order')->name('workshop.documents.production-sheet');
        Route::get('/Documents/Subcontracting/{shipment}', 'App\Http\Controllers\Workshop\WorkshopDocumentsController@subcontractShipment')->whereNumber('shipment')->name('workshop.documents.subcontract-shipment');
        Route::get('/Stock/Detail/{id}', 'App\Http\Controllers\Workshop\WorkshopController@stockDetail')->name('workshop.stock.detail.id');
        Route::get('/Stock/Detail', 'App\Http\Controllers\Workshop\WorkshopController@stockDetail')->name('workshop.stock.detail');
        Route::get('/Stock/Scan', 'App\Http\Controllers\Workshop\WorkshopController@stockScan')->name('workshop.stock.scan');
        Route::get('/Cut', 'App\Http\Controllers\Products\CutDeclarationController@workshop')->middleware('permission:stock-cut-declare')->name('workshop.cut');

        Route::get('/Reports', 'App\Http\Controllers\Workshop\WorkshopController@reports')->name('workshop.reports');
        Route::get('/Reports/json', 'App\Http\Controllers\Workshop\WorkshopController@reportsJson')->name('workshop.reports.json');


        Route::get('/andon', 'App\Http\Controllers\Planning\AndonAlertController@taskAlertsDashboard')->name('workshop.andon');
        Route::post('/andon/store', 'App\Http\Controllers\Planning\AndonAlertController@triggerAlert')->name('workshop.andon.store');
        Route::post('/andon/inProgress/{id}', 'App\Http\Controllers\Planning\AndonAlertController@inProgressAlert')->name('workshop.andon.inProgress');
        Route::post('/andon/resolve/{id}', 'App\Http\Controllers\Planning\AndonAlertController@resolveAlert')->name('workshop.andon.resolve');

        Route::get('/andon/task-activity', 'App\Http\Controllers\Planning\AndonAlertController@taskActivityDashboard')->name('workshop.andon.task-activity');
        Route::get('/andon/orders-dashboard', 'App\Http\Controllers\Planning\AndonAlertController@orderWorkshopDashboard')->name('workshop.andon.orders.dashboard');
   
    });
    

    // companies-menu ne masquait que l'entrée de menu : tout rôle lisait et modifiait
    // sociétés, contacts et adresses par l'URL (GHSA-2cj6-8m44-xw88).
    Route::group(['prefix' => 'companies', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:companies-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Companies\CompaniesController@index')->name('companies');

        // JSON endpoints for React
        Route::get('/json/list', 'App\Http\Controllers\Companies\CompaniesController@listJson')->name('companies.json.list');
        Route::post('/json/store', 'App\Http\Controllers\Companies\CompaniesController@storeJson')->name('companies.json.store');
        Route::get('/json/select-data', 'App\Http\Controllers\Companies\CompaniesController@selectDataJson')->name('companies.json.select-data');
        // Répertoire Sirene : préremplissage par SIRET / SIREN / nom
        Route::get('/json/registry-search', 'App\Http\Controllers\Companies\CompaniesController@registrySearch')
            ->middleware('throttle:30,1')->name('companies.json.registry-search');

        // addresses routes
        Route::group(['prefix' => 'addresses'], function () {
            Route::post('/create/{id}', 'App\Http\Controllers\Companies\AddressesController@store')->name('addresses.store');
            Route::post('/edit/{id}', 'App\Http\Controllers\Companies\AddressesController@update')->name('addresses.update');
            Route::get('/edit/{id}', 'App\Http\Controllers\Companies\AddressesController@edit')->name('addresses.edit');
            Route::post('/json/store', 'App\Http\Controllers\Companies\AddressesController@storeJson')->name('addresses.json.store');
            Route::post('/json/update/{address}', 'App\Http\Controllers\Companies\AddressesController@updateJson')->name('addresses.json.update');
        });
    
        Route::post('/import', 'App\Http\Controllers\Admin\ImportsExportsController@importCompanies')->name('companies.import');
        Route::post('/edit/{id}', 'App\Http\Controllers\Companies\CompaniesController@update')->name('companies.edit.update');
        Route::post('/json/update/{company}', 'App\Http\Controllers\Companies\CompaniesController@updateJson')->name('companies.json.update');
        // Code d'un client chez un fournisseur (imprimé sur les commandes d'achat)
        Route::post('/supplier-codes', 'App\Http\Controllers\Companies\CustomerSupplierCodeController@store')->name('companies.supplier-codes.store');
        Route::delete('/supplier-codes/{code}', 'App\Http\Controllers\Companies\CustomerSupplierCodeController@destroy')->whereNumber('code')->name('companies.supplier-codes.destroy');
        // Annuaire : adresse electronique de facturation du client, par SIREN
        Route::get('/{id}/pdp/lookup', 'App\Http\Controllers\Companies\CompaniesController@pdpLookup')->name('companies.pdp.lookup');
        Route::get('/{id}', 'App\Http\Controllers\Companies\CompaniesController@show')->name('companies.show');
        Route::get('/{id}/json/timeline', 'App\Http\Controllers\Companies\CompaniesController@timelineJson')->name('companies.json.timeline');

        Route::get('/store/quote/{id}', 'App\Http\Controllers\Companies\CompaniesController@storeQuote')->name('companies.store.quote');
        Route::post('/store/opportunity/{id}', 'App\Http\Controllers\Companies\CompaniesController@storeOpportunity')->whereNumber('id')->middleware('permission:opportunities-menu')->name('companies.store.opportunity');

    });

    // Évaluation fournisseur : fiche société et fiche commande d'achat.
    Route::post('/companies/supplier/ratings', 'App\Http\Controllers\Companies\SupplierRatingController@store')
        ->middleware(['auth', 'verified', 'has.role', 'check.factory', 'permission:companies-menu|purchases-menu'])
        ->name('companies.ratings.store');

    Route::group(['prefix' => 'companies/contacts', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:companies-menu']], function () {
        Route::post('/create/{id}', 'App\Http\Controllers\Companies\ContactsController@store')->name('contacts.store');
        Route::match(['post', 'put'], '/edit/{id}', 'App\Http\Controllers\Companies\ContactsController@update')->name('contacts.update');
        Route::get('/edit/{id}', 'App\Http\Controllers\Companies\ContactsController@edit')->name('contacts.edit');
        Route::post('/json/store', 'App\Http\Controllers\Companies\ContactsController@storeJson')->name('contacts.json.store');
        Route::post('/json/update/{contact}', 'App\Http\Controllers\Companies\ContactsController@updateJson')->name('contacts.json.update');
    });

    Route::group(['prefix' => 'companies', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:companies-menu']], function () {
        Route::post('/{company}/document-defaults/sync-contact/{contact}', 'App\Http\Controllers\Companies\CompanyDocumentDefaultsController@syncContact')->name('companies.document-defaults.sync-contact');
        Route::post('/{company}/document-defaults/sync-address/{address}', 'App\Http\Controllers\Companies\CompanyDocumentDefaultsController@syncAddress')->name('companies.document-defaults.sync-address');
    });

    // Configurateurs externes depuis les lignes d'un devis ou d'une commande.
    // Lignes de devis / commande : open() contrôle le droit du type de document.
    Route::group(['prefix' => 'configurators', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:quotes-menu|orders-menu']], function () {
        Route::post('/{type}/{documentId}/open',    [\App\Http\Controllers\Workflow\LineConfiguratorController::class, 'open'])->where('type', 'quote|order')->whereNumber('documentId')->middleware('throttle:20,1')->name('configurators.open');
        Route::post('/sessions/{session}/result',   [\App\Http\Controllers\Workflow\LineConfiguratorController::class, 'result'])->whereUuid('session')->middleware('throttle:30,1')->name('configurators.result');
        Route::post('/sessions/{session}/apply',    [\App\Http\Controllers\Workflow\LineConfiguratorController::class, 'apply'])->whereUuid('session')->middleware('throttle:20,1')->name('configurators.apply');
        Route::post('/sessions/{session}/cancel',   [\App\Http\Controllers\Workflow\LineConfiguratorController::class, 'cancel'])->whereUuid('session')->name('configurators.cancel');
        Route::get('/return/{session}',             [\App\Http\Controllers\Workflow\LineConfiguratorController::class, 'returnPage'])->whereUuid('session')->name('configurators.return');
    });

    Route::group(['prefix' => 'leads', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:leads-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Workflow\LeadsController@index')->name('leads');
        Route::post('/edit/{id}', 'App\Http\Controllers\Workflow\LeadsController@update')->name('leads.update');
        Route::get('/store/opportunity/{id}', 'App\Http\Controllers\Workflow\LeadsController@storeOpportunity')->name('leads.store.opportunity');

        // JSON endpoints for React LeadsIndex
        Route::get('/json/list',                  'App\Http\Controllers\Workflow\LeadsController@listJson')->name('leads.json.list');
        Route::get('/json/kanban',                'App\Http\Controllers\Workflow\LeadsController@kanbanJson')->name('leads.json.kanban');
        Route::put('/json/kanban/{id}/move',      'App\Http\Controllers\Workflow\LeadsController@kanbanMoveJson')->name('leads.json.kanban-move');
        Route::post('/json/store',                'App\Http\Controllers\Workflow\LeadsController@storeJson')->name('leads.json.store');
        Route::post('/json/dictation/transcribe', [\App\Http\Controllers\Workflow\LeadDictationController::class, 'transcribe'])->middleware('throttle:20,1')->name('leads.json.dictation.transcribe');
        Route::post('/json/dictation/propose',    [\App\Http\Controllers\Workflow\LeadDictationController::class, 'propose'])->middleware('throttle:20,1')->name('leads.json.dictation.propose');
        Route::post('/json/dictation/store',      [\App\Http\Controllers\Workflow\LeadDictationController::class, 'store'])->name('leads.json.dictation.store');
        Route::post('/json/import-mail',          'App\Http\Controllers\Workflow\LeadsController@importMailJson')->middleware('throttle:30,1')->name('leads.json.import-mail');
        Route::post('/{id}/quote',                'App\Http\Controllers\Workflow\LeadsController@storeQuote')->whereNumber('id')->name('leads.store.quote');
        Route::get('/json/select-data',           'App\Http\Controllers\Workflow\LeadsController@selectDataJson')->name('leads.json.select-data');
        Route::get('/json/addresses/{companyId}', 'App\Http\Controllers\Workflow\LeadsController@addressesJson')->name('leads.json.addresses');
        Route::get('/json/contacts/{companyId}',  'App\Http\Controllers\Workflow\LeadsController@contactsJson')->name('leads.json.contacts');

        Route::get('/{id}', 'App\Http\Controllers\Workflow\LeadsController@show')->name('leads.show');
        Route::post('/{id}/json/statu', 'App\Http\Controllers\Workflow\LeadsController@changeStatusJson')->name('leads.json.statu');
        Route::post('/{id}/json/priority', 'App\Http\Controllers\Workflow\LeadsController@changePriorityJson')->name('leads.json.priority');
    });

    Route::group(['prefix' => 'opportunities', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:opportunities-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Workflow\OpportunitiesController@index')->name('opportunities');
        Route::post('/edit/{id}', 'App\Http\Controllers\Workflow\OpportunitiesController@update')->name('opportunities.update');
        Route::get('/store/quote/{id}', 'App\Http\Controllers\Workflow\OpportunitiesController@storeQuote')->name('opportunities.store.quote');

        // JSON endpoints for React OpportunitiesIndex
        Route::get('/json/list',                  'App\Http\Controllers\Workflow\OpportunitiesController@listJson')->name('opportunities.json.list');
        Route::get('/json/kanban',                'App\Http\Controllers\Workflow\OpportunitiesController@kanbanJson')->name('opportunities.json.kanban');
        Route::put('/json/kanban/{id}/move',      'App\Http\Controllers\Workflow\OpportunitiesController@kanbanMoveJson')->name('opportunities.json.kanban-move');
        Route::post('/json/store',                'App\Http\Controllers\Workflow\OpportunitiesController@storeJson')->name('opportunities.json.store');
        Route::get('/json/select-data',           'App\Http\Controllers\Workflow\OpportunitiesController@selectDataJson')->name('opportunities.json.select-data');
        Route::get('/json/addresses/{companyId}', 'App\Http\Controllers\Workflow\OpportunitiesController@addressesJson')->name('opportunities.json.addresses');
        Route::get('/json/contacts/{companyId}',  'App\Http\Controllers\Workflow\OpportunitiesController@contactsJson')->name('opportunities.json.contacts');

        // Calendrier commercial (activités + événements)
        Route::get('/calendar',        'App\Http\Controllers\Workflow\OpportunityCalendarController@index')->name('opportunities.calendar');
        Route::get('/calendar/events', 'App\Http\Controllers\Workflow\OpportunityCalendarController@events')->name('opportunities.calendar.events');

        // Visite sur site (écran mobile : photos, cotes, mémo vocal, compte rendu)
        Route::patch('/visits/{visit}/json',          'App\Http\Controllers\Workflow\OpportunityVisitsController@update')->name('opportunities.visits.update');
        Route::post('/visits/{visit}/json/transcribe', 'App\Http\Controllers\Workflow\OpportunityVisitsController@transcribe')->middleware('throttle:20,1')->name('opportunities.visits.transcribe');
        Route::post('/visits/{visit}/json/report',     'App\Http\Controllers\Workflow\OpportunityVisitsController@report')->middleware('throttle:10,1')->name('opportunities.visits.report');
        Route::post('/visits/{visit}/json/validate',   'App\Http\Controllers\Workflow\OpportunityVisitsController@validateVisit')->name('opportunities.visits.validate');
        Route::delete('/visits/{visit}/json',         'App\Http\Controllers\Workflow\OpportunityVisitsController@destroy')->name('opportunities.visits.destroy');

        Route::get('/{id}', 'App\Http\Controllers\Workflow\OpportunitiesController@show')->middleware('audit.access:opportunity,id')->name('opportunities.show');
        Route::post('/{id}/json/statu', 'App\Http\Controllers\Workflow\OpportunitiesController@changeStatusJson')->name('opportunities.json.statu');
        Route::post('/{id}/json/loss-reason', 'App\Http\Controllers\Workflow\OpportunitiesController@lossReasonJson')->name('opportunities.json.loss-reason');
        Route::get('/{id}/json/summary', 'App\Http\Controllers\Workflow\OpportunitySummaryController@summary')->name('opportunities.json.summary');
        Route::get('/{id}/json/timeline', 'App\Http\Controllers\Workflow\OpportunitySummaryController@timeline')->name('opportunities.json.timeline');
        // Registre des risques (clôture d'un risque critique contrôlée par AffairRiskRegister : affair-risk-close)
        Route::get('/{id}/json/risks', 'App\Http\Controllers\Workflow\AffairRisksController@index')->name('opportunities.json.risks');
        Route::post('/{id}/json/risks', 'App\Http\Controllers\Workflow\AffairRisksController@store')->middleware('permission:opportunities-menu')->name('opportunities.json.risks.store');
        Route::put('/{id}/json/risks/{risk}', 'App\Http\Controllers\Workflow\AffairRisksController@update')->middleware('permission:opportunities-menu')->name('opportunities.json.risks.update');
        Route::get('/{id}/visit', 'App\Http\Controllers\Workflow\OpportunityVisitsController@show')->name('opportunities.visit');
        Route::post('/{id}/visits/json', 'App\Http\Controllers\Workflow\OpportunityVisitsController@store')->name('opportunities.visits.store');
    });

    // Activités et événements commerciaux : fiche opportunité et onglet « Activités
    // commerciales » de la fiche société (relance posée sur le client seul).
    Route::group(['prefix' => 'opportunities', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:opportunities-menu|companies-menu']], function () {
        Route::post('/store/activity/{id}', 'App\Http\Controllers\Workflow\OpportunityActivitiesController@store')->name('opportunities.store.activity');
        Route::post('/store/event/{id}', 'App\Http\Controllers\Workflow\OpportunityEventsController@store')->name('opportunities.store.event');
        Route::post('/update/activity/{id}', 'App\Http\Controllers\Workflow\OpportunityActivitiesController@update')->name('opportunities.update.activity');
        Route::post('/update/event/{id}', 'App\Http\Controllers\Workflow\OpportunityEventsController@update')->name('opportunities.update.event');
    });

    Route::group(['prefix' => 'quotes', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'check.task.status', 'permission:quotes-menu']], function () {
        //quote
        Route::get('/', 'App\Http\Controllers\Workflow\QuotesController@index')->name('quotes');
        Route::get('/lines', 'App\Http\Controllers\Workflow\QuoteLinesController@index')->name('quotes-lines');
        Route::get('/lines/json', 'App\Http\Controllers\Workflow\QuoteLinesController@listJson')->name('quote-lines.json.list');
        Route::post('/edit/{id}', 'App\Http\Controllers\Workflow\QuotesController@update')->name('quotes.update');
        // JSON API for React QuotesIndex
        Route::get('/json/list', 'App\Http\Controllers\Workflow\QuotesController@listJson')->name('quotes.json.list');
        Route::post('/json/store', 'App\Http\Controllers\Workflow\QuotesController@storeJson')->name('quotes.json.store');
        Route::get('/json/select-data', 'App\Http\Controllers\Workflow\QuotesController@selectDataJson')->name('quotes.json.select-data');
        Route::get('/json/addresses/{companyId}', 'App\Http\Controllers\Workflow\QuotesController@addressesJson')->name('quotes.json.addresses');
        Route::get('/json/contacts/{companyId}', 'App\Http\Controllers\Workflow\QuotesController@contactsJson')->name('quotes.json.contacts');
        Route::post('/json/address', 'App\Http\Controllers\Workflow\QuotesController@storeAddressJson')->name('quotes.json.address.store');
        Route::post('/json/contact', 'App\Http\Controllers\Workflow\QuotesController@storeContactJson')->name('quotes.json.contact.store');
        Route::get('/json/templates', 'App\Http\Controllers\Workflow\QuotesController@templatesJson')->name('quotes.json.templates');
        Route::get('/json/loss-stats', 'App\Http\Controllers\Workflow\QuotesController@lossStatsJson')->name('quotes.json.loss-stats');
        Route::post('/{id}/duplicate', 'App\Http\Controllers\Workflow\QuotesController@duplicate')->name('quotes.duplicate');
        Route::post('/{id}/revision', 'App\Http\Controllers\Workflow\QuotesController@newRevision')->name('quotes.revision');
        Route::post('/{id}/variant', 'App\Http\Controllers\Workflow\QuotesController@newVariant')->name('quotes.variant');
        Route::post('/{id}/family/close', 'App\Http\Controllers\Workflow\QuotesController@closeFamily')->name('quotes.family.close');
        Route::post('/{id}/review', 'App\Http\Controllers\Workflow\QuotesController@updateReview')->whereNumber('id')->name('quotes.review.update');
        Route::post('/{id}/margin/apply', 'App\Http\Controllers\Workflow\QuotesController@applyMargin')->whereNumber('id')->name('quotes.margin.apply');
        Route::post('/{id}/save-as-template','App\Http\Controllers\Workflow\QuotesController@saveAsTemplate')->name('quotes.save-template');
        Route::delete('/{id}/template', 'App\Http\Controllers\Workflow\QuotesController@destroyTemplate')->name('quotes.template.destroy');
        Route::get('/{id}', 'App\Http\Controllers\Workflow\QuotesController@show')->middleware('audit.access:quote,id')->name('quotes.show');
        Route::post('/{id}/json/statu', 'App\Http\Controllers\Workflow\QuotesController@changeStatusJson')->name('quotes.json.statu');
        Route::post('/{id}/json/loss-reason', 'App\Http\Controllers\Workflow\QuotesController@lossReasonJson')->name('quotes.json.loss-reason');
        //quote line
        Route::post('/{idQuote}/edit-detail-lines/{id}', 'App\Http\Controllers\Workflow\QuoteLinesController@update')->name('quotes.update.detail.line');
        Route::post('/{idQuote}/edit-detail-lines/{id}/image', 'App\Http\Controllers\Workflow\QuoteLinesController@StoreImage')->name('quotes.update.detail.picture');
        Route::post('/{idQuote}/lines/import', 'App\Http\Controllers\Workflow\QuoteLinesController@import')->name('quotes.lines.import');
        // JSON API for React QuoteLinesPage
        Route::get('/{quoteId}/lines/json', 'App\Http\Controllers\Workflow\QuoteLinesController@linesForQuoteJson')->name('quotes.lines.json.for-quote');
        Route::get('/{quoteId}/lines/json/select-data', 'App\Http\Controllers\Workflow\QuoteLinesController@selectDataForQuoteJson')->name('quotes.lines.json.select-data');
        Route::get('/{quoteId}/lines/json/import-sources', 'App\Http\Controllers\Workflow\QuoteLinesController@importSourcesJson')->name('quotes.lines.json.import-sources');
        Route::post('/{quoteId}/lines/json/import-from', 'App\Http\Controllers\Workflow\QuoteLinesController@importFromJson')->name('quotes.lines.json.import-from');
        // Dictée : audio → texte → lignes en brouillon (rien d'écrit), puis création des lignes validées
        Route::post('/{quoteId}/lines/json/dictation/transcribe', [\App\Http\Controllers\Workflow\QuoteDictationController::class, 'transcribe'])->whereNumber('quoteId')->middleware('throttle:20,1')->name('quotes.lines.json.dictation.transcribe');
        Route::post('/{quoteId}/lines/json/dictation/propose', [\App\Http\Controllers\Workflow\QuoteDictationController::class, 'propose'])->whereNumber('quoteId')->middleware('throttle:20,1')->name('quotes.lines.json.dictation.propose');
        Route::post('/{quoteId}/lines/json/dictation/store', 'App\Http\Controllers\Workflow\QuoteLinesController@storeDictatedJson')->whereNumber('quoteId')->name('quotes.lines.json.dictation.store');
        // Import DPGF : dépôt du classeur → aperçu recalculé (rien d'écrit), puis création des lignes relues
        Route::post('/{quoteId}/lines/json/dpgf/preview', [\App\Http\Controllers\Workflow\QuoteDpgfController::class, 'preview'])->whereNumber('quoteId')->middleware('throttle:30,1')->name('quotes.lines.json.dpgf.preview');
        Route::post('/{quoteId}/lines/json/dpgf/analyse', [\App\Http\Controllers\Workflow\QuoteDpgfController::class, 'analyse'])->whereNumber('quoteId')->middleware('throttle:60,1')->name('quotes.lines.json.dpgf.analyse');
        Route::post('/{quoteId}/lines/json/dpgf/store', 'App\Http\Controllers\Workflow\QuoteLinesController@storeDpgfJson')->whereNumber('quoteId')->name('quotes.lines.json.dpgf.store');
        Route::get('/{quoteId}/lines/json/price-list/{productId}', 'App\Http\Controllers\Workflow\QuoteLinesController@priceListForProductJson')->name('quotes.lines.json.price-list');
        Route::post('/{quoteId}/lines/json/store', 'App\Http\Controllers\Workflow\QuoteLinesController@storeLineJson')->name('quotes.lines.json.store');
        Route::post('/{quoteId}/lines/json/price-increase', 'App\Http\Controllers\Workflow\QuoteLinesController@priceIncreaseJson')->name('quotes.lines.json.price-increase');
        Route::post('/{quoteId}/lines/json/discount', 'App\Http\Controllers\Workflow\QuoteLinesController@discountAllJson')->name('quotes.lines.json.discount');
        Route::put('/{quoteId}/lines/json/{id}', 'App\Http\Controllers\Workflow\QuoteLinesController@updateLineJson')->name('quotes.lines.json.update');
        Route::delete('/{quoteId}/lines/json/{id}', 'App\Http\Controllers\Workflow\QuoteLinesController@destroyLineJson')->name('quotes.lines.json.destroy');
        Route::post('/{quoteId}/lines/json/{id}/duplicate', 'App\Http\Controllers\Workflow\QuoteLinesController@duplicateLineJson')->name('quotes.lines.json.duplicate');
        Route::post('/{quoteId}/lines/json/{id}/breakdown', 'App\Http\Controllers\Workflow\QuoteLinesController@breakDownLineJson')->name('quotes.lines.json.breakdown');
        Route::post('/{quoteId}/lines/json/{id}/move', 'App\Http\Controllers\Workflow\QuoteLinesController@moveLineJson')->name('quotes.lines.json.move');
        Route::post('/{quoteId}/lines/json/reorder', 'App\Http\Controllers\Workflow\QuoteLinesController@reorderJson')->name('quotes.lines.json.reorder');
        Route::post('/{quoteId}/lines/json/store-order', 'App\Http\Controllers\Workflow\QuoteLinesController@storeOrderJson')->name('quotes.lines.json.store-order');
        Route::get('/{quoteId}/lines/json/required-operations', 'App\Http\Controllers\Workflow\QuoteLinesController@requiredOperationsJson')->name('quotes.lines.json.required-operations');
        Route::post('/{quoteId}/lines/json/import-cad', 'App\Http\Controllers\Workflow\QuoteLinesController@importCadJson')->name('quotes.lines.json.import-cad');
        Route::post('/{quoteId}/lines/json/create-products',    'App\Http\Controllers\Workflow\QuoteLinesController@createProductsFromLinesJson')->middleware('permission:products-edit')->name('quotes.lines.json.create-products');
        Route::post('/{quoteId}/lines/json/{id}/create-product', 'App\Http\Controllers\Workflow\QuoteLinesController@createProductJson')->middleware('permission:products-edit')->name('quotes.lines.json.create-product');
        Route::get('/{quoteId}/lines/json/{id}/tasks', 'App\Http\Controllers\Workflow\QuoteLinesController@tasksForLineJson')->name('quotes.lines.json.tasks');
        Route::patch('/{quoteId}/lines/json/{id}/calculated-price', 'App\Http\Controllers\Workflow\QuoteLinesController@toggleCalculatedPriceJson')->name('quotes.lines.json.calculated-price');
        Route::patch('/{quoteId}/lines/json/{id}/presentation', 'App\Http\Controllers\Workflow\QuoteLinesController@presentationJson')->name('quotes.lines.json.presentation');
        Route::get('/{idQuote}/lines/{id}/detail-edit', 'App\Http\Controllers\Workflow\QuoteLinesController@detailEdit')->name('quotes.lines.detail.edit');
        // NEST2BEND : session d'iframe (STEP de la GED envoyé côté serveur) puis relecture du résultat.
        Route::post('/{quoteId}/lines/{id}/nest2bend/session', [\App\Http\Controllers\Workflow\BendingSimulationController::class, 'store'])->whereNumber(['quoteId', 'id'])->middleware('throttle:20,1')->name('quotes.lines.nest2bend.session');
        Route::post('/{quoteId}/lines/{id}/nest2bend/result', [\App\Http\Controllers\Workflow\BendingSimulationController::class, 'complete'])->whereNumber(['quoteId', 'id'])->middleware('throttle:30,1')->name('quotes.lines.nest2bend.result');
        // « Récupérer la fiche » : nouvel essai du PDF de réglage (mis en page à chaque appel chez NEST2BEND).
        Route::post('/{quoteId}/lines/{id}/nest2bend/sheet', [\App\Http\Controllers\Workflow\BendingSimulationController::class, 'sheet'])->whereNumber(['quoteId', 'id'])->middleware('throttle:10,1')->name('quotes.lines.nest2bend.sheet');
        Route::post('/{id}/delivery-simulation', 'App\Http\Controllers\Workflow\QuotesController@simulateDelivery')->name('quotes.delivery.simulation');
        //Project estimate
        Route::post('project-estimate/save/{id}', 'App\Http\Controllers\Workflow\QuotesController@saveProjectEstimate')->name('quotes.project.estimates');
        //import
        Route::post('/import', 'App\Http\Controllers\Admin\ImportsExportsController@importQuotes')->name('quotes.import');
        
    });
    

    Route::group(['prefix' => 'orders', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'check.task.status', 'permission:orders-menu']], function () {
        //order
        Route::get('/', 'App\Http\Controllers\Workflow\OrdersController@index')->name('orders');
        Route::get('/lines', 'App\Http\Controllers\Workflow\OrderLinesController@index')->name('orders-lines');
        Route::get('/lines/json', 'App\Http\Controllers\Workflow\OrderLinesController@listJson')->name('order-lines.json.list');
        // Bon pour fabrication (bureau d'études)
        Route::post('/lines/json/{id}/release',   'App\Http\Controllers\Workflow\OrderLinesController@releaseJson')->middleware('permission:production-release')->name('order-lines.json.release');
        Route::delete('/lines/json/{id}/release', 'App\Http\Controllers\Workflow\OrderLinesController@revokeReleaseJson')->middleware('permission:production-release')->name('order-lines.json.release.revoke');
        Route::post('/edit/{id}', 'App\Http\Controllers\Workflow\OrdersController@update')->name('orders.update');
        // JSON endpoints for React OrdersIndex
        Route::get('/json/list',                  'App\Http\Controllers\Workflow\OrdersController@listJson')->name('orders.json.list');
        Route::post('/json/store',                'App\Http\Controllers\Workflow\OrdersController@storeJson')->name('orders.json.store');
        Route::get('/json/select-data',           'App\Http\Controllers\Workflow\OrdersController@selectDataJson')->name('orders.json.select-data');
        Route::get('/json/addresses/{companyId}', 'App\Http\Controllers\Workflow\OrdersController@addressesJson')->name('orders.json.addresses');
        Route::get('/json/contacts/{companyId}',  'App\Http\Controllers\Workflow\OrdersController@contactsJson')->name('orders.json.contacts');
        Route::post('/json/address/store',        'App\Http\Controllers\Workflow\OrdersController@storeAddressJson')->name('orders.json.address.store');
        Route::post('/json/contact/store',        'App\Http\Controllers\Workflow\OrdersController@storeContactJson')->name('orders.json.contact.store');
        Route::get('/{id}', 'App\Http\Controllers\Workflow\OrdersController@show')->middleware('audit.access:order,id')->name('orders.show');
        Route::post('/{id}/json/statu', 'App\Http\Controllers\Workflow\OrdersController@changeStatusJson')->name('orders.json.statu');
        Route::get('/{id}/json/purchase-history', 'App\Http\Controllers\Workflow\OrdersController@purchaseHistoryJson')->name('orders.json.purchase-history');
        // Revue de contrat (visa contrôlé par ContractReview : contract-review-approve)
        Route::get('/{id}/json/contract-review',           'App\Http\Controllers\Workflow\OrderContractReviewController@show')->name('orders.json.contract-review');
        Route::put('/{id}/json/contract-review',           'App\Http\Controllers\Workflow\OrderContractReviewController@update')->name('orders.json.contract-review.update');
        Route::post('/{id}/json/contract-review/decision', 'App\Http\Controllers\Workflow\OrderContractReviewController@decide')->name('orders.json.contract-review.decide');
        // Avenants : la création rouvre la revue, le visa de la revue clôt l'avenant (OrderAmendments)
        Route::post('/{id}/json/amendments',                     'App\Http\Controllers\Workflow\OrderContractReviewController@storeAmendment')->name('orders.json.amendments.store');
        Route::post('/{id}/json/amendments/{amendment}/cancel',  'App\Http\Controllers\Workflow\OrderContractReviewController@cancelAmendment')->name('orders.json.amendments.cancel');
        Route::post('/{order}/calculate-task-dates', 'App\Http\Controllers\Workflow\OrdersController@calculateTaskDates')->middleware('permission:scheduling-menu')->name('orders.calculate.task.dates');
        //order line
        Route::post('/{idOrder}/edit-detail-lines/{id}', 'App\Http\Controllers\Workflow\OrderLinesController@update')->name('orders.update.detail.line');
        Route::post('/{idOrder}/edit-detail-lines/{id}/image', 'App\Http\Controllers\Workflow\OrderLinesController@StoreImage')->name('orders.update.detail.picture');
        Route::post('/{idOrder}/lines/import', 'App\Http\Controllers\Workflow\OrderLinesController@import')->name('orders.lines.import');
        // JSON API — React OrderLinesPage
        Route::get('/{orderId}/lines/json',                             'App\Http\Controllers\Workflow\OrderLinesController@linesForOrderJson')->name('orders.lines.json.for-order');
        Route::get('/{orderId}/lines/json/select-data',                 'App\Http\Controllers\Workflow\OrderLinesController@selectDataForOrderJson')->name('orders.lines.json.select-data');
        Route::get('/{orderId}/lines/json/price-list/{productId}',      'App\Http\Controllers\Workflow\OrderLinesController@priceListForProductJson')->name('orders.lines.json.price-list');
        Route::post('/{orderId}/lines/json/store',                      'App\Http\Controllers\Workflow\OrderLinesController@storeLineJson')->name('orders.lines.json.store');
        Route::put('/{orderId}/lines/json/{id}',                        'App\Http\Controllers\Workflow\OrderLinesController@updateLineJson')->name('orders.lines.json.update');
        Route::delete('/{orderId}/lines/json/{id}',                     'App\Http\Controllers\Workflow\OrderLinesController@destroyLineJson')->name('orders.lines.json.destroy');
        Route::post('/{orderId}/lines/json/{id}/duplicate',             'App\Http\Controllers\Workflow\OrderLinesController@duplicateLineJson')->name('orders.lines.json.duplicate');
        Route::post('/{orderId}/lines/json/{id}/breakdown',             'App\Http\Controllers\Workflow\OrderLinesController@breakDownLineJson')->name('orders.lines.json.breakdown');
        Route::post('/{orderId}/lines/json/{id}/move',                  'App\Http\Controllers\Workflow\OrderLinesController@moveLineJson')->name('orders.lines.json.move');
        Route::post('/{orderId}/lines/json/release',                    'App\Http\Controllers\Workflow\OrderLinesController@releaseManyJson')->middleware('permission:production-release')->name('orders.lines.json.release');
        Route::post('/{orderId}/lines/json/dossier',                    'App\Http\Controllers\Workflow\OrderLinesController@dossierManyJson')->middleware('permission:dossier-validate')->name('orders.lines.json.dossier');
        Route::post('/{orderId}/lines/json/reorder',                    'App\Http\Controllers\Workflow\OrderLinesController@reorderJson')->name('orders.lines.json.reorder');
        Route::post('/{orderId}/lines/json/price-increase',             'App\Http\Controllers\Workflow\OrderLinesController@priceIncreaseJson')->name('orders.lines.json.price-increase');
        Route::post('/{orderId}/lines/json/discount',                   'App\Http\Controllers\Workflow\OrderLinesController@discountAllJson')->name('orders.lines.json.discount');
        Route::get('/{idOrder}/lines/{id}/detail-edit',                 'App\Http\Controllers\Workflow\OrderLinesController@detailEdit')->middleware('audit.access:order-line,id')->name('orders.lines.detail.edit');
        Route::get('/{orderId}/lines/json/{id}/delay-history',          'App\Http\Controllers\Workflow\OrderLinesController@delayHistoryJson')->name('orders.lines.json.delay-history');
        Route::get('/{orderId}/lines/json/{id}/tasks',                  'App\Http\Controllers\Workflow\OrderLinesController@tasksForLineJson')->name('orders.lines.json.tasks');
        Route::patch('/{orderId}/lines/json/{id}/calculated-price',     'App\Http\Controllers\Workflow\OrderLinesController@toggleCalculatedPriceJson')->name('orders.lines.json.calculated-price');
        Route::post('/{orderId}/lines/json/{id}/cancel',                'App\Http\Controllers\Workflow\OrderLinesController@cancelLineJson')->name('orders.lines.json.cancel');
        Route::post('/{orderId}/lines/json/store-delivery',             'App\Http\Controllers\Workflow\OrderLinesController@storeDeliveryJson')->name('orders.lines.json.store-delivery');
        Route::post('/{orderId}/lines/json/store-invoice',              'App\Http\Controllers\Workflow\OrderLinesController@storeInvoiceJson')->name('orders.lines.json.store-invoice');
        Route::post('/{orderId}/lines/json/create-products',            'App\Http\Controllers\Workflow\OrderLinesController@createProductsFromLinesJson')->middleware('permission:products-edit')->name('orders.lines.json.create-products');
        Route::post('/{orderId}/lines/json/link-products',              'App\Http\Controllers\Workflow\OrderLinesController@linkProductsToLinesJson')->name('orders.lines.json.link-products');
        Route::post('/{orderId}/lines/json/dictation/transcribe', [\App\Http\Controllers\Workflow\OrderDictationController::class, 'transcribe'])->whereNumber('orderId')->middleware('throttle:20,1')->name('orders.lines.json.dictation.transcribe');
        Route::post('/{orderId}/lines/json/dictation/propose', [\App\Http\Controllers\Workflow\OrderDictationController::class, 'propose'])->whereNumber('orderId')->middleware('throttle:20,1')->name('orders.lines.json.dictation.propose');
        Route::post('/{orderId}/lines/json/dictation/store', 'App\Http\Controllers\Workflow\OrderLinesController@storeDictatedJson')->whereNumber('orderId')->name('orders.lines.json.dictation.store');
        Route::post('/{orderId}/lines/json/import-cad',                 'App\Http\Controllers\Workflow\OrderLinesController@importCadJson')->name('orders.lines.json.import-cad');
        //import
        Route::post('/import', 'App\Http\Controllers\Admin\ImportsExportsController@importOrders')->name('orders.import');
        //construction site
        Route::post('/{id}/site', 'App\Http\Controllers\Workflow\OrderSiteController@store')->name('orders.site.store');
        Route::put('/{order}/site/{site}', 'App\Http\Controllers\Workflow\OrderSiteController@update')->name('orders.site.update');
        Route::delete('/{order}/site/{site}', 'App\Http\Controllers\Workflow\OrderSiteController@destroy')->name('orders.site.destroy');
        Route::post('/{order}/site/{site}/implantation', 'App\Http\Controllers\Workflow\OrderSiteController@storeImplantation')->name('orders.site.implantation.store');
        Route::put('/{order}/site/{site}/implantation/{implantation}', 'App\Http\Controllers\Workflow\OrderSiteController@updateImplantation')->name('orders.site.implantation.update');
        Route::delete('/{order}/site/{site}/implantation/{implantation}', 'App\Http\Controllers\Workflow\OrderSiteController@destroyImplantation')->name('orders.site.implantation.destroy');
    });

    Route::group(['prefix' => 'pre-orders', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'check.task.status', 'permission:orders-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Workflow\PreOrdersController@index')->name('pre-orders.index');
        Route::post('/upload', 'App\Http\Controllers\Workflow\PreOrdersController@upload')->name('pre-orders.upload');
        Route::get('/pdf/{preOrder}', 'App\Http\Controllers\Workflow\PreOrdersController@pdf')->name('pre-orders.pdf');
        Route::get('/{preOrder}', 'App\Http\Controllers\Workflow\PreOrdersController@show')->name('pre-orders.show');
        Route::get('/{preOrder}/source-pdf', 'App\Http\Controllers\Workflow\PreOrdersController@sourcePdf')->name('pre-orders.source-pdf');
        Route::get('/{preOrder}/lines/{line}/image', 'App\Http\Controllers\Workflow\PreOrdersController@lineImage')->name('pre-orders.line-image');
        Route::post('/{preOrder}/matching', 'App\Http\Controllers\Workflow\PreOrdersController@matchArticles')->name('pre-orders.matching');
        Route::post('/{preOrder}/lines/{line}/accept-matching', 'App\Http\Controllers\Workflow\PreOrdersController@acceptMatching')->name('pre-orders.accept-matching');
        Route::post('/{preOrder}/accept-all-matching', 'App\Http\Controllers\Workflow\PreOrdersController@acceptAllMatching')->name('pre-orders.accept-all-matching');
        Route::get('/{preOrder}/export-zero-price', 'App\Http\Controllers\Workflow\PreOrdersController@exportZeroPriceCsv')->name('pre-orders.export-zero-price');
        Route::post('/{preOrder}/convert', 'App\Http\Controllers\Workflow\PreOrdersController@convert')->name('pre-orders.convert');
        Route::delete('/{preOrder}', 'App\Http\Controllers\Workflow\PreOrdersController@destroy')->name('pre-orders.destroy');
    });

    // ARC — les noms de route suivent le nom de table (order_confirmations) pour que
    // NextPreviousTrait résolve order.confirmations.show tout seul.
    Route::group(['prefix' => 'order-confirmations', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:order-confirmations-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Workflow\OrderConfirmationsController@index')->name('order.confirmations');
        Route::get('/json/list', 'App\Http\Controllers\Workflow\OrderConfirmationsController@listJson')->name('order.confirmations.json.list');
        Route::post('/from-order/{order}', 'App\Http\Controllers\Workflow\OrderConfirmationsController@storeFromOrder')->name('order.confirmations.store.from.order');
        Route::post('/json/{id}/send', 'App\Http\Controllers\Workflow\OrderConfirmationsController@sendJson')->name('order.confirmations.json.send');
        Route::get('/{id}', 'App\Http\Controllers\Workflow\OrderConfirmationsController@show')->name('order.confirmations.show');
    });

    // Les permissions *-menu ne masquaient que l'entrée de menu : tout rôle lisait et
    // modifiait devis, commandes, ARC, BL, factures et achats par l'URL (même faille
    // que GHSA-rqxq-q992-xj2h pour les articles). Chaque groupe porte désormais sa
    // permission ; restent hors verrou les deux routes partagées ci-dessous.
    Route::middleware(['auth', 'verified', 'has.role', 'check.factory'])->group(function () {
        // Lignes d'un BL : aussi lues par l'écran Retours (returns-menu).
        Route::get('/deliverys/json/{id}/lines', 'App\Http\Controllers\Workflow\DeliverysController@linesJson')
            ->middleware('permission:deliverys-menu|returns-menu')->name('deliverys.json.lines');
        // Sélecteur société → adresse / contact des fiches piste, opportunité, devis,
        // commande, facture et achat (include/form/form-select-companie).
        Route::get('/invoices/company-ac', 'App\Http\Controllers\Workflow\InvoicesController@companyAddressContact')->name('invoices.company-ac');
    });

    Route::group(['prefix' => 'deliverys', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:deliverys-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Workflow\DeliverysController@index')->name('deliverys');
        Route::get('/request', 'App\Http\Controllers\Workflow\DeliverysController@request')->name('deliverys-request');
        // JSON API for React DeliverysRequest
        Route::get('/request/company-data', 'App\Http\Controllers\Workflow\DeliverysController@requestCompanyData')->name('deliverys-request.company-data');
        Route::post('/request/store', 'App\Http\Controllers\Workflow\DeliverysController@storeDeliveryNoteApi')->name('deliverys-request.store');
        Route::post('/edit/{id}', 'App\Http\Controllers\Workflow\DeliverysController@update')->name('deliverys.update');
        Route::get('/company-ac', 'App\Http\Controllers\Workflow\DeliverysController@companyAc')->name('deliverys.company-ac');
        Route::post('/{id}/json/statu', 'App\Http\Controllers\Workflow\DeliverysController@changeStatusJson')->name('deliverys.json.statu');
        Route::post('/{id}/json/line/{lineId}/not-chargeable', 'App\Http\Controllers\Workflow\DeliverysController@markLineNotChargeable')->name('deliverys.line.not-chargeable');
        Route::post('/{id}/json/line/{lineId}/cancel', 'App\Http\Controllers\Workflow\DeliverysController@cancelLine')->name('deliverys.line.cancel');
        // JSON API for React DeliverysIndex
        Route::get('/json/list', 'App\Http\Controllers\Workflow\DeliverysController@listJson')->name('deliverys.json.list');
        Route::post('{id}/packaging/store/', 'App\Http\Controllers\Workflow\DeliverysController@packagingsStore')->name('deliverys.packagings.store');
        Route::post('{id}/packaging/update/', 'App\Http\Controllers\Workflow\DeliverysController@packagingsUpdate')->name('deliverys.packagings.update');
        Route::get('/{id}', 'App\Http\Controllers\Workflow\DeliverysController@show')->name('deliverys.show');
    });

    Route::group(['prefix' => 'returns', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:returns-menu']], function () {
        Route::get('/', 'App\\Http\\Controllers\\Workflow\\ReturnsController@index')->name('returns');
        Route::get('/json/list', 'App\\Http\\Controllers\\Workflow\\ReturnsController@listJson')->name('returns.json.list');
        Route::post('/json/store', 'App\\Http\\Controllers\\Workflow\\ReturnsController@storeJson')->name('returns.json.store');
        Route::post('/json/{id}/diagnose', 'App\\Http\\Controllers\\Workflow\\ReturnsController@diagnoseJson')->name('returns.json.diagnose');
        Route::post('/json/{id}/reopen', 'App\\Http\\Controllers\\Workflow\\ReturnsController@reopenJson')->name('returns.json.reopen');
        Route::post('/json/{id}/close', 'App\\Http\\Controllers\\Workflow\\ReturnsController@closeJson')->name('returns.json.close');
        Route::get('/{id}', 'App\\Http\\Controllers\\Workflow\\ReturnsController@show')->name('returns.show');
    });

    Route::group(['prefix' => 'invoices', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:invoices-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Workflow\InvoicesController@index')->name('invoices');
        Route::get('/store/delevery/{id}', 'App\Http\Controllers\Workflow\InvoicesController@storeFromDelevery')->name('invoices.store.from.delivery');
        Route::get('/request', 'App\Http\Controllers\Workflow\InvoicesController@request')->name('invoices-request');
        // JSON API for React InvoicesRequest
        Route::get('/request/lines', 'App\Http\Controllers\Workflow\InvoicesController@requestLines')->name('invoices-request.lines');
        Route::post('/request/store', 'App\Http\Controllers\Workflow\InvoicesController@storeInvoiceApi')->name('invoices-request.store');
        Route::post('/request/generate-all', 'App\Http\Controllers\Workflow\InvoicesController@generateInvoicesForCompanyApi')->name('invoices-request.generate-all');
        Route::post('/edit/{id}', 'App\Http\Controllers\Workflow\InvoicesController@update')->name('invoices.update');
        Route::post('/{id}/json/statu', 'App\Http\Controllers\Workflow\InvoicesController@changeStatusJson')->name('invoices.json.statu');
        Route::patch('/{id}/lines/{lineId}', 'App\Http\Controllers\Workflow\InvoicesController@updateLine')->name('invoices.lines.update');
        // Ligne libre sur facture en brouillon (frais de port, prestation oubliée)
        Route::post('/{id}/lines', 'App\Http\Controllers\Workflow\InvoicesController@storeLine')->name('invoices.lines.store');
        Route::delete('/{id}/lines/{lineId}', 'App\Http\Controllers\Workflow\InvoicesController@destroyLine')->name('invoices.lines.destroy');
        Route::patch('/{id}/emit', 'App\Http\Controllers\Workflow\InvoicesController@emit')->name('invoices.emit');
        Route::post('/down-payments/order/{orderId}', 'App\Http\Controllers\Workflow\DownPaymentController@store')->name('invoices.down-payments.store');
        Route::post('/{id}/down-payments/recompute', 'App\Http\Controllers\Workflow\DownPaymentController@recompute')->name('invoices.down-payments.recompute');

        // Facturation électronique. Routes web et non API : la carte est rendue
        // dans une page Blade authentifiée par session, sans jeton porteur.
        Route::post('/{id}/pdp/submit', 'App\Http\Controllers\Workflow\InvoicesController@pdpSubmit')->name('invoices.pdp.submit');
        Route::post('/{id}/pdp/poll', 'App\Http\Controllers\Workflow\InvoicesController@pdpPoll')->name('invoices.pdp.poll');
        // JSON endpoint for React InvoicesIndex
        Route::get('/json/list', 'App\Http\Controllers\Workflow\InvoicesController@listJson')->name('invoices.json.list');
        // Relances : liste en lecture pour tout le module, envoi et niveaux sous permission.
        Route::get('/reminders', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'index'])->name('invoices.reminders');
        Route::get('/reminders/json/list', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'listJson'])->name('invoices.reminders.json.list');
        Route::middleware('permission:invoice-reminders-send')->prefix('reminders')->name('invoices.reminders.')->group(function () {
            Route::post('/preview', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'preview'])->name('preview');
            Route::post('/send', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'send'])->name('send');
            Route::post('/log', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'logManual'])->name('log');
            Route::get('/levels', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'levels'])->name('levels');
            Route::post('/levels', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'storeLevel'])->name('levels.store');
            Route::put('/levels/{level}', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'updateLevel'])->name('levels.update');
            Route::delete('/levels/{level}', [\App\Http\Controllers\Workflow\InvoiceRemindersController::class, 'destroyLevel'])->name('levels.destroy');
        });
        // Règlements
        Route::get('/{invoice}/payments', [\App\Http\Controllers\Workflow\InvoicesController::class, 'paymentsIndex'])->name('invoices.payments.index');
        Route::post('/{invoice}/payments', [\App\Http\Controllers\Workflow\InvoicesController::class, 'paymentsStore'])->name('invoices.payments.store');
        Route::delete('/{invoice}/payments/{payment}', [\App\Http\Controllers\Workflow\InvoicesController::class, 'paymentsDestroy'])->name('invoices.payments.destroy');
        Route::get('/{id}', 'App\Http\Controllers\Workflow\InvoicesController@show')->name('invoices.show');
    });

    Route::group(['prefix' => 'proformas', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:invoices-menu']], function () {
        Route::get('/',                    'App\Http\Controllers\Workflow\ProformaController@index')->name('proformas');
        Route::get('/json/list',           'App\Http\Controllers\Workflow\ProformaController@listJson')->name('proformas.json.list');
        Route::get('/request',             'App\Http\Controllers\Workflow\ProformaController@request')->name('proformas.request');
        Route::get('/request/lines',            'App\Http\Controllers\Workflow\ProformaController@requestLines')->name('proformas.request.lines');
        Route::get('/request/quotes',           'App\Http\Controllers\Workflow\ProformaController@requestQuotes')->name('proformas.request.quotes');
        Route::post('/request/store',           'App\Http\Controllers\Workflow\ProformaController@storeFromOrder')->name('proformas.request.store');
        Route::post('/request/store-from-quote','App\Http\Controllers\Workflow\ProformaController@storeFromQuote')->name('proformas.request.store.quote');
        Route::post('/edit/{id}',               'App\Http\Controllers\Workflow\ProformaController@update')->name('proformas.update');
        Route::post('/{id}/json/statu',         'App\Http\Controllers\Workflow\ProformaController@changeStatusJson')->name('proformas.json.statu');
        Route::post('/{id}/convert',            'App\Http\Controllers\Workflow\ProformaController@convertToInvoice')->name('proformas.convert');
        Route::post('/{id}/activate-order',     'App\Http\Controllers\Workflow\ProformaController@activateOrder')->name('proformas.activate.order');
        Route::get('/{id}',                     'App\Http\Controllers\Workflow\ProformaController@show')->name('proformas.show');
    });

    Route::group(['prefix' => 'credit-notes', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:invoices-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Workflow\CreditNoteController@index')->name('credit-notes');
        Route::post('/store/credit-notes', 'App\Http\Controllers\Workflow\CreditNoteController@CreateCreditNotes')->name('credit-notes.store.from.invoice');
        // JSON API for React CreditNotesIndex
        Route::get('/json/list', 'App\Http\Controllers\Workflow\CreditNoteController@listJson')->name('credit-notes.json.list');
        Route::get('/{id}', 'App\Http\Controllers\Workflow\CreditNoteController@show')->name('credit.notes.show');
        Route::post('/edit/{id}', 'App\Http\Controllers\Workflow\CreditNoteController@update')->name('credit.notes.update');
    });

    // Visa documentaire des réceptions : écran du menu Qualité, ouvert aux porteurs de
    // reception-document-check même sans le module Achats (avant le groupe ci-dessous,
    // dont /receipt/{id} capterait « document-check »).
    Route::group(['prefix' => 'purchases', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'check.task.status', 'permission:reception-document-check']], function () {
        Route::get('/receipt/document-check', 'App\Http\Controllers\Purchases\ReceiptDocumentCheckController@index')->name('purchases.receipt.document-check');
        Route::get('/receipt/document-check/json', 'App\Http\Controllers\Purchases\ReceiptDocumentCheckController@listJson')->name('purchases.receipt.document-check.json');
        Route::post('/receipt/line/{purchaseReceiptLine}/document-check', 'App\Http\Controllers\Purchases\PurchasesReceiptController@updateLineDocumentCheck')->name('purchase.receipts.lines.document-check');
    });

    Route::group(['prefix' => 'purchases', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'check.task.status', 'permission:purchases-menu']], function () {
        
        Route::get('/request', 'App\Http\Controllers\Purchases\PurchasesRFQController@request')->name('purchases.request');
        // Réapprovisionnement (avant /{id}, qui capterait « reorder »)
        Route::get('/reorder', 'App\Http\Controllers\Purchases\ReorderController@index')->name('purchases.reorder');
        Route::get('/reorder/json', 'App\Http\Controllers\Purchases\ReorderController@json')->name('purchases.reorder.json');
        Route::post('/reorder', 'App\Http\Controllers\Purchases\ReorderController@store')->name('purchases.reorder.store');
        // Liste des fournisseurs qualifiés (CSV, ?scope=all pour tous avec leur état)
        Route::get('/suppliers/qualified/export', 'App\Http\Controllers\Purchases\SupplierQualificationController@export')->name('purchases.suppliers.qualified.export');
        // Clauses qualité d'achat (avant /{id})
        Route::group(['prefix' => 'quality-clauses', 'middleware' => ['permission:purchase-quality-clauses-manage']], function () {
            Route::get('/', 'App\Http\Controllers\Purchases\PurchaseQualityClausesController@index')->name('purchases.quality-clauses');
            Route::post('/create', 'App\Http\Controllers\Purchases\PurchaseQualityClausesController@store')->name('purchases.quality-clauses.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Purchases\PurchaseQualityClausesController@update')->name('purchases.quality-clauses.update');
            Route::post('/{id}/rules', 'App\Http\Controllers\Purchases\PurchaseQualityClausesController@storeRule')->name('purchases.quality-clauses.rules.store');
            Route::delete('/{id}/rules/{ruleId}', 'App\Http\Controllers\Purchases\PurchaseQualityClausesController@destroyRule')->name('purchases.quality-clauses.rules.destroy');
        });
        // Sous-traitance : bons d'envoi et pièces chez les sous-traitants (avant /{id})
        Route::group(['prefix' => 'subcontracting'], function () {
            Route::get('/', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@index')->name('purchases.subcontracting');
            Route::post('/', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@store')->name('purchases.subcontracting.store');
            Route::get('/{shipment}', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@show')->whereNumber('shipment')->name('purchases.subcontracting.show');
            Route::post('/{shipment}', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@update')->whereNumber('shipment')->name('purchases.subcontracting.update');
            Route::delete('/{shipment}', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@destroy')->whereNumber('shipment')->name('purchases.subcontracting.destroy');
            Route::get('/{shipment}/pdf', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@pdf')->whereNumber('shipment')->name('purchases.subcontracting.pdf');
            Route::post('/{shipment}/ship', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@ship')->whereNumber('shipment')->name('purchases.subcontracting.ship');
            Route::post('/{shipment}/cancel', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@cancel')->whereNumber('shipment')->name('purchases.subcontracting.cancel');
            Route::post('/{shipment}/lines', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@storeLine')->whereNumber('shipment')->name('purchases.subcontracting.lines.store');
            Route::post('/{shipment}/lines/{line}', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@updateLine')->whereNumber(['shipment', 'line'])->name('purchases.subcontracting.lines.update');
            Route::delete('/{shipment}/lines/{line}', 'App\Http\Controllers\Purchases\SubcontractShipmentsController@destroyLine')->whereNumber(['shipment', 'line'])->name('purchases.subcontracting.lines.destroy');
        });
        Route::get('/request/tasks', 'App\Http\Controllers\Purchases\PurchasesRFQController@requestTasks')->name('purchases.request.tasks');
        Route::post('/request/store', 'App\Http\Controllers\Purchases\PurchasesRFQController@storePurchaseApi')->name('purchases.request.store');
        Route::get('/request/export-csv', 'App\Http\Controllers\Purchases\PurchasesRFQController@exportCsvApi')->name('purchases.request.export-csv');
        Route::get('/quotation', 'App\Http\Controllers\Purchases\PurchasesRFQController@quotation')->name('purchases.quotation'); 
        Route::get('/', 'App\Http\Controllers\Purchases\PurchasesController@purchase')->name('purchases'); 
        
        Route::post('/', 'App\Http\Controllers\Purchases\PurchasesController@storeBankPurchase')->name('purchases.store');

        // JSON endpoints for React PurchasesQuotationIndex / PurchasesQuotationShow
        Route::get('/quotation/api/list',           'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationList')->name('purchases.quotation.api.list');
        Route::get('/quotation/api/kpi',            'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationKpi')->name('purchases.quotation.api.kpi');
        Route::get('/quotation/api/products',       'App\Http\Controllers\Purchases\PurchasesRFQController@apiProducts')->name('purchases.quotation.api.products');
        Route::get('/quotation/api/company-data',   'App\Http\Controllers\Purchases\PurchasesRFQController@apiCompanyAddresses')->name('purchases.quotation.api.company-data');
        Route::get('/quotation/api/{quotation}',    'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationShow')->name('purchases.quotation.api.show');
        Route::patch('/quotation/api/{quotation}',  'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationUpdate')->name('purchases.quotation.api.update');
        Route::patch('/quotation/api/{quotation}/statu', 'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationUpdateStatu')->name('purchases.quotation.api.statu');
        Route::post('/quotation/api/{quotation}/lines',  'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationStoreLine')->name('purchases.quotation.api.lines.store');
        Route::patch('/quotation/api/{quotation}/lines/{line}', 'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationUpdateLine')->name('purchases.quotation.api.lines.update');
        Route::post('/quotation/api/{quotation}/lines/{line}/retain', 'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationRetainLine')->name('purchases.quotation.api.lines.retain');
        Route::post('/quotation/api/{quotation}/revision', 'App\Http\Controllers\Purchases\PurchasesRFQController@apiQuotationNewRevision')->name('purchases.quotation.api.revision');

        // JSON endpoints for React PurchasesIndex
        Route::get('/json/list',                'App\Http\Controllers\Purchases\PurchasesController@listJson')->name('purchases.json.list');
        Route::post('/json/store',              'App\Http\Controllers\Purchases\PurchasesController@storeJson')->name('purchases.json.store');
        Route::get('/json/select-data',         'App\Http\Controllers\Purchases\PurchasesController@selectDataJson')->name('purchases.json.select-data');
        Route::get('/json/addresses/{companyId}','App\Http\Controllers\Purchases\PurchasesController@addressesJson')->name('purchases.json.addresses');
        Route::get('/json/contacts/{companyId}', 'App\Http\Controllers\Purchases\PurchasesController@contactsJson')->name('purchases.json.contacts');
        Route::post('/json/address',            'App\Http\Controllers\Purchases\PurchasesController@storeAddressJson')->name('purchases.json.address.store');
        Route::post('/json/contact',            'App\Http\Controllers\Purchases\PurchasesController@storeContactJson')->name('purchases.json.contact.store');

        Route::get('/waiting/receipt', 'App\Http\Controllers\Purchases\PurchasesReceiptController@waintingReceipt')->name('purchases.wainting.receipt');
        Route::get('/waiting/receipt/json/init',         'App\Http\Controllers\Purchases\PurchasesReceiptController@waitingReceiptInit')->name('purchases.waiting.receipt.json.init');
        Route::post('/waiting/receipt/json/store',       'App\Http\Controllers\Purchases\PurchasesReceiptController@storeReceiptJson')->name('purchases.waiting.receipt.json.store');
        Route::post('/waiting/receipt/json/store-empty', 'App\Http\Controllers\Purchases\PurchasesReceiptController@storeEmptyReceiptJson')->name('purchases.waiting.receipt.json.store.empty');
        Route::get('/receipt', 'App\Http\Controllers\Purchases\PurchasesReceiptController@receipt')->name('purchases.receipt');
        Route::get('/receipt/json/list', 'App\Http\Controllers\Purchases\PurchasesReceiptController@listJson')->name('purchases.receipt.json.list');
        Route::get('/waiting/invoice', 'App\Http\Controllers\Purchases\PurchasesInvoiceController@waintingInvoice')->name('purchases.wainting.invoice');
        Route::get('/waiting/invoice/json/init',   'App\Http\Controllers\Purchases\PurchasesInvoiceController@waitingInvoiceInit')->name('purchases.waiting.invoice.json.init');
        Route::post('/waiting/invoice/json/store', 'App\Http\Controllers\Purchases\PurchasesInvoiceController@storeInvoiceJson')->name('purchases.waiting.invoice.json.store');
        Route::get('/invoice', 'App\Http\Controllers\Purchases\PurchasesInvoiceController@invoice')->name('purchases.invoice');
        Route::get('/invoice/json/list', 'App\Http\Controllers\Purchases\PurchasesInvoiceController@listJson')->name('purchases.invoice.json.list');

        // Réception des factures fournisseurs électroniques (Factur-X)
        Route::get('/incoming-invoices', 'App\Http\Controllers\Purchases\IncomingInvoiceController@index')->name('purchases.incoming.index');
        Route::get('/incoming-invoices/json/list', 'App\Http\Controllers\Purchases\IncomingInvoiceController@listJson')->name('purchases.incoming.json.list');
        Route::post('/incoming-invoices/upload', 'App\Http\Controllers\Purchases\IncomingInvoiceController@upload')->name('purchases.incoming.upload');
        Route::post('/incoming-invoices/{incoming}/convert', 'App\Http\Controllers\Purchases\IncomingInvoiceController@convert')->name('purchases.incoming.convert');
        Route::post('/incoming-invoices/{incoming}/reject', 'App\Http\Controllers\Purchases\IncomingInvoiceController@reject')->name('purchases.incoming.reject');
        // Statuts déclarés au fournisseur (obligation de l'acheteur : fr:204 à fr:211)
        Route::post('/incoming-invoices/{incoming}/status', 'App\Http\Controllers\Purchases\IncomingInvoiceController@reportStatus')->name('purchases.incoming.status');

        //only for quote request to purchase order
        Route::post('/Purchase/Order/Create/{id}', 'App\Http\Controllers\Purchases\PurchasesController@storePurchaseOrderFromRFQ')->middleware(['auth'])->name('purchases.orders.store');
        
        Route::post('/edit/{id}', 'App\Http\Controllers\Purchases\PurchasesController@updatePurchase')->middleware(['auth'])->name('purchase.update');
        Route::post('/quotation/edit/{id}', 'App\Http\Controllers\Purchases\PurchasesRFQController@updatePurchaseQuotation')->middleware(['auth'])->name('quotation.update');
        Route::get('/quotation/{id}/duplicate', 'App\Http\Controllers\Purchases\PurchasesRFQController@duplicateQuotation')->middleware(['auth'])->name('purchases.quotations.duplicate');
        Route::post('/receipt/edit/{id}', 'App\Http\Controllers\Purchases\PurchasesReceiptController@updatePurchaseReceipt')->middleware(['auth'])->name('receipt.update');
        Route::post('/receipt/control/{id}', 'App\Http\Controllers\Purchases\PurchasesReceiptController@updateReceiptControl')->middleware(['auth'])->name('purchase.receipts.reception_control');
        Route::post('/receipt/line/{purchaseReceiptLine}/inspection', 'App\Http\Controllers\Purchases\PurchasesReceiptController@updateLineInspection')->middleware(['auth'])->name('purchase.receipts.lines.update');
        Route::post('/receipt/{id}/manual-line', 'App\Http\Controllers\Purchases\PurchasesReceiptController@storeManualReceiptLine')->middleware(['auth'])->name('purchase.receipts.lines.manual');
        Route::get('/receipt/{id}/lines/json', 'App\Http\Controllers\Purchases\PurchasesReceiptController@receiptLinesJson')->middleware(['auth'])->name('purchases.receipt.lines.json');
        // Accusés de réception fournisseur manquants (visa documentaire : groupe au-dessus)
        Route::get('/acknowledgements/missing', 'App\Http\Controllers\Purchases\SupplierAcknowledgementController@index')->name('purchases.acknowledgements.missing');

        // Notation rapide du fournisseur à la réception (facultative)
        Route::post('/receipt/{receipt}/rating', 'App\Http\Controllers\Purchases\PurchaseReceiptRatingController@store')->whereNumber('receipt')->name('purchase.receipts.rating.store');
        Route::post('/invoice/edit/{id}', 'App\Http\Controllers\Purchases\PurchasesInvoiceController@updatePurchaseInvoice')->middleware(['auth'])->name('invoice.update');

        // JSON API — React PurchaseLinesPage
        Route::get('/{purchaseId}/lines/json',                    'App\Http\Controllers\Purchases\PurchaseLinesController@linesForPurchaseJson')->name('purchases.lines.json.for-purchase');
        Route::get('/{purchaseId}/lines/json/select-data',        'App\Http\Controllers\Purchases\PurchaseLinesController@selectDataForPurchaseJson')->name('purchases.lines.json.select-data');
        Route::post('/{purchaseId}/lines/json/store',             'App\Http\Controllers\Purchases\PurchaseLinesController@storeLineJson')->name('purchases.lines.json.store');
        Route::put('/{purchaseId}/lines/json/{id}',               'App\Http\Controllers\Purchases\PurchaseLinesController@updateLineJson')->name('purchases.lines.json.update');
        Route::delete('/{purchaseId}/lines/json/{id}',            'App\Http\Controllers\Purchases\PurchaseLinesController@destroyLineJson')->name('purchases.lines.json.destroy');
        Route::post('/{purchaseId}/lines/json/{id}/duplicate',    'App\Http\Controllers\Purchases\PurchaseLinesController@duplicateLineJson')->name('purchases.lines.json.duplicate');
        Route::post('/{purchaseId}/lines/json/reorder',           'App\Http\Controllers\Purchases\PurchaseLinesController@reorderJson')->name('purchases.lines.json.reorder');
        Route::post('/{purchaseId}/lines/json/acknowledge',       'App\Http\Controllers\Purchases\PurchaseLinesController@acknowledgeJson')->name('purchases.lines.json.acknowledge');
        Route::post('/{purchaseId}/lines/json/store-receipt',     'App\Http\Controllers\Purchases\PurchaseLinesController@storeReceiptJson')->name('purchases.lines.json.store-receipt');

        Route::get('/{id}', 'App\Http\Controllers\Purchases\PurchasesController@showPurchase')->middleware(['auth'])->name('purchases.show');
        Route::post('/{id}/json/statu', 'App\Http\Controllers\Purchases\PurchasesController@changeStatusJson')->middleware(['auth'])->name('purchases.json.statu');
        Route::get('/quotation/{id}', 'App\Http\Controllers\Purchases\PurchasesRFQController@showQuotation')->middleware(['auth'])->name('purchases.quotations.show');
        Route::get('/quotation/group/{group}/compare', 'App\Http\Controllers\Purchases\PurchasesRFQController@compareQuotationGroup')->middleware(['auth'])->name('purchases.quotations.compare');
        Route::get('/receipt/{id}', 'App\Http\Controllers\Purchases\PurchasesReceiptController@showReceipt')->middleware(['auth'])->name('purchase.receipts.show');
        Route::get('/invoice/{id}', 'App\Http\Controllers\Purchases\PurchasesInvoiceController@showInvoice')->middleware(['auth'])->name('purchase.invoices.show');
    });

    Route::group(['prefix' => 'print', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        // Volontairement ouverte à tout rôle : document d'atelier sans prix, imprimé
        // depuis l'écran tâche du bureau, et servi à tous par /workshop/Documents.
        Route::get('/order/manufacturing/{Document}', 'App\Http\Controllers\PrintController@printOrderManufacturingInstruction')->name('print.manufacturing.instruction');
    });

    Route::group(['prefix' => 'pdf', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        Route::get('/quote/{Document}', 'App\Http\Controllers\PrintController@getQuotePdf')->middleware('permission:quotes-menu')->name('pdf.quote');
        Route::get('/order/{Document}', 'App\Http\Controllers\PrintController@getOrderPdf')->middleware('permission:orders-menu')->name('pdf.order');
        // {Document} est désormais un ARC et non une commande : le PDF doit rendre les
        // lignes gelées du document, pas l'état courant de la commande.
        Route::get('/order/Confirm/{Document}', 'App\Http\Controllers\PrintController@getOrderConfirmPdf')->middleware('permission:order-confirmations-menu')->name('pdf.orders.confirm');
        Route::get('/delivery/{Document}', 'App\Http\Controllers\PrintController@getDeliveryPdf')->middleware('permission:deliverys-menu')->name('pdf.delivery');
        Route::get('/invoice/{Document}',  'App\Http\Controllers\PrintController@getInvoicePdf')->middleware('permission:invoices-menu')->name('pdf.invoice');
        Route::get('/proforma/{Document}', 'App\Http\Controllers\PrintController@getProformaPdf')->middleware('permission:invoices-menu')->name('pdf.proforma');
        Route::get('/credit-note/{Document}', 'App\Http\Controllers\PrintController@getCreditNotePdf')->middleware('permission:invoices-menu')->name('pdf.credit.note');
        Route::get('/facture-x/{Document}', 'App\Http\Controllers\PrintController@getInvoiceFactureX')->middleware('permission:invoices-menu')->name('pdf.facturex');
        Route::get('/purchase/quotation/{Document}', 'App\Http\Controllers\PrintController@getPurchaseQuotationPdf')->middleware('permission:purchases-menu')->name('pdf.purchase.quotation');
        Route::get('/purchase/{Document}', 'App\Http\Controllers\PrintController@getPurchasePdf')->middleware('permission:purchases-menu')->name('pdf.purchase');
        Route::get('/receipt/{Document}', 'App\Http\Controllers\PrintController@getReceiptPdf')->middleware('permission:purchases-menu')->name('pdf.receipt');
        Route::get('/nc/{Document}', 'App\Http\Controllers\PrintController@getNCPdf')->middleware('permission:quality-menu')->name('pdf.nc');
    });

    // accounting-menu ne masquait que l'entrée de menu (GHSA-2cj6-8m44-xw88) ;
    // accounting-manage garde l'accès aux écrans qu'il protège déjà.
    Route::group(['prefix' => 'accounting', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:accounting-menu|accounting-manage']], function () {
        // Index route
        Route::get('/', 'App\Http\Controllers\Accounting\AccountingController@index')->name('accounting');
        Route::get('/payment-conditions', 'App\Http\Controllers\Accounting\AccountingController@paymentConditions')->name('accounting.paymentConditions');
        Route::get('/payment-methods', 'App\Http\Controllers\Accounting\AccountingController@paymentMethods')->name('accounting.paymentMethods');
        Route::get('/vats', 'App\Http\Controllers\Accounting\AccountingController@vats')->name('accounting.vats');
        Route::get('/allocations', 'App\Http\Controllers\Accounting\AccountingController@allocations')->name('accounting.allocations');
        Route::get('/deliveries', 'App\Http\Controllers\Accounting\AccountingController@deliveries')->name('accounting.deliveries');
        Route::get('/assets', 'App\Http\Controllers\Accounting\AccountingController@assets')->name('accounting.assets');
        Route::get('/periods-ui', 'App\Http\Controllers\Accounting\AccountingController@periods')->middleware(['permission:accounting-manage'])->name('accounting.periods.ui');
        
        // Routes for Allocation
        Route::prefix('allocation')->group(function () {
            Route::post('/create', 'App\Http\Controllers\Accounting\AllocationController@store')->name('accounting.allocation.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\AllocationController@update')->name('accounting.allocation.update');
        });
    
        // Routes for Delivery
        Route::prefix('delivery')->group(function () {
            Route::post('/create', 'App\Http\Controllers\Accounting\DeliveryController@store')->name('accounting.delivery.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\DeliveryController@update')->name('accounting.delivery.update');
        });
    
        // Routes for Payment Conditions
        Route::prefix('paymentCondition')->group(function () {
            Route::post('/create', 'App\Http\Controllers\Accounting\PaymentConditionsController@store')->name('accounting.paymentCondition.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\PaymentConditionsController@update')->name('accounting.paymentCondition.update');
        });
    
        // Routes for Payment Methods
        Route::prefix('paymentMethod')->group(function () {
            Route::post('/create', 'App\Http\Controllers\Accounting\PaymentMethodController@store')->name('accounting.paymentMethod.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\PaymentMethodController@update')->name('accounting.paymentMethod.update');
        });
    
        // Routes for VAT
        Route::prefix('vat')->group(function () {
            Route::post('/create', 'App\Http\Controllers\Accounting\VatController@store')->name('accounting.vat.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\VatController@update')->name('accounting.vat.update');
        });

        // Verrouillage de périodes comptables
        Route::prefix('periods')->middleware(['permission:accounting-manage'])->group(function () {
            Route::get('/json', [\App\Http\Controllers\Accounting\AccountingPeriodController::class, 'listJson'])->name('accounting.periods.json');
            Route::post('/lock', [\App\Http\Controllers\Accounting\AccountingPeriodController::class, 'lock'])->name('accounting.periods.lock');
            Route::delete('/{year}/{month}', [\App\Http\Controllers\Accounting\AccountingPeriodController::class, 'unlock'])->name('accounting.periods.unlock');
        });

        // Matrice de TVA (régime × nature) — paramétrage réservé à l'administration comptable
        Route::middleware(['permission:accounting-manage'])->group(function () {
            Route::get('/vat-references', 'App\Http\Controllers\Accounting\AccountingController@vatReferences')->name('accounting.vatReferences');
            Route::get('/vat-matrix-sales', 'App\Http\Controllers\Accounting\AccountingController@vatMatrixSales')->name('accounting.vatMatrixSales');
            Route::get('/vat-matrix-purchase', 'App\Http\Controllers\Accounting\AccountingController@vatMatrixPurchase')->name('accounting.vatMatrixPurchase');

            Route::prefix('vat-regime')->group(function () {
                Route::post('/create', 'App\Http\Controllers\Accounting\VatReferenceController@regimeStore')->name('accounting.vatRegime.create');
                Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\VatReferenceController@regimeUpdate')->name('accounting.vatRegime.update');
                Route::delete('/{id}', 'App\Http\Controllers\Accounting\VatReferenceController@regimeDestroy')->name('accounting.vatRegime.destroy');
            });
            Route::prefix('vat-nature')->group(function () {
                Route::post('/create', 'App\Http\Controllers\Accounting\VatReferenceController@natureStore')->name('accounting.vatNature.create');
                Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\VatReferenceController@natureUpdate')->name('accounting.vatNature.update');
                Route::delete('/{id}', 'App\Http\Controllers\Accounting\VatReferenceController@natureDestroy')->name('accounting.vatNature.destroy');
            });
            Route::prefix('vat-matrix/sales')->group(function () {
                Route::post('/create', 'App\Http\Controllers\Accounting\VatMatrixController@salesStore')->name('accounting.vatMatrixSales.create');
                Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\VatMatrixController@salesUpdate')->name('accounting.vatMatrixSales.update');
                Route::delete('/{id}', 'App\Http\Controllers\Accounting\VatMatrixController@salesDestroy')->name('accounting.vatMatrixSales.destroy');
            });
            Route::prefix('vat-matrix/purchase')->group(function () {
                Route::post('/create', 'App\Http\Controllers\Accounting\VatMatrixController@purchaseStore')->name('accounting.vatMatrixPurchase.create');
                Route::post('/edit/{id}', 'App\Http\Controllers\Accounting\VatMatrixController@purchaseUpdate')->name('accounting.vatMatrixPurchase.update');
                Route::delete('/{id}', 'App\Http\Controllers\Accounting\VatMatrixController@purchaseDestroy')->name('accounting.vatMatrixPurchase.destroy');
            });
        });
    });

    Route::group(['prefix' => 'assets', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        Route::get('/', 'App\\Http\\Controllers\\AssetController@index')->name('assets');
        Route::get('/create', 'App\\Http\\Controllers\\AssetController@create')->name('assets.create');
        Route::post('/create', 'App\\Http\\Controllers\\AssetController@store')->name('assets.store');
        Route::get('/{id}', 'App\\Http\\Controllers\\AssetController@show')->name('assets.show');
        Route::get('/edit/{id}', 'App\\Http\\Controllers\\AssetController@edit')->name('assets.edit');
        Route::post('/edit/{id}', 'App\\Http\\Controllers\\AssetController@update')->name('assets.update');
        Route::delete('/{id}', 'App\\Http\\Controllers\\AssetController@destroy')->name('assets.destroy');
    });

    Route::group(['prefix' => 'gmao', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        Route::get('/dashboard', 'App\\Http\\Controllers\\Maintenance\\DashboardController')->name('gmao.dashboard');
        Route::get('/work-orders', 'App\\Http\\Controllers\\Maintenance\\WorkOrderController@index')->name('gmao.work-orders.index');
        Route::get('/work-orders/create', 'App\\Http\\Controllers\\Maintenance\\WorkOrderController@create')->name('gmao.work-orders.create');
        Route::post('/work-orders', 'App\\Http\\Controllers\\Maintenance\\WorkOrderController@store')->name('gmao.work-orders.store');
        Route::get('/work-orders/{id}', 'App\\Http\\Controllers\\Maintenance\\WorkOrderController@show')->name('gmao.work-orders.show');
        Route::get('/work-orders/{id}/edit', 'App\\Http\\Controllers\\Maintenance\\WorkOrderController@edit')->name('gmao.work-orders.edit');
        Route::put('/work-orders/{id}', 'App\\Http\\Controllers\\Maintenance\\WorkOrderController@update')->name('gmao.work-orders.update');
        Route::delete('/work-orders/{id}', 'App\\Http\\Controllers\\Maintenance\\WorkOrderController@destroy')->name('gmao.work-orders.destroy');
        Route::get('/maintenance-plans', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@index')->name('gmao.maintenance-plans.index');
        Route::get('/maintenance-plans/create', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@create')->name('gmao.maintenance-plans.create');
        Route::post('/maintenance-plans', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@store')->name('gmao.maintenance-plans.store');
        Route::get('/maintenance-plans/{id}', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@show')->name('gmao.maintenance-plans.show');
        Route::get('/maintenance-plans/{id}/edit', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@edit')->name('gmao.maintenance-plans.edit');
        Route::put('/maintenance-plans/{id}', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@update')->name('gmao.maintenance-plans.update');
        Route::delete('/maintenance-plans/{id}', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@destroy')->name('gmao.maintenance-plans.destroy');
        Route::post('/maintenance-plans/{id}/generate-work-order', 'App\\Http\\Controllers\\Maintenance\\MaintenancePlanController@generateWorkOrder')->name('gmao.maintenance-plans.generate-work-order');
    });

    Route::group(['prefix' => 'times', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        // settings-time-menu ne masquait que le menu : tout rôle modifiait jours fériés,
        // horaires, arrêts machine (capacité du planning) par l'URL.
        Route::get('/', 'App\Http\Controllers\Times\TimesController@index')->middleware('permission:settings-time-menu')->name('times');
    
        // Demandes d'absence : ouvertes à tous depuis le profil ; AbsenceController
        // réserve la saisie pour autrui et la décision aux RH / au responsable.
        Route::group(['prefix' => 'absence'], function () {
            Route::post('/create', 'App\Http\Controllers\Times\AbsenceController@store')->name('times.absence.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Times\AbsenceController@update')->name('times.absence.update');
            Route::post('/decide/{id}', 'App\Http\Controllers\Times\AbsenceController@decide')->name('times.absence.decide');
        });
    
        // Bank Holiday routes
        Route::group(['prefix' => 'banckholiday', 'middleware' => ['permission:settings-time-menu']], function () {
            Route::post('/create', 'App\Http\Controllers\Times\BanckHolidayController@store')->name('times.banckholiday.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Times\BanckHolidayController@update')->name('times.banckholiday.update');
        });
    
        // ImproductTime routes
        Route::group(['prefix' => 'improducttime', 'middleware' => ['permission:settings-time-menu']], function () {
            Route::post('/create', 'App\Http\Controllers\Times\ImproductTimeController@store')->name('times.improducttime.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Times\ImproductTimeController@update')->name('times.improducttime.update');
        });
    
        // MachineEvent routes
        Route::group(['prefix' => 'machineevent', 'middleware' => ['permission:settings-time-menu']], function () {
            Route::post('/create', 'App\Http\Controllers\Times\MachineEventController@store')->name('times.machineevent.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Times\MachineEventController@update')->name('times.machineevent.update');
        });
    
        // Work shift patterns routes (1x8, 2x8, 3x8...)
        Route::group(['prefix' => 'shift', 'middleware' => ['permission:settings-time-menu']], function () {
            Route::get('/', 'App\Http\Controllers\Times\ShiftPatternsController@index')->name('times.shift');
            Route::post('/create', 'App\Http\Controllers\Times\ShiftPatternsController@store')->name('times.shift.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Times\ShiftPatternsController@update')->name('times.shift.update');
            Route::post('/{id}/slot', 'App\Http\Controllers\Times\ShiftPatternsController@storeSlot')->name('times.shift.slot.create');
            Route::delete('/{id}/slot/{slotId}', 'App\Http\Controllers\Times\ShiftPatternsController@destroySlot')->name('times.shift.slot.delete');
        });
    });

    Route::group(['prefix' => 'products', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        // Lookups shared with quotes, orders, purchases, stock and quality: open to
        // the modules whose screens pick a product, not to any role (they return
        // code, label and selling price of every product).
        Route::middleware('permission:products-menu|quotes-menu|orders-menu|purchases-menu|quality-menu|stock-lot-serial-management')->group(function () {
            Route::get('/json/select-data', 'App\Http\Controllers\Products\ProductsController@selectDataJson')->name('products.json.select-data');
            Route::get('/json/search', 'App\Http\Controllers\Products\ProductsController@searchJson')->name('products.json.search');
        });

        // Catalogue screens. products-menu used to only hide the menu entry, so
        // any role (asset_manager included) could read and edit products by URL
        // — GHSA-rqxq-q992-xj2h. products-menu now reads the catalogue,
        // products-edit (below) writes it.
        Route::middleware('permission:products-menu')->group(function () {
            //index product route
            Route::get('/', 'App\Http\Controllers\Products\ProductsController@index')->name('products');

            // JSON API endpoints for React ProductsIndex
            Route::get('/json/list', 'App\Http\Controllers\Products\ProductsController@listJson')->name('products.json.list');
            Route::get('/{id}/json/history', 'App\Http\Controllers\Products\ProductsController@historyJson')->name('products.json.history');
            Route::get('/{id}/json/price-history', 'App\Http\Controllers\Products\ProductsController@priceHistoryJson')->name('products.json.price-history');
        });

        // Catalogue writes: reserved to the technical department (products-edit).
        Route::middleware(['permission:products-menu', 'permission:products-edit'])->group(function () {
            //product route
            Route::post('/create', 'App\Http\Controllers\Products\ProductsController@store')->name('products.store');
            Route::post('/supplier', 'App\Http\Controllers\Products\ProductsController@StoreSupplier')->name('products.supplier.create');
            Route::post('/supplier/price/qty/{id}', 'App\Http\Controllers\Products\ProductsController@StoreSupplierPriceQty')->name('products.supplier.qty.price.create');

            Route::post('/edit/{id}', 'App\Http\Controllers\Products\ProductsController@update')->name('products.update');
            Route::post('/{id}/selling-price/from-last-sale', 'App\Http\Controllers\Products\ProductsController@updateSellingPriceFromLastSale')->name('products.selling-price.from-last-sale');
            Route::get('/duplicate/{id}', 'App\Http\Controllers\Products\ProductsController@duplicate')->name('products.duplicate');

            Route::post('/json/store', 'App\Http\Controllers\Products\ProductsController@storeJson')->name('products.json.store');

            Route::group(['prefix' => '{product}/customer-price-list'], function () {
                Route::post('/', 'App\Http\Controllers\Products\CustomerPriceListController@store')->name('products.customer-price-list.store');
                Route::put('/{priceList}', 'App\Http\Controllers\Products\CustomerPriceListController@update')->name('products.customer-price-list.update');
                Route::delete('/{priceList}', 'App\Http\Controllers\Products\CustomerPriceListController@destroy')->name('products.customer-price-list.destroy');
            });

            //import
            Route::post('/import', 'App\Http\Controllers\Admin\ImportsExportsController@importProducts')->name('products.import');
        });

        // Merge duplicates (permission réservée, et écriture dans la base article)
        Route::group(['middleware' => ['permission:products-merge', 'permission:products-edit']], function () {
            Route::get('/json/duplicates', 'App\Http\Controllers\Products\ProductsController@duplicatesJson')->name('products.json.duplicates');
            Route::get('/json/merge/{master}/{duplicate}/preview', 'App\Http\Controllers\Products\ProductsController@mergePreviewJson')->name('products.json.merge.preview');
            Route::post('/json/merge/{master}/{duplicate}', 'App\Http\Controllers\Products\ProductsController@mergeJson')->name('products.json.merge');
        });

        // Serial numbers routes
        Route::group(['prefix' => 'serial-numbers', 'middleware' => ['permission:stock-lot-serial-management']], function () {
            Route::get('/', 'App\Http\Controllers\Products\SerialNumbersController@index')->name('products.serialNumbers');
            Route::get('/json/list', 'App\Http\Controllers\Products\SerialNumbersController@listJson')->name('products.serialNumbers.json.list');
        });

        Route::group(['prefix' => 'batches', 'middleware' => ['permission:stock-lot-serial-management']], function () {
            Route::get('/', 'App\Http\Controllers\Products\BatchesController@index')->name('products.batches');
            Route::get('/{batch}', 'App\Http\Controllers\Products\BatchesController@show')->whereNumber('batch')->middleware('audit.access:batch,batch')->name('products.batches.show');
        });

        // Catalogues standard (tôles, tubes, visserie) : propose des articles aux
        // codes de Nest4Quote, création par l'utilisateur.
        Route::group(['prefix' => 'catalog', 'middleware' => ['permission:products-edit']], function () {
            Route::get('/', 'App\Http\Controllers\Products\ProductCatalogController@index')->name('products.catalog');
            Route::get('/json/reference', 'App\Http\Controllers\Products\ProductCatalogController@reference')->name('products.catalog.json.reference');
            Route::post('/json/preview', 'App\Http\Controllers\Products\ProductCatalogController@preview')->name('products.catalog.json.preview');
            Route::post('/json/store', 'App\Http\Controllers\Products\ProductCatalogController@store')->name('products.catalog.json.store');
        });

        // Déclarer une découpe (bureau ; l'atelier a sa page, mêmes appels JSON)
        Route::group(['prefix' => 'cuts', 'middleware' => ['permission:stock-cut-declare']], function () {
            Route::get('/', 'App\Http\Controllers\Products\CutDeclarationController@index')->name('products.cuts');
            Route::get('/json/programs', 'App\Http\Controllers\Products\CutDeclarationController@programs')->name('products.cuts.json.programs');
            Route::get('/json/products', 'App\Http\Controllers\Products\CutDeclarationController@products')->name('products.cuts.json.products');
            Route::post('/json/read', 'App\Http\Controllers\Products\CutDeclarationController@read')->name('products.cuts.json.read');
            Route::post('/json/read-report', 'App\Http\Controllers\Products\CutDeclarationController@readReport')->middleware('throttle:20,1')->name('products.cuts.json.read-report');
            Route::post('/json/prepare', 'App\Http\Controllers\Products\CutDeclarationController@prepare')->name('products.cuts.json.prepare');
            Route::post('/json/store', 'App\Http\Controllers\Products\CutDeclarationController@store')->name('products.cuts.json.store');
        });

        // Imbrications réalisées (découpe réelle : FAO, Nest2Prod MES, saisie)
        Route::group(['prefix' => 'nests', 'middleware' => ['permission:stock-lot-serial-management']], function () {
            Route::get('/', 'App\Http\Controllers\Products\NestsController@index')->name('products.nests');
            Route::get('/create', 'App\Http\Controllers\Products\NestsController@create')->name('products.nests.create');
            Route::post('/', 'App\Http\Controllers\Products\NestsController@store')->name('products.nests.store');
            Route::get('/{nest}', 'App\Http\Controllers\Products\NestsController@show')->whereNumber('nest')->name('products.nests.show');
        });

        // Stock routes
        Route::group(['prefix' => 'Stock', 'middleware' => ['permission:stock-lot-serial-management']], function () {
            Route::get('/', 'App\Http\Controllers\Products\StockController@index')->name('products.stock');
            Route::post('/create', 'App\Http\Controllers\Products\StockController@store')->name('products.stock.store');
            Route::post('/edit/{id}', 'App\Http\Controllers\Products\StockController@update')->name('products.stock.update');

            // Manques (composants achetés en rupture de couverture par les tâches).
            // Doit être déclaré AVANT le /{id} qui matcherait "shortages" comme un ID.
            Route::get('/shortages', 'App\Http\Controllers\Products\StockShortagesController@index')->name('products.stock.shortages');
            Route::get('/shortages/json', 'App\Http\Controllers\Products\StockShortagesController@json')->name('products.stock.shortages.json');

            // Export Excel des tôles et chutes (avant /{id} pour la même raison).
            Route::get('/sheets/export', 'App\Http\Controllers\Products\SheetStockExportController')->name('products.stock.sheets.export');

            Route::get('/{id}', 'App\Http\Controllers\Products\StockController@show')->name('products.stock.show');

            // Commande d'achat depuis l'écran Statut du stock
            Route::post('/json/store-order', 'App\Http\Controllers\Products\StockController@storeOrderJson')->name('products.stock.json.store-order');

            // Stock detail
            Route::get('/detail/{id}', 'App\Http\Controllers\Products\StockController@detail')->name('products.stock.detail.show');
            Route::post('/detail/edit/{id}', 'App\Http\Controllers\Products\StockController@detailUpdate')->name('products.stock.detail.update');
            Route::patch('/detail/update/{id}', 'App\Http\Controllers\Products\StockController@detailUpdateJson')->name('products.stock.detail.update.json');

            // Valuation (CUMP)
            Route::get('/json/valuation', 'App\Http\Controllers\Products\StockController@valuationJson')->name('products.stock.json.valuation');
        });

        // Inventories (Altior-style counting workflow: XLSX export -> paper/spreadsheet count -> import -> validate)
        Route::group(['prefix' => 'inventories', 'middleware' => ['permission:stock-lot-serial-management']], function () {
            Route::get('/', 'App\Http\Controllers\Products\InventoryController@index')->name('products.inventories.index');
            Route::get('/json', 'App\Http\Controllers\Products\InventoryController@indexJson')->name('products.inventories.index.json');
            Route::post('/', 'App\Http\Controllers\Products\InventoryController@store')->name('products.inventories.store');
            Route::get('/{id}', 'App\Http\Controllers\Products\InventoryController@show')->whereNumber('id')->name('products.inventories.show');
            Route::get('/{id}/json', 'App\Http\Controllers\Products\InventoryController@showJson')->whereNumber('id')->name('products.inventories.show.json');
            Route::get('/{id}/export/{blind?}', 'App\Http\Controllers\Products\InventoryController@exportXlsx')->whereNumber('id')->name('products.inventories.export');
            Route::post('/{id}/import/preview', 'App\Http\Controllers\Products\InventoryController@previewImport')->whereNumber('id')->name('products.inventories.import.preview');
            Route::post('/{id}/import', 'App\Http\Controllers\Products\InventoryController@import')->whereNumber('id')->name('products.inventories.import');
            Route::post('/{id}/validate', 'App\Http\Controllers\Products\InventoryController@validateInventory')->whereNumber('id')->name('products.inventories.validate');
            Route::post('/{id}/cancel', 'App\Http\Controllers\Products\InventoryController@cancel')->whereNumber('id')->name('products.inventories.cancel');
        });

        // Stock Location routes
        Route::group(['prefix' => 'stock/location', 'middleware' => ['permission:stock-lot-serial-management']], function () {
            Route::post('/create', 'App\Http\Controllers\Products\StockLocationController@store')->name('products.stocklocation.store');
            Route::post('/edit/{id}', 'App\Http\Controllers\Products\StockLocationController@update')->name('products.stocklocation.update');
            Route::get('/{id}', 'App\Http\Controllers\Products\StockLocationController@show')->name('products.stocklocation.show');
        });

        // Stock Location Products routes
        Route::group(['prefix' => 'stock/location/product', 'middleware' => ['permission:stock-lot-serial-management']], function () {
            Route::post('/create', 'App\Http\Controllers\Products\StockLocationProductsController@store')->name('products.stockline.store');
            Route::post('/create/internal-order', 'App\Http\Controllers\Products\StockLocationProductsController@storeFromInternalOrder')->name('products.stockline.store.from.internal.order');
            Route::post('/create/purchase-order', 'App\Http\Controllers\Products\StockLocationProductsController@storeFromPurchaseOrder')->name('products.stockline.store.from.purchase.order');
            Route::post('/edit/{id}', 'App\Http\Controllers\Products\StockLocationProductsController@update')->name('products.stockline.update');
            Route::get('/{id}', 'App\Http\Controllers\Products\StockLocationProductsController@show')->name('products.stockline.show');
            Route::post('/entry', 'App\Http\Controllers\Products\StockLocationProductsController@entry')->name('products.stockline.manual.entry');
            Route::post('/entry/internal-order', 'App\Http\Controllers\Products\StockLocationProductsController@entryFromInternalOrder')->name('products.stockline.entry.from.internal.order');
            Route::post('/entry/purchase-order', 'App\Http\Controllers\Products\StockLocationProductsController@entryFromPurchaseOrder')->name('products.stockline.entry.from.purchase.order');
            Route::post('/sorting', 'App\Http\Controllers\Products\StockLocationProductsController@sorting')->name('products.stockline.sorting');
            Route::post('/transfer', 'App\Http\Controllers\Products\StockLocationProductsController@transfer')->name('products.stockline.transfer');
        });
        
        // Declared last: /{id} would otherwise swallow the sub-paths above.
        Route::get('/{id}', 'App\Http\Controllers\Products\ProductsController@show')->middleware('permission:products-menu')->name('products.show');
    });

    Route::group(['prefix' => 'task', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        // Kanban (planification).
        Route::put('/sync', 'App\Http\Controllers\Planning\TaskController@sync')->middleware('permission:scheduling-menu')->name('task.sync');
    });

    // Gamme d'une ligne de devis, de commande, d'un article ou d'une trame : droit du
    // document (routing.access, App\Services\Planning\RoutingAccess). Tout rôle
    // modifiait auparavant la gamme, les quantités et les prix de n'importe quelle
    // ligne. Les anciennes routes task.delete / task.store / task.update, sans
    // méthode dans TaskController depuis la gamme React, sont retirées.
    Route::group(['prefix' => 'task', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'routing.access']], function () {
        Route::get('/{id_type}/{id_page}/show/{id_line}', 'App\Http\Controllers\Planning\TaskController@manage')->name('task.manage');

        // JSON API — React TaskManagePage
        Route::get('/{id_type}/{id_page}/json/{id_line}',                              'App\Http\Controllers\Planning\TaskManageApiController@initialDataJson')->name('task.manage.json.initial');
        Route::get('/{id_type}/{id_page}/json/{id_line}/select-data',                  'App\Http\Controllers\Planning\TaskManageApiController@selectDataJson')->name('task.manage.json.select-data');
        Route::get('/{id_type}/{id_page}/json/{id_line}/tree',                         'App\Http\Controllers\Planning\TaskManageApiController@treeJson')->name('task.manage.json.tree');
        Route::post('/{id_type}/{id_page}/json/{id_line}/task',                        'App\Http\Controllers\Planning\TaskManageApiController@storeTaskJson')->name('task.manage.json.task.store');
        Route::put('/{id_type}/{id_page}/json/task/{id}',                              'App\Http\Controllers\Planning\TaskManageApiController@updateTaskJson')->name('task.manage.json.task.update');
        Route::delete('/{id_type}/{id_page}/json/task/{id}',                           'App\Http\Controllers\Planning\TaskManageApiController@destroyTaskJson')->name('task.manage.json.task.destroy');
        Route::post('/{id_type}/{id_page}/json/task/{id}/duplicate',                   'App\Http\Controllers\Planning\TaskManageApiController@duplicateTaskJson')->name('task.manage.json.task.duplicate');
        Route::get('/{id_type}/{id_page}/json/task/{id}/dependencies',                 'App\Http\Controllers\Planning\TaskManageApiController@dependenciesJson')->name('task.manage.json.task.dependencies');
        Route::put('/{id_type}/{id_page}/json/task/{id}/dependencies',                 'App\Http\Controllers\Planning\TaskManageApiController@updateDependenciesJson')->name('task.manage.json.task.dependencies.update');
        Route::patch('/{id_type}/{id_page}/json/task/{id}/planned-qty',                'App\Http\Controllers\Planning\TaskManageApiController@updatePlannedQtyJson')->name('task.manage.json.task.planned-qty');
        Route::post('/{id_type}/{id_page}/json/{id_line}/sub-assembly',                'App\Http\Controllers\Planning\TaskManageApiController@storeSubAssemblyJson')->name('task.manage.json.subassembly.store');
        Route::put('/{id_type}/{id_page}/json/sub-assembly/{id}',                      'App\Http\Controllers\Planning\TaskManageApiController@updateSubAssemblyJson')->name('task.manage.json.subassembly.update');
        Route::delete('/{id_type}/{id_page}/json/sub-assembly/{id}',                   'App\Http\Controllers\Planning\TaskManageApiController@destroySubAssemblyJson')->name('task.manage.json.subassembly.destroy');
        Route::get('/{id_type}/{id_page}/json/sub-assembly/{id}/detail',               'App\Http\Controllers\Planning\TaskManageApiController@subAssemblyDetailJson')->name('task.manage.json.subassembly.detail');
        Route::post('/{id_type}/{id_page}/json/sub-assembly/{id}/duplicate',           'App\Http\Controllers\Planning\TaskManageApiController@duplicateSubAssemblyJson')->name('task.manage.json.subassembly.duplicate');
        Route::post('/{id_type}/{id_page}/json/{id_line}/import-csv',                  'App\Http\Controllers\Planning\TaskManageApiController@importCsvJson')->name('task.manage.json.import-csv');
        Route::post('/{id_type}/{id_page}/json/{id_line}/apply-nomenclature/{tpl_id}', 'App\Http\Controllers\Planning\TaskManageApiController@applyNomenclatureJson')->name('task.manage.json.apply-nomenclature');
    });


    Route::group(['prefix' => 'production', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'check.task.status']], function () {
        Route::get('/Task/Statu/Id/{id}', 'App\Http\Controllers\Planning\TaskController@statu')->name('production.task.statu.id');
        Route::get('/Task/Statu', 'App\Http\Controllers\Planning\TaskController@statu')->name('production.task.statu');
        Route::get('/Task/gtd',                    'App\Http\Controllers\Planning\TaskController@gtd')->name('production.task.gtd');
        Route::get('/gtd/json/board',              'App\Http\Controllers\Planning\TaskController@gtdBoard')->name('production.gtd.json.board');
        Route::patch('/gtd/json/move',             'App\Http\Controllers\Planning\TaskController@gtdMove')->name('production.gtd.json.move');
        Route::patch('/gtd/json/assign',           'App\Http\Controllers\Planning\TaskController@gtdAssign')->name('production.gtd.json.assign');
        Route::patch('/gtd/json/priority',         'App\Http\Controllers\Planning\TaskController@gtdPriority')->name('production.gtd.json.priority');
        Route::post('/gtd/json/comment',           'App\Http\Controllers\Planning\TaskController@gtdComment')->name('production.gtd.json.comment');
        // Écrans de planification : scheduling-menu ne masquait que le menu (tout rôle
        // recalculait les dates de toutes les tâches). Le pointage (Task/Statu, écran
        // tâche du bureau et de l'atelier) et le tableau GTD restent ouverts à tous.
        Route::middleware('permission:scheduling-menu')->group(function () {
            Route::get('/Task', 'App\Http\Controllers\Planning\TaskController@index')->name('production.task');
            Route::get('/kanban', 'App\Http\Controllers\Planning\TaskController@kanban')->name('production.kanban');
            Route::get('/calendar/orders', 'App\Http\Controllers\Planning\CalendarController@calendarOders')->name('production.calendar.orders');
            Route::get('/calendar/tasks', 'App\Http\Controllers\Planning\CalendarController@calendarTasks')->name('production.calendar.tasks');
            Route::get('/calendar/orders/events', 'App\Http\Controllers\Planning\CalendarController@eventsOrders')->name('production.calendar.orders.events');
            Route::get('/calendar/tasks/events', 'App\Http\Controllers\Planning\CalendarController@eventsTasks')->name('production.calendar.tasks.events');
            Route::get('/gantt', 'App\Http\Controllers\Planning\GanttController@index')->name('production.gantt');
            Route::get('/gantt/order/{order_id}', 'App\Http\Controllers\Planning\GanttController@getTasksByOrder')->name('production.gantt.order');
            // Jumeau numérique : le package commercial s'il est chargé (FACTORY_TWIN_PATH,
            // App\Providers\FactoryTwinServiceProvider), sinon la page de présentation.
            if (\App\Providers\FactoryTwinServiceProvider::available()) {
                Route::factoryTwin('digital-twin', 'production.digital-twin');
            } else {
                Route::view('/digital-twin', 'planning/digital-twin')->name('production.digital-twin');
            }

            Route::get('/load-planning', 'App\Http\Controllers\Planning\PlanningController@index')->name('production.load.planning');
            Route::get('/load-planning/data', 'App\Http\Controllers\Planning\PlanningController@dataJson')->name('production.load.planning.data');
            Route::get('/load-planning/calculation-status', 'App\Http\Controllers\Planning\PlanningController@calculationStatus')->name('production.load.planning.calculation.status');
            Route::post('/load-planning/calculate-dates', 'App\Http\Controllers\Planning\PlanningController@calculateDates')->name('production.load.planning.calculate.dates');
            Route::post('/load-planning/calculate-resources', 'App\Http\Controllers\Planning\PlanningController@calculateResources')->name('production.load.planning.calculate.resources');
        });

        // JSON API — TaskStatuApp (React)
        // Avant /{id} : « resolve » ne doit pas être pris pour un id.
        Route::get('/Task/Statu/Api/resolve',            'App\Http\Controllers\Api\TaskStatuController@resolve')->name('production.task.statu.api.resolve');
        Route::get('/Task/Statu/Api/{id}',              'App\Http\Controllers\Api\TaskStatuController@show')->name('production.task.statu.api.show');
        Route::post('/Task/Statu/Api/{id}/start',        'App\Http\Controllers\Api\TaskStatuController@start')->name('production.task.statu.api.start');
        Route::post('/Task/Statu/Api/{id}/pause',        'App\Http\Controllers\Api\TaskStatuController@pause')->name('production.task.statu.api.pause');
        Route::post('/Task/Statu/Api/{id}/add-time',     'App\Http\Controllers\Api\TaskStatuController@addTime')->name('production.task.statu.api.add_time');
        Route::post('/Task/Statu/Api/{id}/finish',      'App\Http\Controllers\Api\TaskStatuController@finish')->name('production.task.statu.api.finish');
        Route::post('/Task/Statu/Api/{id}/good-qty',     'App\Http\Controllers\Api\TaskStatuController@goodQty')->name('production.task.statu.api.good_qty');
        Route::post('/Task/Statu/Api/{id}/good-qty-stock','App\Http\Controllers\Api\TaskStatuController@goodQtyStock')->name('production.task.statu.api.good_qty_stock');
        Route::post('/Task/Statu/Api/{id}/bad-qty',      'App\Http\Controllers\Api\TaskStatuController@badQty')->name('production.task.statu.api.bad_qty');
        Route::put('/Task/Statu/Api/{id}/date',          'App\Http\Controllers\Api\TaskStatuController@updateDate')->name('production.task.statu.api.date');
        Route::put('/Task/Statu/Api/{id}/resource',      'App\Http\Controllers\Api\TaskStatuController@updateResource')->name('production.task.statu.api.resource');
        Route::post('/Task/Statu/Api/{id}/nc',           'App\Http\Controllers\Api\TaskStatuController@createNc')->name('production.task.statu.api.nc');
        // Visa de libération de la phase (postes de charge qui le demandent)
        Route::post('/Task/Statu/Api/{id}/release',      'App\Http\Controllers\Api\TaskStatuController@release')->middleware('permission:task-release')->name('production.task.statu.api.release');
        Route::delete('/Task/Statu/Api/{id}/release',    'App\Http\Controllers\Api\TaskStatuController@revokeRelease')->middleware('permission:task-release')->name('production.task.statu.api.release.revoke');
        // Onglet Contrôle : mesures du plan de contrôle validé de l'article
        Route::get('/Task/Statu/Api/{id}/inspection',           'App\Http\Controllers\Inspection\InspectionDossierController@taskShow')->name('production.task.statu.api.inspection');
        Route::post('/Task/Statu/Api/{id}/inspection/measure',  'App\Http\Controllers\Inspection\InspectionDossierController@taskMeasure')->name('production.task.statu.api.inspection.measure');
        Route::post('/Task/Statu/Api/{id}/inspection/close',    'App\Http\Controllers\Inspection\InspectionDossierController@taskClose')->name('production.task.statu.api.inspection.close');
        Route::post('/Task/Statu/Api/{id}/inspection/measures/{measure}/nc', 'App\Http\Controllers\Inspection\InspectionDossierController@taskNonConformity')->name('production.task.statu.api.inspection.nc');
    });

    Route::group(['prefix' => 'nesting', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:scheduling-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Planning\NestingController@index')->name('nesting.index');
        Route::get('/document', 'App\Http\Controllers\Planning\NestingController@document')->name('nesting.document');
        Route::get('/parts', 'App\Http\Controllers\Planning\NestingController@parts')->name('nesting.parts');
        Route::get('/services', 'App\Http\Controllers\Planning\NestingController@services')->name('nesting.services');
        Route::get('/sheet-stock', 'App\Http\Controllers\Planning\NestingController@sheetStock')->name('nesting.sheet-stock');
        Route::get('/bar-stock', 'App\Http\Controllers\Planning\NestingController@barStock')->name('nesting.bar-stock');
        Route::post('/compute', 'App\Http\Controllers\Planning\NestingController@compute')->name('nesting.compute');
        Route::get('/engine/status/{jobId}', 'App\Http\Controllers\Planning\NestingController@engineStatus')->name('nesting.engine.status');
        Route::post('/engine/follow-up/{jobId}', 'App\Http\Controllers\Planning\NestingController@engineFollowUp')->name('nesting.engine.follow-up');
        Route::get('/engine/preview/{jobId}/{sheet}', 'App\Http\Controllers\Planning\NestingController@enginePreview')->name('nesting.engine.preview');
        Route::get('/engine/download/{jobId}/{sheet}', 'App\Http\Controllers\Planning\NestingController@engineDownload')->name('nesting.engine.download');
    });

    // Every route of this group used to require authentication only: any
    // account could edit the company settings (PDF custom CSS included), roles
    // and permissions, integrations credentials, or issue an all-abilities API
    // token. They now require the permission that already gates the
    // "Administration" menu. The few routes called from regular screens opt out
    // below with withoutMiddleware().
    Route::group(['prefix' => 'admin', 'middleware' => ['auth', 'permission:your-company-menu']], function () {

        Route::post('/factory/announcement/create', 'App\Http\Controllers\Admin\FactoryController@storeAnnouncement')->middleware(['auth'])->name('admin.factory.announcement.create');
        Route::get('/factory/announcement/delete/{id}', 'App\Http\Controllers\Admin\FactoryController@deleteAnnouncement')->middleware(['auth'])->name('admin.factory.announcement.delete');
        Route::post('/factory/update', 'App\Http\Controllers\Admin\FactoryController@update')->middleware(['auth'])->name('admin.factory.update');
        Route::get('/factory', 'App\Http\Controllers\Admin\FactoryController@index')->middleware(['auth'])->name('admin.factory');

        Route::get('/roles-permissions', 'App\Http\Controllers\Admin\RoleController@index')->middleware(['auth'])->name('admin.roles.permissions');
        Route::post('/factory/role/store', 'App\Http\Controllers\Admin\RoleController@store')->middleware(['auth'])->name('admin.factory.role.store');
        Route::post('/factory/role/update/{id}', 'App\Http\Controllers\Admin\RoleController@update')->middleware(['auth'])->name('admin.factory.role.update');
        Route::get('/factory/role/delete/{role}', 'App\Http\Controllers\Admin\RoleController@destroy')->middleware(['auth'])->name('admin.factory.role.destroy');
        Route::post('/factory/permissions/store', 'App\Http\Controllers\Admin\PermissionController@store')->middleware(['auth'])->name('admin.factory.permissions.store');
        Route::get('/factory/permissions/delete/{permission}', 'App\Http\Controllers\Admin\PermissionController@destroy')->middleware(['auth'])->name('admin.factory.permissions.destroy');
        Route::post('/factory/role/permissions/store', 'App\Http\Controllers\Admin\RoleController@RolePemissionStore')->middleware(['auth'])->name('admin.factory.rolepermissions.store');
        Route::get('/integrations', [\App\Http\Controllers\Admin\IntegrationHubController::class, 'index'])->middleware(['auth', 'verified', 'has.role'])->name('admin.integrations.index');
        // admin/integrations/n2p (ancien écran settings) SUPPRIMÉ — refactor du
        // 2026-08-12 : la config N2P (transitions, options payload, priorité)
        // est portée par `integration_endpoints.metadata`, éditée depuis la
        // carte "Règles métier N2P" sur admin/integrations/endpoints/{id}/edit.

        Route::middleware(['auth', 'verified', 'has.role'])->prefix('integrations/endpoints')->name('admin.integrations.endpoints.')->group(function () {
            Route::get('/',                       [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'index'])->name('index');
            Route::get('/create',                 [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'create'])->name('create');
            Route::post('/',                      [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'store'])->name('store');
            Route::get('/{endpoint}/edit',        [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'edit'])->name('edit');
            Route::put('/{endpoint}',             [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'update'])->name('update');
            Route::delete('/{endpoint}',          [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'destroy'])->name('destroy');
            Route::post('/{endpoint}/regenerate', [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'regenerate'])->name('regenerate');
            Route::post('/{endpoint}/test',       [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'testConnection'])->name('test');
            Route::post('/{endpoint}/resync-sheets', [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'resyncSheets'])->name('resync-sheets');
            Route::get('/{endpoint}/deliveries',  [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'deliveries'])->name('deliveries');
            Route::post('/{endpoint}/deliveries/{delivery}/replay', [\App\Http\Controllers\Admin\IntegrationEndpointController::class, 'replay'])->name('deliveries.replay');
        });

        Route::middleware(['auth', 'verified', 'has.role'])->prefix('integrations/ai')->name('admin.integrations.ai.')->group(function () {
            Route::get('/',              [\App\Http\Controllers\Admin\AISettingsController::class, 'index'])->name('index');
            Route::put('/',              [\App\Http\Controllers\Admin\AISettingsController::class, 'update'])->name('update');
            Route::post('/import-env',   [\App\Http\Controllers\Admin\AISettingsController::class, 'importFromEnv'])->name('import-env');
            Route::post('/test',         [\App\Http\Controllers\Admin\AISettingsController::class, 'test'])->name('test');
        });

        Route::middleware(['auth', 'verified', 'has.role'])->prefix('integrations/mail')->name('admin.integrations.mail.')->group(function () {
            Route::get('/',    [\App\Http\Controllers\Admin\MailSettingsController::class, 'index'])->name('index');
            Route::put('/',    [\App\Http\Controllers\Admin\MailSettingsController::class, 'update'])->name('update');
            Route::post('/test', [\App\Http\Controllers\Admin\MailSettingsController::class, 'test'])->name('test');
        });

        Route::middleware(['auth', 'verified', 'has.role'])->prefix('integrations/esignature')->name('admin.integrations.esignature.')->group(function () {
            Route::get('/',      [\App\Http\Controllers\Admin\ESignatureSettingsController::class, 'index'])->name('index');
            Route::put('/',      [\App\Http\Controllers\Admin\ESignatureSettingsController::class, 'update'])->name('update');
            Route::post('/test', [\App\Http\Controllers\Admin\ESignatureSettingsController::class, 'test'])->name('test');
        });

        // NEST2BEND (simulation de pliage en iframe) : URL + clé API chiffrée, état de l'abonnement.
        Route::middleware(['auth', 'verified', 'has.role'])->prefix('integrations/nest2bend')->name('admin.integrations.nest2bend.')->group(function () {
            Route::get('/',      [\App\Http\Controllers\Admin\Nest2BendSettingsController::class, 'index'])->name('index');
            Route::put('/',      [\App\Http\Controllers\Admin\Nest2BendSettingsController::class, 'update'])->name('update');
            Route::post('/test', [\App\Http\Controllers\Admin\Nest2BendSettingsController::class, 'test'])->name('test');
        });

        // Configurateurs externes : URL, clé chiffrée, affichage, documents et familles proposés.
        Route::middleware(['auth', 'verified', 'has.role'])->prefix('integrations/configurators')->name('admin.integrations.configurators.')->group(function () {
            Route::get('/',                      [\App\Http\Controllers\Admin\ConfiguratorSettingsController::class, 'index'])->name('index');
            Route::post('/',                     [\App\Http\Controllers\Admin\ConfiguratorSettingsController::class, 'store'])->name('store');
            Route::put('/{configurator}',        [\App\Http\Controllers\Admin\ConfiguratorSettingsController::class, 'update'])->whereNumber('configurator')->name('update');
            Route::post('/{configurator}/test',  [\App\Http\Controllers\Admin\ConfiguratorSettingsController::class, 'test'])->whereNumber('configurator')->middleware('throttle:10,1')->name('test');
        });

        // SharePoint (recopie de la GED, sens unique) : application Entra ID, secret chiffré, site cible.
        Route::middleware(['auth', 'verified', 'has.role'])->prefix('integrations/sharepoint')->name('admin.integrations.sharepoint.')->group(function () {
            Route::get('/',          [\App\Http\Controllers\Admin\SharePointSettingsController::class, 'index'])->name('index');
            Route::put('/',          [\App\Http\Controllers\Admin\SharePointSettingsController::class, 'update'])->name('update');
            Route::post('/test',     [\App\Http\Controllers\Admin\SharePointSettingsController::class, 'test'])->middleware('throttle:10,1')->name('test');
            Route::post('/backfill', [\App\Http\Controllers\Admin\SharePointSettingsController::class, 'backfill'])->middleware('throttle:5,1')->name('backfill');
            Route::post('/retry',    [\App\Http\Controllers\Admin\SharePointSettingsController::class, 'retry'])->middleware('throttle:10,1')->name('retry');
        });

        Route::middleware(['auth', 'verified', 'has.role'])->prefix('email-logs')->name('admin.email-logs.')->group(function () {
            Route::get('/',        [\App\Http\Controllers\Admin\EmailLogsController::class, 'index'])->name('index');
            Route::get('/{log}',   [\App\Http\Controllers\Admin\EmailLogsController::class, 'show'])->name('show');
            Route::post('/{log}/resend', [\App\Http\Controllers\Admin\EmailLogsController::class, 'resend'])->name('resend');
        });

        Route::middleware(['auth'])->prefix('integrations/qonto')->name('admin.integrations.qonto.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Integrations\QontoSettingsController::class, 'index'])->name('index');
            Route::get('/connect', [\App\Http\Controllers\Integrations\QontoSettingsController::class, 'connect'])->name('connect');
            Route::post('/sync', [\App\Http\Controllers\Integrations\QontoSettingsController::class, 'sync'])->name('sync');
            Route::post('/settings', [\App\Http\Controllers\Integrations\QontoSettingsController::class, 'settings'])->name('settings');
            Route::post('/disconnect', [\App\Http\Controllers\Integrations\QontoSettingsController::class, 'disconnect'])->name('disconnect');
            Route::post('/reviews/{reviewId}/resolve', [\App\Http\Controllers\Integrations\QontoSettingsController::class, 'resolve'])->name('resolve');
        });

        Route::post('/factory/custom-field/store', 'App\Http\Controllers\Admin\FactoryController@storeCustomField')->middleware(['auth'])->name('admin.factory.custom.field.store');
        Route::post('/factory/custom-field-value/storeOrUpdate/{id}/{type}', 'App\Http\Controllers\Admin\FactoryController@storeOrUpdateCustomField')->withoutMiddleware('permission:your-company-menu')->middleware(['auth'])->name('admin.factory.custom.field.value.store.update');
        
        Route::post('/document-code-template/store', 'App\Http\Controllers\Admin\DocumentCodeTemplateController@store')->middleware(['auth'])->name('admin.document.code.template.store');
        Route::post('/document-code-template/update/{id}', 'App\Http\Controllers\Admin\DocumentCodeTemplateController@update')->middleware(['auth'])->name('admin.document.code.template.update');
        
        Route::get('/time-unit-settings', [\App\Http\Controllers\Admin\TimeUnitSettingsController::class, 'index'])->middleware(['auth'])->name('admin.time.unit.settings');
        Route::put('/time-unit-settings', [\App\Http\Controllers\Admin\TimeUnitSettingsController::class, 'update'])->middleware(['auth'])->name('admin.time.unit.settings.update');
        Route::get('/estimated-budgets-settings', 'App\Http\Controllers\Admin\FactoryController@estimatedBudgetsSettingView')->middleware(['auth'])->name('admin.estimated.budgets.settings');
        Route::get('/estimated-budgets/json/list',         'App\Http\Controllers\Admin\FactoryController@estimatedBudgetsJsonList')->middleware(['auth'])->name('admin.estimated.budgets.json.list');
        Route::post('/estimated-budgets/json/store',       'App\Http\Controllers\Admin\FactoryController@estimatedBudgetsJsonStore')->middleware(['auth'])->name('admin.estimated.budgets.json.store');
        Route::put('/estimated-budgets/json/update/{id}',  'App\Http\Controllers\Admin\FactoryController@estimatedBudgetsJsonUpdate')->middleware(['auth'])->name('admin.estimated.budgets.json.update');
        Route::delete('/estimated-budgets/json/{id}',      'App\Http\Controllers\Admin\FactoryController@estimatedBudgetsJsonDestroy')->middleware(['auth'])->name('admin.estimated.budgets.json.destroy');

        Route::get('/kanban-settings',                    'App\Http\Controllers\Admin\FactoryController@kanbanSettingView')->middleware(['auth'])->name('admin.kanban.settings');
        Route::get('/kanban-settings/json/list',           'App\Http\Controllers\Admin\FactoryController@kanbanSettingJsonList')->middleware(['auth'])->name('admin.kanban.settings.json.list');
        Route::post('/kanban-settings/json/store',         'App\Http\Controllers\Admin\FactoryController@kanbanSettingJsonStore')->middleware(['auth'])->name('admin.kanban.settings.json.store');
        Route::patch('/kanban-settings/json/{id}/up',      'App\Http\Controllers\Admin\FactoryController@kanbanSettingJsonUp')->middleware(['auth'])->name('admin.kanban.settings.json.up');
        Route::patch('/kanban-settings/json/{id}/down',    'App\Http\Controllers\Admin\FactoryController@kanbanSettingJsonDown')->middleware(['auth'])->name('admin.kanban.settings.json.down');
        Route::delete('/kanban-settings/json/{id}',        'App\Http\Controllers\Admin\FactoryController@kanbanSettingJsonDestroy')->middleware(['auth'])->name('admin.kanban.settings.json.destroy');

        Route::get('/imports-exports', 'App\Http\Controllers\Admin\ImportsExportsController@index')->middleware(['auth'])->name('admin.imports.exports');
        // Assistant d'import (correspondance des colonnes, aperçu, import)
        Route::get('/imports/{type}/template', 'App\Http\Controllers\Admin\DataImportController@template')->middleware(['auth'])->name('admin.imports.template');
        Route::post('/imports/{type}/preview', 'App\Http\Controllers\Admin\DataImportController@preview')->middleware(['auth'])->name('admin.imports.preview');
        Route::post('/imports/{type}/check',   'App\Http\Controllers\Admin\DataImportController@check')->middleware(['auth'])->name('admin.imports.check');
        Route::post('/imports/{type}/run',     'App\Http\Controllers\Admin\DataImportController@run')->middleware(['auth', 'throttle:20,1'])->name('admin.imports.run');
        Route::get('/invoice-export/json/list',        'App\Http\Controllers\Admin\ImportsExportsController@invoiceExportJsonList')->withoutMiddleware('permission:your-company-menu')->middleware(['auth', 'permission:your-company-menu|accounting-menu'])->name('admin.invoice.export.json.list');
        Route::post('/invoice-export/export/{ext}',    'App\Http\Controllers\Admin\ImportsExportsController@invoiceExport')->withoutMiddleware('permission:your-company-menu')->middleware(['auth', 'permission:your-company-menu|accounting-menu'])->name('admin.invoice.export');
        Route::get('/fec-export/json/list',            'App\Http\Controllers\Admin\ImportsExportsController@fecExportJsonList')->withoutMiddleware('permission:your-company-menu')->middleware(['auth', 'permission:your-company-menu|accounting-menu'])->name('admin.fec.export.json.list');
        Route::post('/fec-export/export/{ext}',        'App\Http\Controllers\Admin\ImportsExportsController@fecExport')->withoutMiddleware('permission:your-company-menu')->middleware(['auth', 'permission:your-company-menu|accounting-menu'])->name('admin.fec.export');

        // Journal des consultations (traçabilité des accès aux affaires) : Admin seulement.
        Route::middleware(['auth', 'permission:audit-access-log'])->prefix('access-log')->name('admin.access-log.')->group(function () {
            Route::get('/',            [\App\Http\Controllers\Admin\AccessLogController::class, 'index'])->name('index');
            Route::get('/json/list',   [\App\Http\Controllers\Admin\AccessLogController::class, 'list'])->name('json.list');
            Route::get('/export.csv',  [\App\Http\Controllers\Admin\AccessLogController::class, 'export'])->name('export');
        });
        // Journal du connecteur IA (MCP, /mcp/erp) : même droit que le journal des consultations.
        Route::get('/mcp-calls', [\App\Http\Controllers\Admin\McpCallLogController::class, 'index'])
            ->middleware(['auth', 'permission:audit-access-log'])->name('admin.mcp-calls.index');

        Route::get('/logs-view', 'App\Http\Controllers\Admin\FactoryController@logsView')->middleware(['auth'])->name('admin.logs.view');
        Route::get('/logs-viewer/json/meta', 'App\Http\Controllers\Admin\LogsViewerController@meta')->withoutMiddleware('permission:your-company-menu')->middleware(['auth'])->name('admin.logs-viewer.json.meta');

        Route::middleware(['auth'])->prefix('api-tokens')->name('admin.api-tokens.')->group(function () {
            Route::get('/',           [\App\Http\Controllers\Admin\ApiTokenController::class, 'index'])->name('index');
            Route::post('/',          [\App\Http\Controllers\Admin\ApiTokenController::class, 'store'])->name('store');
            Route::patch('/{token}',  [\App\Http\Controllers\Admin\ApiTokenController::class, 'update'])->name('update');
            Route::delete('/{token}', [\App\Http\Controllers\Admin\ApiTokenController::class, 'destroy'])->name('destroy');
        });
        Route::get('/logs-viewer/json/list', 'App\Http\Controllers\Admin\LogsViewerController@list')->withoutMiddleware('permission:your-company-menu')->middleware(['auth'])->name('admin.logs-viewer.json.list');
    
        // Were declared without any middleware: update/delete answered anonymous
        // requests, which made the template XSS (GHSA-fp5p-mpqh-7fvx) injectable
        // without an account.
        Route::middleware(['auth', 'verified', 'has.role'])->group(function () {
            Route::get('/emails/templates', 'App\Http\Controllers\Admin\EmailTemplateController@index')->name('admin.emails.templates.index');
            Route::post('/emails/templates/store', 'App\Http\Controllers\Admin\EmailTemplateController@store')->name('admin.emails.templates.store');
            Route::post('/emails/templates/update/{emailTemplate}', 'App\Http\Controllers\Admin\EmailTemplateController@update')->name('admin.emails.templates.update');
            Route::delete('/emails/templates/delete/{emailTemplate}', 'App\Http\Controllers\Admin\EmailTemplateController@destroy')->name('admin.emails.templates.delete');
        });

    });

    Route::group(['prefix' => 'human-resources', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        // Écrans RH : salariés, contrats, salaires, présence (GHSA-4fxm-cprv-pjr2 : ils
        // n'exigeaient aucun droit). Les notes de frais, plus bas, restent ouvertes au
        // salarié pour les siennes (contrôle dans authorizeExpenseReport()).
        Route::middleware('permission:human-resources-menu')->group(function () {
            Route::get('/', 'App\Http\Controllers\Admin\HumanResourcesController@index')->name('human.resources');
            Route::get('/index', 'App\Http\Controllers\Admin\HumanResourcesController@index')->name('human.resources.index');
            Route::get('/attendance', 'App\Http\Controllers\Admin\HumanResourcesController@attendanceReport')->name('human.resources.attendance');
            Route::get('/users', 'App\Http\Controllers\Admin\HumanResourcesController@indexUsers')->name('human.resources.index.users');
            Route::get('/user/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@ShowUser')->name('human.resources.show.user');
        });
    
        // Update User
        Route::match(['post', 'put'], '/update/user/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@UpdateUser')->middleware('permission:human-resources-menu')->name('human.resources.update.user');

        // Badge opérateur de l'écran de scan (impression)
        Route::get('/user/{id}/badge', 'App\Http\Controllers\Admin\HumanResourcesController@printUserBadge')->middleware('permission:human-resources-menu')->name('human.resources.user.badge');

        //lock User
        Route::post('/lock/user/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@LockUser')->middleware('permission:human-resources-menu')->name('human.resources.lock.user');

        // Employment Contract
        Route::group(['prefix' => 'contract', 'middleware' => ['permission:human-resources-menu']], function () {
            // Create Employment Contract
            Route::post('/create', 'App\Http\Controllers\Admin\HumanResourcesController@storeUserEmploymentContract')->name('human.resources.create.contract');
            Route::post('/store', 'App\Http\Controllers\Admin\HumanResourcesController@storeUserEmploymentContract')->name('human.resources.store.user.contract');
    
            // Update Employment Contract
            Route::post('/update', 'App\Http\Controllers\Admin\HumanResourcesController@updateUserEmploymentContract')->name('human.resources.update.contract');
            Route::put('/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@updateUserEmploymentContract')->name('human.resources.update.user.contract');
        });

        // Payroll variable elements export
        Route::group(['prefix' => 'payroll', 'middleware' => ['permission:human-resources-menu']], function () {
            Route::get('/export', 'App\Http\Controllers\HumanResources\PayrollExportController@index')->name('human.resources.payroll.export');
            Route::post('/export/{ext}', 'App\Http\Controllers\HumanResources\PayrollExportController@export')->name('human.resources.payroll.export.download');
        });

        // Leave entitlements and balances
        Route::group(['prefix' => 'leave', 'middleware' => ['permission:human-resources-menu']], function () {
            Route::get('/balances', 'App\Http\Controllers\HumanResources\LeaveController@index')->name('human.resources.leave.balances');
            Route::post('/balances', 'App\Http\Controllers\HumanResources\LeaveController@storeBalance')->name('human.resources.leave.balance.store');
            Route::post('/balances/generate', 'App\Http\Controllers\HumanResources\LeaveController@generateBalances')->name('human.resources.leave.balance.generate');
            Route::post('/types', 'App\Http\Controllers\HumanResources\LeaveController@storeType')->name('human.resources.leave.type.store');
            Route::post('/types/{id}', 'App\Http\Controllers\HumanResources\LeaveController@updateType')->name('human.resources.leave.type.update');
        });

        // Employment Contract
        Route::group(['prefix' => 'expense'], function () {
            // Expense categories: HR configuration
            Route::middleware('permission:human-resources-menu')->group(function () {
                Route::post('/create/category', 'App\Http\Controllers\Admin\HumanResourcesController@storeUserExpenseCategorie')->name('human.resources.create.expense.category');
                Route::post('/category', 'App\Http\Controllers\Admin\HumanResourcesController@storeUserExpenseCategorie')->name('human.resources.store.user.expense.category');
                Route::post('/update/category', 'App\Http\Controllers\Admin\HumanResourcesController@updateUserExpenseCategorie')->name('human.resources.update.expense.category');
                Route::put('/category/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@updateUserExpenseCategorie')->name('human.resources.update.user.expense.category');
            });
            // Create Expense Report User
            Route::post('/create/report', 'App\Http\Controllers\Admin\HumanResourcesController@storeUserExpenseReport')->name('human.resources.create.expense.report');
            Route::post('/report', 'App\Http\Controllers\Admin\HumanResourcesController@storeUserExpenseReport')->name('human.resources.store.user.expense.report');
            // Update Expense Report User
            Route::post('/update/report', 'App\Http\Controllers\Admin\HumanResourcesController@updateUserExpenseReport')->name('human.resources.update.expense.report');
            Route::put('/report/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@updateUserExpenseReport')->name('human.resources.update.user.expense.report');
            // Show Expense User
            Route::get('/show/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@ShowExpenseUser')->name('human.resources.show.expense');
            // Create Expense  User
            Route::post('/create/expense/{report_id}', 'App\Http\Controllers\Admin\HumanResourcesController@storeExpenseUser')->name('human.resources.create.expense.line');
            // Update Expense  User
            Route::post('/update/expense/{id}', 'App\Http\Controllers\Admin\HumanResourcesController@updateExpenseUser')->name('human.resources.update.expense.line');
             // Valide Expense  User
            Route::post('/valide/report', 'App\Http\Controllers\Admin\HumanResourcesController@valideExpenseUser')->name('human.resources.valide.expense.report');
            // Receipts (GED) not yet entered, and AI reading of one of them
            Route::get('/receipts/{report_id}', 'App\Http\Controllers\Admin\HumanResourcesController@expenseReceiptsJson')->name('human.resources.expense.receipts.json')->whereNumber('report_id');
            Route::post('/receipts/{report_id}/read/{file_id}', 'App\Http\Controllers\Admin\HumanResourcesController@readExpenseReceipt')->name('human.resources.expense.receipts.read')->whereNumber(['report_id', 'file_id'])->middleware('throttle:20,1');
            // Serve Expense scan file (stored outside web root)
            Route::get('/file/{filename}', 'App\Http\Controllers\Admin\HumanResourcesController@serveExpenseFile')->name('human.resources.expense.file')->where('filename', '[a-f0-9\-]+\.(jpeg|jpg|png|gif|pdf)');
        });
    });

    // quality-menu ne masquait que le menu : tout rôle lisait et modifiait NC, actions,
    // causes, dérogations, appareils… par l'URL. Le contrôle en fabrication et la fiche
    // article passent par inspection-dossiers / inspection-plans (hors de ce préfixe).
    Route::group(['prefix' => 'quality', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:quality-menu']], function () {
        // Index route
        Route::get('/', 'App\Http\Controllers\Quality\QualityController@index')->name('quality');
        // Ancien écran d'inspection retiré : l'URL (favoris, notifications) mène aux plans qualité.
        Route::redirect('/inspection-projects', 'plans')->name('quality.inspection.projects');
        Route::get('/plans', 'App\Http\Controllers\Inspection\InspectionPlanController@indexView')->name('quality.plans');
        Route::get('/plans/{plan}/bubbler', 'App\Http\Controllers\Inspection\InspectionPlanController@bubbler')->name('inspection.plans.bubbler');
        Route::get('/inspections/{dossier}', 'App\Http\Controllers\Inspection\InspectionDossierController@page')->name('quality.inspections.show');
        Route::get('/inspections/{dossier}/report', 'App\Http\Controllers\Inspection\InspectionReportController@page')->name('quality.inspections.report');

        // Essais et CND (épreuves de pression, VT, PT, MT, RT, UT) d'une ligne de commande.
        // Lecture pour tous, saisie sous quality-tests-edit, visa sous quality-tests-approve.
        Route::group(['prefix' => 'tests'], function () {
            Route::get('/', 'App\Http\Controllers\Quality\QualityTestsController@index')->name('quality.tests');
            Route::get('/{test}', 'App\Http\Controllers\Quality\QualityTestsController@show')->name('quality.tests.show')->whereNumber('test');
            Route::group(['middleware' => ['permission:quality-tests-edit']], function () {
                Route::post('/', 'App\Http\Controllers\Quality\QualityTestsController@store')->name('quality.tests.store');
                Route::post('/{test}', 'App\Http\Controllers\Quality\QualityTestsController@update')->name('quality.tests.update')->whereNumber('test');
                Route::post('/{test}/nc', 'App\Http\Controllers\Quality\QualityTestsController@nonConformity')->name('quality.tests.nc')->whereNumber('test');
            });
            Route::post('/{test}/approve', 'App\Http\Controllers\Quality\QualityTestsController@approve')->name('quality.tests.approve')->whereNumber('test')->middleware('permission:quality-tests-approve');
        });

        // Soudage : modes opératoires (DMOS) et qualifications des soudeurs (EN ISO 9606).
        // Lecture pour tous, écriture sous welding-manage.
        Route::group(['prefix' => 'welding'], function () {
            Route::get('/procedures', 'App\Http\Controllers\Quality\WeldingController@procedures')->name('welding.procedures');
            Route::get('/procedures/{procedure}', 'App\Http\Controllers\Quality\WeldingController@showProcedure')->name('welding.procedures.show')->whereNumber('procedure');
            Route::get('/welders', 'App\Http\Controllers\Quality\WeldingController@welders')->name('welding.welders');
            Route::get('/qualifications/{qualification}', 'App\Http\Controllers\Quality\WeldingController@showQualification')->name('welding.qualifications.show')->whereNumber('qualification');

            Route::group(['middleware' => ['permission:welding-manage']], function () {
                Route::post('/procedures', 'App\Http\Controllers\Quality\WeldingController@storeProcedure')->name('welding.procedures.store');
                Route::post('/procedures/{procedure}', 'App\Http\Controllers\Quality\WeldingController@updateProcedure')->name('welding.procedures.update')->whereNumber('procedure');
                Route::post('/qualifications', 'App\Http\Controllers\Quality\WeldingController@storeQualification')->name('welding.qualifications.store');
                Route::post('/qualifications/{qualification}', 'App\Http\Controllers\Quality\WeldingController@updateQualification')->name('welding.qualifications.update')->whereNumber('qualification');
                Route::post('/qualifications/{qualification}/confirm', 'App\Http\Controllers\Quality\WeldingController@confirm')->name('welding.qualifications.confirm')->whereNumber('qualification');
                Route::post('/welders/{user}/stamp', 'App\Http\Controllers\Quality\WeldingController@updateStamp')->name('welding.welders.stamp')->whereNumber('user');
            });
        });

        // Routes for Process Diagrams
        Route::get('/process-diagrams', 'App\Http\Controllers\Quality\ProcessDiagramController@indexView')->name('quality.process-diagrams');
        Route::group(['prefix' => 'process-diagrams'], function () {
            Route::get('/list',    'App\Http\Controllers\Quality\ProcessDiagramController@index')->name('quality.process-diagrams.index');
            Route::post('/list',   'App\Http\Controllers\Quality\ProcessDiagramController@store')->name('quality.process-diagrams.store');
            Route::get('/{id}',    'App\Http\Controllers\Quality\ProcessDiagramController@show')->name('quality.process-diagrams.show');
            Route::put('/{id}',    'App\Http\Controllers\Quality\ProcessDiagramController@update')->name('quality.process-diagrams.update');
            Route::delete('/{id}', 'App\Http\Controllers\Quality\ProcessDiagramController@delete')->name('quality.process-diagrams.delete');
        });

        // Routes for Action
        Route::group(['prefix' => 'action'], function () {
            Route::get('/', 'App\Http\Controllers\Quality\QualityActionController@index')->name('quality.action');
            Route::post('/create', 'App\Http\Controllers\Quality\QualityActionController@store')->name('quality.action.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityActionController@update')->name('quality.action.update');
        });
    
        // Routes for Device
        Route::group(['prefix' => 'device'], function () {
            Route::post('/create', 'App\Http\Controllers\Quality\QualityControlDeviceController@store')->name('quality.device.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityControlDeviceController@update')->name('quality.device.update');
            Route::get('/picture/{filename}', 'App\Http\Controllers\Quality\QualityControlDeviceController@servePicture')
                ->where('filename', '[A-Za-z0-9._-]+')
                ->name('quality.device.picture');
        });
    
        // Routes for NonConformitie
        Route::group(['prefix' => 'nonConformitie'], function () {
            Route::get('/', 'App\Http\Controllers\Quality\QualityNonConformityController@index')->name('quality.nonConformitie');
            Route::post('/create', 'App\Http\Controllers\Quality\QualityNonConformityController@store')->name('quality.nonConformitie.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityNonConformityController@update')->name('quality.nonConformitie.update');
            Route::post('/close/{id}', 'App\Http\Controllers\Quality\QualityNonConformityController@closeResolutionDate')->name('quality.nonConformitie.close.resolutionDate');
            Route::post('/reopen/{id}', 'App\Http\Controllers\Quality\QualityNonConformityController@reopenResolutionDate')->name('quality.nonConformitie.reopen.resolutionDate');
            // React API routes
            Route::get('/api/list', 'App\Http\Controllers\Quality\QualityNonConformityController@apiList')->name('quality.nonConformitie.api.list');
            Route::post('/api/store', 'App\Http\Controllers\Quality\QualityNonConformityController@apiStore')->name('quality.nonConformitie.api.store');
            Route::post('/api/{id}/update', 'App\Http\Controllers\Quality\QualityNonConformityController@apiUpdate')->name('quality.nonConformitie.api.update');
            Route::post('/api/{id}/close', 'App\Http\Controllers\Quality\QualityNonConformityController@apiClose')->name('quality.nonConformitie.api.close');
            Route::post('/api/{id}/reopen', 'App\Http\Controllers\Quality\QualityNonConformityController@apiReopen')->name('quality.nonConformitie.api.reopen');
            Route::get('/api/{id}/history', 'App\Http\Controllers\Quality\QualityNonConformityController@apiHistory')->whereNumber('id')->name('quality.nonConformitie.api.history');
            // Impact de la NC (coûts, délai, ordre de retouche) : App\Services\Quality\NonConformityImpact
            Route::get('/api/cost-stats', 'App\Http\Controllers\Quality\NonConformityImpactController@stats')->name('quality.nonConformitie.api.cost-stats');
            Route::get('/api/{id}/impact', 'App\Http\Controllers\Quality\NonConformityImpactController@show')->whereNumber('id')->name('quality.nonConformitie.api.impact');
            Route::post('/api/{id}/impact', 'App\Http\Controllers\Quality\NonConformityImpactController@update')->whereNumber('id')->name('quality.nonConformitie.api.impact.update');
            Route::post('/api/{id}/rework', 'App\Http\Controllers\Quality\NonConformityImpactController@rework')->whereNumber('id')
                ->middleware('permission:quality-rework-order')->name('quality.nonConformitie.api.rework');
            Route::post('/api/{id}/delay', 'App\Http\Controllers\Quality\NonConformityImpactController@delay')->whereNumber('id')
                ->middleware('permission:quality-rework-order')->name('quality.nonConformitie.api.delay');
        });
    
        // Routes for Derogation
        Route::group(['prefix' => 'derogation'], function () {
            Route::get('/', 'App\Http\Controllers\Quality\QualityDerogationController@index')->name('quality.derogation');
            Route::post('/create', 'App\Http\Controllers\Quality\QualityDerogationController@store')->name('quality.derogation.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityDerogationController@update')->name('quality.derogation.update');
            Route::get('/company-data', 'App\Http\Controllers\Quality\QualityDerogationController@companyData')->name('quality.derogation.company-data');
            Route::get('/{id}', 'App\Http\Controllers\Quality\QualityDerogationController@show')->whereNumber('id')->name('quality.derogation.show');
            Route::get('/{id}/preview', 'App\Http\Controllers\Quality\QualityDerogationController@preview')->whereNumber('id')->name('quality.derogation.preview');
            // Accord du client par DocuSign (e-mail au contact)
            Route::post('/{id}/signature', 'App\Http\Controllers\Quality\QualityDerogationController@sendSignature')->whereNumber('id')->middleware('throttle:10,1')->name('quality.derogation.signature.send');
            Route::post('/{id}/signature/sync', 'App\Http\Controllers\Quality\QualityDerogationController@syncSignature')->whereNumber('id')->name('quality.derogation.signature.sync');
        });

        // Routes for AMDEC
        Route::group(['prefix' => 'amdec'], function () {
            Route::get('/', 'App\Http\Controllers\Quality\QualityAmdecController@index')->name('quality.amdec');
            Route::post('/create', 'App\Http\Controllers\Quality\QualityAmdecController@store')->name('quality.amdec.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityAmdecController@update')->name('quality.amdec.update');
        });
    
        // Routes for Failure
        Route::group(['prefix' => 'failure'], function () {
            Route::post('/create', 'App\Http\Controllers\Quality\QualityFailureController@store')->name('quality.failure.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityFailureController@update')->name('quality.failure.update');
        });
    
        // Routes for Cause
        Route::group(['prefix' => 'cause'], function () {
            Route::post('/create', 'App\Http\Controllers\Quality\QualityCauseController@store')->name('quality.cause.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityCauseController@update')->name('quality.cause.update');
        });
    
        // Routes for Correction
        Route::group(['prefix' => 'correction'], function () {
            Route::post('/create', 'App\Http\Controllers\Quality\QualityCorrectionController@store')->name('quality.correction.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Quality\QualityCorrectionController@update')->name('quality.correction.update');
        });

        // JSON API routes for React component
        Route::prefix('json')->group(function () {
            Route::get('/devices',              'App\Http\Controllers\Quality\QualityControlDeviceController@jsonList')->name('quality.json.devices');
            Route::post('/devices/create',      'App\Http\Controllers\Quality\QualityControlDeviceController@jsonStore')->name('quality.json.devices.create');
            Route::post('/devices/update/{id}', 'App\Http\Controllers\Quality\QualityControlDeviceController@jsonUpdate')->name('quality.json.devices.update');
            Route::get('/select-data',          'App\Http\Controllers\Quality\QualityController@jsonSelectData')->name('quality.json.select-data');
            Route::post('/failure/create',      'App\Http\Controllers\Quality\QualityFailureController@jsonStore')->name('quality.json.failure.create');
            Route::post('/failure/update/{id}', 'App\Http\Controllers\Quality\QualityFailureController@jsonUpdate')->name('quality.json.failure.update');
            Route::post('/cause/create',        'App\Http\Controllers\Quality\QualityCauseController@jsonStore')->name('quality.json.cause.create');
            Route::post('/cause/update/{id}',   'App\Http\Controllers\Quality\QualityCauseController@jsonUpdate')->name('quality.json.cause.update');
            Route::post('/correction/create',      'App\Http\Controllers\Quality\QualityCorrectionController@jsonStore')->name('quality.json.correction.create');
            Route::post('/correction/update/{id}', 'App\Http\Controllers\Quality\QualityCorrectionController@jsonUpdate')->name('quality.json.correction.update');
        });
    });

    // Plans de contrôle (bullage) — lecture pour tous, écriture et validation sous permission.
    Route::group(['prefix' => 'inspection-plans', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        $plans = \App\Http\Controllers\Inspection\InspectionPlanController::class;
        $points = \App\Http\Controllers\Inspection\InspectionPlanPointController::class;
        $edit = 'permission:' . \App\Http\Controllers\Inspection\InspectionPlanController::EDIT_PERMISSION;
        $approve = 'permission:' . \App\Http\Controllers\Inspection\InspectionPlanController::APPROVE_PERMISSION;

        Route::get('/', [$plans, 'index'])->name('inspection.plans.index');
        Route::get('/product/{product}', [$plans, 'forProduct'])->name('inspection.plans.product');
        Route::get('/{plan}', [$plans, 'show'])->name('inspection.plans.show');
        Route::get('/{plan}/thumbnail', [$plans, 'thumbnail'])->name('inspection.plans.thumbnail');

        Route::post('/', [$plans, 'store'])->middleware($edit)->name('inspection.plans.store');
        Route::patch('/{plan}', [$plans, 'update'])->middleware($edit)->name('inspection.plans.update');
        Route::delete('/{plan}', [$plans, 'destroy'])->middleware($edit)->name('inspection.plans.destroy');
        Route::post('/{plan}/thumbnail', [$plans, 'storeThumbnail'])->middleware($edit)->name('inspection.plans.thumbnail.store');
        Route::post('/{plan}/approve', [$plans, 'approve'])->middleware($approve)->name('inspection.plans.approve');

        Route::post('/{plan}/points', [$points, 'store'])->middleware($edit)->name('inspection.plans.points.store');
        Route::post('/{plan}/points/renumber', [$points, 'renumber'])->middleware($edit)->name('inspection.plans.points.renumber');
        Route::post('/{plan}/read-zone', [$points, 'readZone'])->middleware([$edit, 'throttle:30,1'])->name('inspection.plans.read-zone');
        Route::patch('/points/{point}', [$points, 'update'])->middleware($edit)->name('inspection.plans.points.update');
        Route::delete('/points/{point}', [$points, 'destroy'])->middleware($edit)->name('inspection.plans.points.destroy');
    });

    // Contrôle libre : article choisi à la main, sans tâche (même fiche que l'onglet Contrôle).
    Route::group(['prefix' => 'inspection-dossiers', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory']], function () {
        $dossiers = \App\Http\Controllers\Inspection\InspectionDossierController::class;

        Route::post('/', [$dossiers, 'store'])->name('inspection.dossiers.store');
        Route::get('/{dossier}', [$dossiers, 'show'])->name('inspection.dossiers.show');
        Route::post('/{dossier}/measure', [$dossiers, 'measure'])->name('inspection.dossiers.measure');
        Route::post('/{dossier}/close', [$dossiers, 'close'])->name('inspection.dossiers.close');
        Route::post('/{dossier}/measures/{measure}/nc', [$dossiers, 'nonConformity'])->name('inspection.dossiers.nc');

        // Rapport premier article : signatures sous permission (contrôlées dans le contrôleur).
        $reports = \App\Http\Controllers\Inspection\InspectionReportController::class;
        Route::get('/{dossier}/report', [$reports, 'show'])->name('inspection.reports.show');
        Route::patch('/{dossier}/report', [$reports, 'update'])->name('inspection.reports.update');
        Route::post('/{dossier}/report/sign', [$reports, 'sign'])->name('inspection.reports.sign');
        Route::post('/{dossier}/report/pdf', [$reports, 'generate'])->name('inspection.reports.generate');
    });

    // Vue d'ensemble des méthodes : entrée du menu Planification.
    Route::get('/methods/overview', 'App\Http\Controllers\Methods\MethodsController@overview')
        ->middleware(['auth', 'verified', 'has.role', 'check.factory', 'permission:methods-menu|scheduling-menu'])
        ->name('methods.overview');

    // methods-menu ne masquait que le menu : tout rôle modifiait postes, ressources,
    // unités, outils par l'URL.
    Route::group(['prefix' => 'methods', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:methods-menu']], function () {
        // Index route
        Route::get('/', 'App\Http\Controllers\Methods\MethodsController@index')->name('methods');
    
        // Routes for Unit
        Route::group(['prefix' => 'unit'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\UnitsController@index')->name('methods.unit');
            Route::post('/create', 'App\Http\Controllers\Methods\UnitsController@store')->name('methods.unit.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\UnitsController@update')->name('methods.unit.update');
        });
    
        // Routes for Family
        Route::group(['prefix' => 'family'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\FamiliesController@index')->name('methods.family');
            Route::post('/create', 'App\Http\Controllers\Methods\FamiliesController@store')->name('methods.family.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\FamiliesController@update')->name('methods.family.update');
        });
    
        // Routes for Service
        Route::group(['prefix' => 'service'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\ServicesController@index')->name('methods.service');
            Route::post('/create', 'App\Http\Controllers\Methods\ServicesController@store')->name('methods.service.create');
            Route::get('/show/{id}', 'App\Http\Controllers\Methods\ServicesController@show')->name('methods.service.show');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\ServicesController@update')->name('methods.service.update');
            Route::post('/edit/{id}/image', 'App\Http\Controllers\Methods\ServicesController@StoreImage')->name('methods.service.update.picture');
        });
    
        // Routes for Section
        Route::group(['prefix' => 'section'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\SectionsController@index')->name('methods.section');
            Route::post('/create', 'App\Http\Controllers\Methods\SectionsController@store')->name('methods.section.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\SectionsController@update')->name('methods.section.update');
        });

    
        // Routes for Ressources
        Route::group(['prefix' => 'ressources'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\RessourcesController@index')->name('methods.ressource');
            Route::post('/create', 'App\Http\Controllers\Methods\RessourcesController@store')->name('methods.ressource.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\RessourcesController@update')->name('methods.ressource.update');
            Route::post('/edit/{id}/image', 'App\Http\Controllers\Methods\RessourcesController@StoreImage')->name('methods.ressource.update.picture');
        });
    
        // Routes for Location
        Route::group(['prefix' => 'location'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\LocationsController@index')->name('methods.location');
            Route::post('/create', 'App\Http\Controllers\Methods\LocationsController@store')->name('methods.location.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\LocationsController@update')->name('methods.location.update');
        });
    
        // Routes for Tool
        Route::group(['prefix' => 'tool'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\ToolsController@index')->name('methods.tool');
            Route::get('/punch-designer', 'App\Http\Controllers\Methods\ToolsController@punchDesigner')->name('methods.tool.punch-designer');
            Route::get('/catalog', 'App\Http\Controllers\Methods\ToolsController@punchDesigner')->name('methods.tool.catalog');
            Route::get('/configurator', 'App\Http\Controllers\Methods\ToolsController@configurator')->name('methods.tool.configurator');
            Route::post('/configurator', 'App\Http\Controllers\Methods\ToolsController@storeConfigured')->name('methods.tool.configurator.store');
            Route::post('/create', 'App\Http\Controllers\Methods\ToolsController@store')->name('methods.tool.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\ToolsController@update')->name('methods.tool.update');
            Route::post('/edit/{id}/image', 'App\Http\Controllers\Methods\ToolsController@StoreImage')->name('methods.tool.update.picture');
            Route::post('/edit/{id}/stock-product', 'App\Http\Controllers\Methods\ToolsController@storeStockProduct')->name('methods.tool.stock-product');
        });

        // Routes for Standard Nomenclature
        Route::group(['prefix' => 'standard-nomenclature'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\StandardNomenclatureController@index')->name('methods.standard.nomenclature');
            Route::post('/create', 'App\Http\Controllers\Methods\StandardNomenclatureController@store')->name('methods.standard.nomenclature.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\StandardNomenclatureController@update')->name('methods.standard.nomenclature.update');
        });

        // Routes for Operation Transition Delays
        Route::group(['prefix' => 'operation-transition-delay'], function () {
            Route::get('/', 'App\Http\Controllers\Methods\OperationTransitionDelayController@index')->name('methods.operation-transition-delay');
            Route::post('/create', 'App\Http\Controllers\Methods\OperationTransitionDelayController@store')->name('methods.operation-transition-delay.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\OperationTransitionDelayController@update')->name('methods.operation-transition-delay.update');
            Route::post('/delete/{id}', 'App\Http\Controllers\Methods\OperationTransitionDelayController@destroy')->name('methods.operation-transition-delay.destroy');
        });

        // Catégories d'affaire (opportunités, devis, commandes)
        Route::group(['prefix' => 'affair-category', 'middleware' => ['permission:methods-menu']], function () {
            Route::get('/', 'App\Http\Controllers\Methods\AffairCategoriesController@index')->name('methods.affair-category');
            Route::post('/create', 'App\Http\Controllers\Methods\AffairCategoriesController@store')->name('methods.affair-category.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\AffairCategoriesController@update')->name('methods.affair-category.update');
        });

        // Motifs de perte (devis et opportunités perdus)
        Route::group(['prefix' => 'loss-reason', 'middleware' => ['permission:methods-menu']], function () {
            Route::get('/', 'App\Http\Controllers\Methods\LossReasonsController@index')->name('methods.loss-reason');
            Route::post('/create', 'App\Http\Controllers\Methods\LossReasonsController@store')->name('methods.loss-reason.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\Methods\LossReasonsController@update')->name('methods.loss-reason.update');
        });
    });

    // osh-menu ne masquait que le menu (risques, incidents, formations).
    Route::group(['prefix' => 'osh', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:osh-menu']], function () {
        Route::group(['prefix' => 'conformities'], function () {
            Route::get('/', 'App\Http\Controllers\OSH\ConformitiesController@index')->name('osh.conformities');
            Route::post('/create', 'App\Http\Controllers\OSH\ConformitiesController@store')->name('osh.conformities.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\OSH\ConformitiesController@update')->name('osh.conformities.update');
        });

        Route::group(['prefix' => 'incidents'], function () {
            Route::get('/', 'App\Http\Controllers\OSH\IncidentsController@index')->name('osh.incidents');
            Route::post('/create', 'App\Http\Controllers\OSH\IncidentsController@store')->name('osh.incidents.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\OSH\IncidentsController@update')->name('osh.incidents.update');
        });

        Route::group(['prefix' => 'risks'], function () {
            Route::get('/', 'App\Http\Controllers\OSH\RisksController@index')->name('osh.risks');
            Route::post('/create', 'App\Http\Controllers\OSH\RisksController@store')->name('osh.risks.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\OSH\RisksController@update')->name('osh.risks.update');
        });

        Route::group(['prefix' => 'trainings'], function () {
            Route::get('/', 'App\Http\Controllers\OSH\TrainingsController@index')->name('osh.training');
            // Versatility matrix - informative only, gates nothing
            Route::get('/skills-matrix', 'App\Http\Controllers\OSH\SkillsMatrixController@index')->name('osh.skills.matrix');
            Route::post('/types', 'App\Http\Controllers\OSH\SkillsMatrixController@storeType')->name('osh.training.type.store');
            Route::post('/types/{id}', 'App\Http\Controllers\OSH\SkillsMatrixController@updateType')->name('osh.training.type.update');
            Route::post('/create', 'App\Http\Controllers\OSH\TrainingsController@store')->name('osh.training.create');
            Route::post('/edit/{id}', 'App\Http\Controllers\OSH\TrainingsController@update')->name('osh.training.update');
        });
    });

    Route::group(['prefix' => 'notifications'], function () {
        Route::get('/get', 'App\Http\Controllers\NotificationsController@getNotificationsData')->middleware(['auth'])->name('notifications.get');
        Route::get('/show', 'App\Http\Controllers\UsersController@profile')->middleware(['auth'])->name('notifications.show');
        Route::post('/show', 'App\Http\Controllers\UsersController@settingNotification')->middleware(['auth'])->name('notifications.setting');
    });

    // These used to sit outside any auth group: an anonymous visitor could
    // render any document PDF by id and send it from the company SMTP.
    Route::middleware(['auth', 'verified', 'has.role', 'check.factory'])->group(function () {
        Route::get('/{type}/{id}/email', 'App\Http\Controllers\EmailController@create')->name('email.create');
        Route::post('/{type}/{id}/email', 'App\Http\Controllers\EmailController@send')->name('email.send');
        Route::get('/{type}/{id}/email/preview.pdf', 'App\Http\Controllers\EmailController@previewPdf')->name('email.preview-pdf');
        // Fichiers partis avec un e-mail, ouverts depuis la fiche du document
        // (hors groupe « Votre société » : lisibles par qui voit le document).
        Route::get('/email-logs/{log}/file/{kind}', [\App\Http\Controllers\Admin\EmailLogsController::class, 'file'])
            ->whereIn('kind', ['pdf', 'attachment'])->name('email-logs.file');
    });

    // Même contrôle qu'un dépôt dans la GED (FileUpload::targets()) ; avant, `auth` seul.
    Route::post('upload-file', 'App\Http\Controllers\FileUpload@fileUpload')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->name('file.store');
    Route::post('upload-photo', 'App\Http\Controllers\FileUpload@photoUpload')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->name('photo.store');

    // Unified document storage — JSON API backing the React FileManager.
    Route::middleware(['auth', 'verified', 'has.role', 'check.factory'])->group(function () {
        Route::prefix('files/json')->group(function () {
            Route::get('/list', [FileApiController::class, 'index'])->name('files.json.list');
            Route::post('/store', [FileApiController::class, 'store'])->name('files.json.store');
            Route::patch('/{file}', [FileApiController::class, 'update'])->name('files.json.update');
            Route::delete('/{file}', [FileApiController::class, 'destroy'])->name('files.json.destroy');
            Route::post('/{file}/thumbnail', [FileApiController::class, 'storeThumbnail'])->name('files.json.thumbnail');
            Route::post('/{file}/replace', [FileApiController::class, 'replace'])->name('files.json.replace');
            Route::get('/{file}/versions', [FileApiController::class, 'versions'])->name('files.json.versions');
            Route::post('/{file}/office-edit', [FileApiController::class, 'officeEdit'])->name('files.json.office-edit');
        });

        Route::get('/files/{file}/thumbnail', [FileApiController::class, 'thumbnail'])->name('files.thumbnail');

        Route::get('/files/{file}/raw', [FileApiController::class, 'raw'])->middleware('audit.access:file,file')->name('files.raw');
        Route::get('/files/{file}/download', [FileApiController::class, 'download'])->middleware('audit.access:file,file')->name('files.download');
        Route::get('/files/{file}/preview', [FileApiController::class, 'preview'])->middleware('audit.access:file,file')->name('files.preview');
        Route::get('/files/{file}/attachments/{index}', [FileApiController::class, 'previewAttachment'])->whereNumber('index')->middleware('audit.access:file,file')->name('files.preview.attachment');
    });

    // Route::view() plutot qu'une closure : une closure n'est pas serialisable,
    // donc elle bloque route:trans:cache pour l'ensemble des 760 routes.
    Route::view('/licence', 'licence')->middleware(['auth'])->name('licence');

    Route::view('/rgpd-policy', 'rgpd-policy')->middleware(['auth'])->name('rgpd.policy');

    Route::view('/iframe-mode', 'iframe-mode')->middleware(['auth'])->name('iframe.mode');

    // Mode d'affichage de l'interface (clair / sombre / pro), persiste en session.
    Route::post('/theme-mode', [\App\Http\Controllers\ThemeModeController::class, 'store'])
        ->middleware(['auth'])->name('theme.mode.store');

    // Apparence de l'interface (habillage AdminLTE 4, couleur primaire), par utilisateur.
    Route::put('/profile/appearance', [\App\Http\Controllers\UiAppearanceController::class, 'update'])
        ->middleware(['auth'])->name('profile.appearance.update');

    // Signature des e-mails envoyés depuis l'ERP, par utilisateur.
    Route::put('/profile/email-signature', [\App\Http\Controllers\EmailSignatureController::class, 'update'])
        ->middleware(['auth'])->name('profile.email-signature.update');

    // Self-service RGPD utilisateur interne (Art. 15 / 17 / 20)
    Route::middleware(['auth'])->prefix('me/rgpd')->name('me.rgpd.')->group(function () {
        Route::get('/',       [\App\Http\Controllers\RgpdSelfServiceController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\RgpdSelfServiceController::class, 'export'])->name('export');
        Route::post('/erase', [\App\Http\Controllers\RgpdSelfServiceController::class, 'eraseRequest'])->name('erase');
    });

    Route::group(['prefix' => 'users'], function () {
        // Annuaire : noms et e-mails professionnels, comptes de l'usine seulement.
        Route::get('/', 'App\Http\Controllers\UsersController@List')->middleware(['auth', 'verified', 'has.role', 'check.factory'])->name('users');
        Route::get('/Profile/{id}', 'App\Http\Controllers\UsersController@profile')->middleware(['auth'])->name('user.profile');
        Route::get('/Profile/Update', 'App\Http\Controllers\UsersController@update')->middleware(['auth'])->name('user.profile.update');

        // JSON API — React UserProfilePage
        Route::prefix('profile/json')->middleware('auth')->group(function () {
            Route::put('/account',                    'App\Http\Controllers\UserProfileApiController@updateAccount')->name('profile.json.account.update');
            Route::put('/information',                'App\Http\Controllers\UserProfileApiController@updateInformation')->name('profile.json.information.update');
            Route::post('/notifications/{id}/read',   'App\Http\Controllers\UserProfileApiController@readNotification')->name('profile.json.notification.read');
            Route::post('/notifications/read-all',    'App\Http\Controllers\UserProfileApiController@readAllNotifications')->name('profile.json.notification.read-all');
            Route::get('/notifications/history',      'App\Http\Controllers\UserProfileApiController@getNotificationHistory')->name('profile.json.notification.history');
            Route::put('/auto-email-reports',         'App\Http\Controllers\UserProfileApiController@saveAutoEmailReports')->name('profile.json.auto-email-reports.save');
        });
    });

    Route::match(
        ['get', 'post'],
        '/navbar/search',
        'App\Http\Controllers\SearchController@showNavbarSearchResults'

    )->middleware(['auth', 'verified', 'has.role', 'check.factory']);
    // Déclarée sans middleware, elle passait avant celle du dessous : la trace d'un
    // numéro de série (opérateurs, mouvements, NC) se lisait sans session.
    Route::get('/production-trace/{serialNumber}', [ProductionTraceController::class, 'show'])
        ->middleware(['auth', 'verified', 'has.role', 'check.factory'])
        ->name('production.trace.show');

    Route::get('/production-trace/{serial}', 'App\Http\Controllers\ProductionTraceController@show')
        ->middleware(['auth', 'verified', 'has.role', 'check.factory'])
        ->name('production.trace');

    // Entrée du menu « Votre société ».
    Route::group(['prefix' => 'energy-consumptions', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:your-company-menu']], function () {
        Route::get('/', [EnergyConsumptionController::class, 'index'])->name('energy-consumptions.index');
        Route::post('/', [EnergyConsumptionController::class, 'store'])->name('energy-consumptions.store');
        Route::get('/{id}', [EnergyConsumptionController::class, 'show'])->name('energy-consumptions.show');
    });


    require __DIR__.'/auth.php';

    Route::get('/home', 'App\Http\Controllers\HomeController@index')->middleware(['auth'])->name('home');

});


    // ─── AUDITS INTERNES ISO 9001 ──────────────────────────────────────────────
    Route::group(['prefix' => 'audit', 'middleware' => ['auth', 'verified', 'has.role', 'check.factory', 'permission:audit-menu']], function () {
        Route::get('/', 'App\Http\Controllers\Audit\AuditController@index')->name('audit.index');

        // Plans
        Route::get('/api/plans',        'App\Http\Controllers\Audit\AuditController@plansIndex')->name('audit.api.plans.index');
        Route::post('/api/plans',       'App\Http\Controllers\Audit\AuditController@plansStore')->name('audit.api.plans.store');
        Route::put('/api/plans/{id}',   'App\Http\Controllers\Audit\AuditController@plansUpdate')->name('audit.api.plans.update');
        Route::delete('/api/plans/{id}','App\Http\Controllers\Audit\AuditController@plansDestroy')->name('audit.api.plans.destroy');

        // Processes
        Route::get('/api/processes',         'App\Http\Controllers\Audit\AuditController@processesIndex')->name('audit.api.processes.index');
        Route::post('/api/processes',        'App\Http\Controllers\Audit\AuditController@processesStore')->name('audit.api.processes.store');
        Route::put('/api/processes/{id}',    'App\Http\Controllers\Audit\AuditController@processesUpdate')->name('audit.api.processes.update');
        Route::delete('/api/processes/{id}', 'App\Http\Controllers\Audit\AuditController@processesDestroy')->name('audit.api.processes.destroy');

        // Schedules
        Route::get('/api/schedules',         'App\Http\Controllers\Audit\AuditController@schedulesIndex')->name('audit.api.schedules.index');
        Route::post('/api/schedules',        'App\Http\Controllers\Audit\AuditController@schedulesStore')->name('audit.api.schedules.store');
        Route::put('/api/schedules/{id}',    'App\Http\Controllers\Audit\AuditController@schedulesUpdate')->name('audit.api.schedules.update');
        Route::delete('/api/schedules/{id}', 'App\Http\Controllers\Audit\AuditController@schedulesDestroy')->name('audit.api.schedules.destroy');

        // Checklists (read-only — seeded from ISO 9001)
        Route::get('/api/checklists', 'App\Http\Controllers\Audit\AuditController@checklistsIndex')->name('audit.api.checklists.index');

        // Executions
        Route::post('/api/executions',           'App\Http\Controllers\Audit\AuditController@executionsStore')->name('audit.api.executions.store');
        Route::get('/api/executions/{id}',       'App\Http\Controllers\Audit\AuditController@executionsShow')->name('audit.api.executions.show');
        Route::put('/api/executions/{id}',       'App\Http\Controllers\Audit\AuditController@executionsUpdate')->name('audit.api.executions.update');
        Route::post('/api/executions/{id}/close','App\Http\Controllers\Audit\AuditController@executionsClose')->name('audit.api.executions.close');

        // Findings
        Route::post('/api/findings',        'App\Http\Controllers\Audit\AuditController@findingsStore')->name('audit.api.findings.store');
        Route::put('/api/findings/{id}',    'App\Http\Controllers\Audit\AuditController@findingsUpdate')->name('audit.api.findings.update');
        Route::delete('/api/findings/{id}', 'App\Http\Controllers\Audit\AuditController@findingsDestroy')->name('audit.api.findings.destroy');

        // Dashboard KPI
        Route::get('/api/dashboard', 'App\Http\Controllers\Audit\AuditController@apiDashboard')->name('audit.api.dashboard');
    });

    Route::prefix('api/spreadsheet/data')->middleware(['auth', 'verified', 'has.role', 'check.factory', 'permission:spreadsheet-menu'])->name('spreadsheet.data.')->group(function () {
        Route::get('/stock/{reference}', [SpreadsheetDataController::class, 'stock'])->name('stock');
        Route::get('/orders', [SpreadsheetDataController::class, 'orders'])->name('orders');
        Route::get('/revenue', [SpreadsheetDataController::class, 'revenue'])->name('revenue');
        Route::get('/production/kpis', [SpreadsheetDataController::class, 'productionKpis'])->name('productionKpis');
        Route::get('/orders/late', [SpreadsheetDataController::class, 'lateOrders'])->name('lateOrders');
        Route::get('/orders/summary', [SpreadsheetDataController::class, 'ordersSummary'])->name('ordersSummary');
        Route::get('/context', [SpreadsheetDataController::class, 'context'])->name('context');
        Route::get('/customers', [SpreadsheetDataController::class, 'customers'])->name('customers');
        Route::get('/products', [SpreadsheetDataController::class, 'products'])->name('products');
    });

/*
|--------------------------------------------------------------------------
| Legacy document URLs
|--------------------------------------------------------------------------
|
| public/file, public/photo, public/drawing, public/stl and public/svg used to
| be served as static assets, without any authentication. wem:files:import
| moves their content under storage/app/private/legacy and these routes take
| over the very same URLs — deliberately registered outside the locale group,
| because the links already in the database and in the React components carry
| no locale prefix.
|
| They are declared last so they can never shadow a real route.
|
*/
Route::middleware(['auth', 'verified', 'has.role', 'check.factory'])->group(function () {
    Route::get('/images/products/{filename}', fn (string $filename) => app(LegacyFileController::class)->serve('images/products', $filename))
        ->where('filename', '[A-Za-z0-9._-]+')
        ->name('files.legacy.product-picture');

    Route::get('/{folder}/{filename}', [LegacyFileController::class, 'serve'])
        ->where('folder', implode('|', array_filter((array) config('files.legacy_folders', []), fn ($folder) => ! str_contains($folder, '/'))))
        ->where('filename', '[A-Za-z0-9._-]+')
        ->name('files.legacy');
});

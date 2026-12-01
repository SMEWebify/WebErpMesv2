<?php

namespace Database\Seeders\Demo;

use App\Events\OrderLineUpdated;
use App\Events\PurchaseReceiptCreated;
use App\Models\Admin\Factory;
use App\Models\DocumentCodeTemplate;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Accounting\AccountingAllocation;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingVat;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Products\Products;
use App\Models\Products\StockLocation;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\Products\Stocks;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseInvoiceLines;
use App\Models\Purchases\PurchaseLines;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseReceiptLines;
use App\Models\Purchases\Purchases;
use App\Models\User;
use App\Models\Workflow\AffairCategory;
use App\Models\Workflow\DeliveryLines;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\InvoicePayment;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Leads;
use App\Models\Workflow\LossReason;
use App\Models\Workflow\Opportunities;
use App\Models\Workflow\OpportunitiesActivitiesLogs;
use App\Models\Workflow\OpportunitiesEventsLogs;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLineDetails;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use App\Services\AccountingEntryService;
use App\Services\DeliveryLineService;
use App\Services\DeliveryService;
use App\Services\DocumentCodeGenerator;
use App\Services\InvoiceLineService;
use App\Services\InvoiceService;
use App\Services\Quotes\QuoteLineToOrderLineConverter;
use App\Services\Stock\ReceiptStockEntry;
use App\Services\StockService;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Base de démonstration d'un distributeur d'outillage pour la tôlerie (négoce pur :
 * devis → commande → achat fournisseur → réception → BL → facture → règlement).
 *
 * Réservée à une base dont le nom contient « demo » : toutes les données métier y sont
 * effacées, les réglages (droits, TVA, conditions, numérotation, modèles, réglages des
 * intégrations…) sont gardés. Identité, utilisateurs et tiers viennent d'un profil JSON
 * (`DEMO_PROFILE`, sinon `storage/app/private/demo/distributor.json`) ; un exemple
 * fictif est fourni à côté de ce fichier.
 *
 * L'historique est rejoué jour par jour (`Carbon::setTestNow`) à travers les services de
 * l'application : numéros, dates, statuts, stock (CUMP) et écritures comptables sont ceux
 * qu'aurait produits un usage réel.
 *
 *   DB_DATABASE=wem_demo php artisan db:seed --class="Database\Seeders\Demo\DistributorDemoSeeder"
 */
class DistributorDemoSeeder extends Seeder
{
    /** Premier jour de l'historique (stock initial reçu juste avant). */
    private const START = '2026-06-01';

    /** Tables de réglage conservées (en plus des tables `*_settings`). */
    private const KEEP = [
        'migrations', 'permissions', 'roles', 'role_has_permissions', 'model_has_roles', 'model_has_permissions',
        'users', 'factory', 'accounting_allocations', 'accounting_deliveries', 'accounting_payment_conditions',
        'accounting_payment_methods', 'accounting_vats', 'accounting_vat_purchase_rules', 'accounting_vat_sales_rules',
        'vat_natures', 'vat_regimes', 'ai_settings', 'document_code_templates', 'email_templates',
        'invoice_reminder_levels', 'loss_reasons', 'methods_units', 'methods_sections', 'statuses',
        'work_shift_patterns', 'work_shift_slots', 'user_expense_categories', 'leave_types', 'custom_fields',
        'integration_endpoints', 'external_configurators', 'purchase_quality_clauses',
        'purchase_quality_clause_rules', 'user_auto_email_reports', 'audit_processes', 'audit_checklists',
        'audit_checklist_items', 'banks', 'estimated_budgets',
    ];

    private array $profile;
    private string $profilePath = '';
    private Carbon $today;
    private DocumentCodeGenerator $codes;

    /** @var array<string, User> */
    private array $users = [];
    /** @var array<string, Products> */
    private array $products = [];
    /** @var array<string, array> définitions du catalogue, par code */
    private array $catalogue = [];
    /** @var array<int, StockLocationProducts> par id d'article */
    private array $stockLines = [];
    /** @var array<int, array{company: Companies, contact: CompaniesContacts, address: CompaniesAddresses, weight: int, discount: float, condition: int}> */
    private array $customers = [];
    /** @var array<int, array> */
    private array $prospects = [];
    /** @var array<string, array{company: Companies, contact: CompaniesContacts, address: CompaniesAddresses, vat: int}> */
    private array $suppliers = [];
    /** @var array<string, int> */
    private array $vatIds = [];
    /** @var array<string, int> */
    private array $categories = [];

    /** @var array<string, list<Closure>> événements par jour (Y-m-d) */
    private array $agenda = [];
    private ?string $currentDay = null;
    private int $minuteOfDay = 0;

    public function run(): void
    {
        $this->guardDatabase();
        $this->configureRuntime();
        mt_srand(20261201);

        $this->profile = $this->loadProfile();
        $this->today   = Carbon::parse('2026-12-01');
        $this->codes   = app(DocumentCodeGenerator::class);

        $this->command?->info('Purge des données métier…');
        $this->purge();

        Carbon::setTestNow(Carbon::parse('2026-05-25 09:00'));
        $this->identity();
        $this->referentials();
        $this->catalogue();
        $this->companies();

        $this->command?->info('Stock initial…');
        $this->initialStock();

        $this->command?->info('Historique commercial…');
        $this->planSales();
        $this->planCrm();
        $this->planReplenishment();
        $this->runAgenda();

        Carbon::setTestNow();
        DB::table('notifications')->truncate();
        DB::table('jobs')->truncate();

        $this->command?->info(sprintf(
            'Terminé : %d devis, %d commandes, %d BL, %d factures, %d achats.',
            Quotes::count(), Orders::count(), Deliverys::count(), Invoices::count(), Purchases::count()
        ));
    }

    // ------------------------------------------------------------------ préparation

    private function guardDatabase(): void
    {
        $name = DB::connection()->getDatabaseName();
        if (! str_contains(strtolower((string) $name), 'demo')) {
            throw new RuntimeException("Base « {$name} » refusée : ce seeder efface toutes les données métier, il ne tourne que sur une base dont le nom contient « demo ».");
        }
    }

    private function configureRuntime(): void
    {
        config([
            'queue.default'         => 'sync',
            'broadcasting.default'  => 'null',
            'mail.default'          => 'array',
            'pulse.enabled'         => false,
            'telescope.enabled'     => false,
            'audit.log_reads'       => false,
            'services.n2p.enabled'  => false,
        ]);
    }

    private function loadProfile(): array
    {
        $path = $this->profilePath = env('DEMO_PROFILE') ?: storage_path('app/private/demo/distributor.json');
        if (! is_file($path)) {
            throw new RuntimeException("Profil de démo introuvable : {$path} (modèle : database/seeders/Demo/distributor.example.json).");
        }

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    private function purge(): void
    {
        $database = DB::connection()->getDatabaseName();
        $tables = collect(DB::select('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ? AND table_type = ?', [$database, 'BASE TABLE']))
            ->pluck('t')
            ->reject(fn ($t) => in_array($t, self::KEEP, true) || str_ends_with($t, '_settings'));

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($tables as $table) {
            DB::table($table)->truncate();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function identity(): void
    {
        $factory = Factory::first();
        $factory->fill($this->profile['factory']);
        // Logo posé à côté du profil : copié comme le ferait l'écran Votre société.
        $logo = isset($this->profile['logo']) ? dirname($this->profilePath) . DIRECTORY_SEPARATOR . $this->profile['logo'] : null;
        if ($logo && is_file($logo)) {
            $filename = 'logo_demo_' . basename($logo);
            @mkdir(public_path('images/factory'), 0775, true);
            copy($logo, public_path('images/factory/' . $filename));
            $factory->picture = $filename;
            Cache::forget('branding_factory_logo');
        }
        $factory->save();

        $roleIds = DB::table('roles')->pluck('id', 'name');
        foreach ($this->profile['users'] as $key => $data) {
            $user = User::withTrashed()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'name'      => $data['name'],
                    'job_title' => $data['job_title'] ?? null,
                    'password'  => Hash::make($this->profile['password']),
                    'statu'     => 1,
                    'email_verified_at' => now(),
                    'deleted_at' => null,
                ]
            );
            if (isset($roleIds['Admin'])) {
                $user->syncRoles(['Admin']);
            }
            $this->users[$key] = $user;
        }
        Auth::setUser($this->users['adv']);

        // Numérotation des documents sans modèle réglé (sinon « QUOTE-1 »).
        foreach (['quote' => 'DEV{yy}{mm}-{id(4)}', 'purchase-invoice' => 'FF-{id(5)}'] as $type => $template) {
            DocumentCodeTemplate::firstOrCreate(['document_type' => $type], ['template' => $template, 'reset_period' => 'none', 'yearly_reset_month' => 1, 'yearly_reset_day' => 1, 'id_padding' => 0]);
        }

        $this->vatIds = AccountingVat::pluck('id', 'label')->all();

        // Un négoce achète pour son stock (ligne d'achat sans tâche = imputation 5) : sans
        // imputation de ce type, la facture fournisseur ne passerait aucune écriture.
        foreach (['TVA20' => ['607100', '445660', 'Achats de marchandises (20 %)'], 'TVA0' => ['607200', '445660', 'Achats de marchandises importées']] as $vat => [$account, $vatAccount, $label]) {
            if (isset($this->vatIds[$vat]) && ! AccountingAllocation::where('type_imputation', 5)->where('accounting_vats_id', $this->vatIds[$vat])->exists()) {
                AccountingAllocation::create([
                    'account' => $account, 'label' => $label, 'accounting_vats_id' => $this->vatIds[$vat],
                    'vat_account' => $vatAccount, 'code_account' => '607', 'type_imputation' => 5,
                ]);
            }
        }
    }

    private function referentials(): void
    {
        $services = [
            'OPLI' => ['Outillage presse plieuse', '#2E86C1'],
            'OPOI' => ['Outillage poinçonnage', '#CA6F1E'],
            'ACC'  => ['Stockage et accessoires', '#7D3C98'],
            'LOG'  => ['Logiciels', '#17A589'],
            'MACH' => ['Machines', '#B03A2E'],
            'PREST' => ['Prestations', '#566573'],
        ];
        $ordre = 1;
        foreach ($services as $code => [$label, $color]) {
            $service = MethodsServices::create([
                'code' => $code, 'ordre' => $ordre++, 'label' => $label, 'type' => 6,
                'hourly_rate' => 0, 'margin' => 35, 'color' => $color,
            ]);
            MethodsFamilies::create(['code' => $code, 'label' => $label, 'methods_services_id' => $service->id]);
        }

        $categories = [
            'OPLI' => 'Outillage de pliage', 'OPOI' => 'Outillage de poinçonnage',
            'STOCK' => 'Stockage et rangement', 'LOG' => 'Logiciel', 'MACH' => 'Machine',
        ];
        $ordre = 1;
        foreach ($categories as $code => $label) {
            $this->categories[$code] = AffairCategory::create(['code' => $code, 'label' => $label, 'ordre' => $ordre++, 'active' => 1])->id;
        }

        $stock = Stocks::create(['code' => 'MAG-NIV', 'label' => 'Magasin Nivolas-Vermelle', 'user_id' => $this->users['adv']->id]);
        foreach (['PLI' => 'Rayonnage outillage pliage', 'POI' => 'Rayonnage outillage poinçonnage', 'ACC' => 'Zone accessoires et grands colis'] as $code => $label) {
            StockLocation::create(['code' => $code, 'label' => $label, 'stocks_id' => $stock->id, 'user_id' => $this->users['adv']->id]);
        }
    }

    /**
     * Catalogue : [code, désignation, famille, prix d'achat, prix de vente, fournisseur,
     * délai fournisseur (jours ouvrés), stocké, mini, maxi, poids de tirage].
     */
    private function catalogue(): void
    {
        $rows = [
            // Presse plieuse — style européen (Promecam)
            ['PEU-88-R08-835', 'Poinçon style européen 88° R0,8 H67 L835 segmenté', 'OPLI', 312, 468, 'tooling', 10, true, 4, 12, 9],
            ['PEU-88-R08-515', 'Poinçon style européen 88° R0,8 H67 L515', 'OPLI', 206, 309, 'tooling', 10, true, 3, 8, 6],
            ['PEU-30-R08-835', 'Poinçon col de cygne 30° R0,8 H95 L835', 'OPLI', 418, 627, 'tooling', 10, true, 2, 6, 6],
            ['PEU-28-R1-835', 'Poinçon fin 28° R1 H105 L835', 'OPLI', 364, 546, 'tooling', 10, true, 2, 6, 4],
            ['PEU-88-R3-835', 'Poinçon droit 88° R3 H100 L835', 'OPLI', 335, 503, 'tooling', 10, true, 2, 5, 3],
            ['MEU-1V08-88-835', 'Matrice 1V8 88° H60 L835 segmentée', 'OPLI', 182, 273, 'tooling', 10, true, 4, 10, 8],
            ['MEU-1V12-88-835', 'Matrice 1V12 88° H60 L835 segmentée', 'OPLI', 196, 294, 'tooling', 10, true, 4, 10, 8],
            ['MEU-1V16-88-835', 'Matrice 1V16 88° H60 L835 segmentée', 'OPLI', 212, 318, 'tooling', 10, true, 3, 8, 6],
            ['MEU-1V24-85-835', 'Matrice 1V24 85° H60 L835', 'OPLI', 238, 357, 'tooling', 10, true, 2, 6, 4],
            ['MEU-2V12-16-835', 'Matrice 2V 12/16 88° L835', 'OPLI', 258, 387, 'tooling', 10, true, 2, 6, 5],
            ['MEU-4V-60-835', 'Matrice multi-V bloc 60 (V6-10-16-35) L835', 'OPLI', 384, 576, 'tooling', 10, true, 1, 4, 3],
            ['MEU-ECRAS-835', "Matrice d'écrasement (rabattage) L835", 'OPLI', 824, 1236, 'tooling', 15, false, 0, 0, 2],
            ['OZ-3-835', 'Outil à Z (offset) hauteur 3 mm L835', 'OPLI', 692, 1038, 'tooling', 15, false, 0, 0, 2],
            ['KIT-SEG-835', 'Kit de segments 835 mm (10-15-20-40-50-100-200-400)', 'OPLI', 548, 822, 'tooling', 10, true, 1, 4, 4],
            ['ADA-AM-EU', 'Intermédiaire adaptateur Amada vers style européen', 'OPLI', 128, 192, 'tooling', 10, true, 2, 8, 3],
            ['SER-HYD-835', 'Serrage hydraulique rapide porte-poinçon L835', 'OPLI', 952, 1428, 'tooling', 20, false, 0, 0, 2],
            // Poinçonnage — style Trumpf et tourelle épaisse
            ['PTR-RD10', 'Poinçon rond Ø10 style Trumpf taille 1', 'OPOI', 68, 104, 'tooling', 8, true, 6, 20, 9],
            ['PTR-RD20', 'Poinçon rond Ø20 style Trumpf taille 1', 'OPOI', 78, 119, 'tooling', 8, true, 4, 15, 7],
            ['PTR-OB10X40', 'Poinçon oblong 10×40 style Trumpf', 'OPOI', 146, 222, 'tooling', 8, true, 2, 8, 5],
            ['PTR-CA20', 'Poinçon carré 20 style Trumpf', 'OPOI', 121, 184, 'tooling', 8, true, 2, 8, 5],
            ['MTR-RD10-02', 'Matrice ronde Ø10,2 style Trumpf (jeu 0,2)', 'OPOI', 54, 82, 'tooling', 8, true, 6, 20, 8],
            ['MTR-RD20-03', 'Matrice ronde Ø20,3 style Trumpf (jeu 0,3)', 'OPOI', 61, 93, 'tooling', 8, true, 4, 15, 6],
            ['DTR-T1', 'Dévêtisseur taille 1 style Trumpf', 'OPOI', 37, 57, 'tooling', 8, true, 6, 20, 7],
            ['PTT-B-RD25', 'Poinçon station B Ø25 tourelle épaisse', 'OPOI', 94, 143, 'tooling', 8, true, 3, 10, 5],
            ['MTT-B-RD25', 'Matrice station B Ø25,3 tourelle épaisse', 'OPOI', 69, 105, 'tooling', 8, true, 3, 10, 5],
            ['OF-PERSI-75', 'Outil de formage persiennes 75×6 mm', 'OPOI', 1452, 2178, 'tooling', 20, false, 0, 0, 2],
            ['OF-ROLL-EBAV', "Outil à molette d'ébavurage (roller)", 'OPOI', 1886, 2829, 'tooling', 20, false, 0, 0, 2],
            ['OF-TARAUD-M6', 'Outil de taraudage M6 pour poinçonneuse', 'OPOI', 1318, 1977, 'tooling', 20, false, 0, 0, 1],
            ['AFF-MEULE-CBN', "Meule CBN d'affûtage des poinçons", 'OPOI', 212, 318, 'tooling', 10, true, 1, 4, 3],
            // Stockage et accessoires
            ['ARM-PLI-8T', 'Armoire de stockage outillage pliage 8 tiroirs', 'ACC', 1648, 2472, 'storage', 15, false, 0, 0, 3],
            ['CHA-PLI', 'Chariot porte-outils de pliage 2 faces', 'ACC', 886, 1329, 'storage', 12, false, 0, 0, 3],
            ['RACK-POI-60', 'Rack de rangement poinçonnage 60 stations', 'ACC', 718, 1077, 'storage', 12, true, 1, 3, 3],
            ['GRA-OUT-400', 'Graisse de protection outillage 400 g', 'ACC', 9.2, 15.5, 'tooling', 8, true, 20, 60, 6],
            ['RAP-DIGIT', "Rapporteur d'angle digital 300 mm", 'ACC', 84, 132, 'tooling', 8, true, 3, 10, 4],
            // Logiciel et machine
            ['LOG-JC-EXPERT', 'Licence JETCAM Expert (imbrication et CFAO poinçonnage)', 'LOG', 6150, 8900, 'software', 5, false, 0, 0, 1],
            ['LOG-JC-MAINT', 'Contrat de maintenance annuel JETCAM Expert', 'LOG', 940, 1450, 'software', 3, false, 0, 0, 1],
            ['MAC-EBAV-1000', 'Ébavureuse à bande largeur 1000 mm', 'MACH', 18450, 24900, 'machine', 30, false, 0, 0, 1],
        ];

        $services = MethodsServices::pluck('id', 'code');
        $families = MethodsFamilies::pluck('id', 'code');
        $unit     = MethodsUnits::where('code', 'UNIT')->value('id') ?? MethodsUnits::value('id');
        $locations = StockLocation::pluck('id', 'code');

        foreach ($rows as [$code, $label, $family, $buy, $sell, $supplier, $lead, $stocked, $mini, $maxi, $weight]) {
            $product = Products::create([
                'code' => $code, 'label' => $label,
                'methods_services_id' => $services[$family], 'methods_families_id' => $families[$family],
                'purchased' => 1, 'purchased_price' => $buy, 'sold' => 1, 'selling_price' => $sell,
                'methods_units_id' => $unit, 'tracability_type' => 1,
            ]);
            $this->products[$code] = $product;
            // Stock dimensionné pour servir l'essentiel des commandes du stock.
            $mini = (int) ceil($mini * 4);
            $maxi = (int) ceil($maxi * 5);
            $this->catalogue[$code] = compact('code', 'label', 'family', 'buy', 'sell', 'supplier', 'lead', 'stocked', 'mini', 'maxi', 'weight');

            // Tout article physique a sa ligne de stock (un article spécial y transite
            // entre la réception et le BL) ; le logiciel n'en a pas.
            if ($family !== 'LOG') {
                $location = match ($family) { 'OPLI' => 'PLI', 'OPOI' => 'POI', default => 'ACC' };
                $this->stockLines[$product->id] = StockLocationProducts::create([
                    'code' => 'STK-' . $code, 'user_id' => $this->users['adv']->id,
                    'stock_locations_id' => $locations[$location], 'products_id' => $product->id,
                    'mini_qty' => $mini, 'addressing' => $location . '-' . str_pad((string) mt_rand(1, 40), 2, '0', STR_PAD_LEFT),
                ]);
            }
        }
        $this->unitId = $unit;
    }

    private ?int $unitId = null;

    private function companies(): void
    {
        $conditions = AccountingPaymentConditions::pluck('id', 'code');
        $default    = AccountingPaymentConditions::where('default', 1)->value('id') ?? $conditions->first();

        foreach ($this->profile['customers'] as $data) {
            [$company, $contacts, $address] = $this->createCompany($data, customer: true, condition: $conditions[$data['condition'] ?? ''] ?? $default);
            $this->customers[] = [
                'company' => $company, 'contact' => $contacts[0], 'contacts' => $contacts, 'address' => $address,
                'weight' => (int) ($data['weight'] ?? 5), 'discount' => (float) ($data['discount'] ?? 0),
                'condition' => $company->accounting_payment_conditions_id,
            ];
        }

        foreach ($this->profile['prospects'] ?? [] as $data) {
            [$company, $contacts, $address] = $this->createCompany($data, customer: true, condition: $default, prospect: true);
            $this->prospects[] = [
                'company' => $company, 'contact' => $contacts[0], 'contacts' => $contacts, 'address' => $address,
                'weight' => 1, 'discount' => 0.0, 'condition' => $default, 'source' => $data['source'] ?? 'Site web',
            ];
        }

        foreach ($this->profile['suppliers'] as $key => $data) {
            $data['contacts'] = [$data['contact']];
            [$company, $contacts, $address] = $this->createCompany($data, customer: false, condition: $conditions[$data['condition'] ?? ''] ?? $default);
            $this->suppliers[$key] = [
                'company' => $company, 'contact' => $contacts[0], 'address' => $address,
                'vat' => $this->vatIds[$data['vat'] ?? 'TVA20'] ?? AccountingVat::getDefault()->id,
            ];
        }
    }

    private function createCompany(array $data, bool $customer, int $condition, bool $prospect = false): array
    {
        $company = Companies::create([
            'uuid' => (string) Str::uuid(), 'code' => $data['code'], 'label' => $data['label'],
            'client_type' => 1, 'website' => null,
            'statu_customer' => $customer ? ($prospect ? 3 : 2) : 1,
            'statu_supplier' => $customer ? 1 : 2,
            'discount' => $data['discount'] ?? 0,
            'accounting_payment_conditions_id' => $condition,
            'accounting_payment_methods_id' => 1,
            'user_id' => $this->users['sales']->id,
            'active' => 1,
            'created_at' => Carbon::parse('2026-05-04 10:00'),
        ]);

        $address = CompaniesAddresses::create([
            'companies_id' => $company->id, 'ordre' => 1, 'label' => 'Siège',
            'adress' => $data['address'], 'zipcode' => $data['zipcode'], 'city' => $data['city'],
            'country' => $data['country'] ?? 'France', 'default' => 1,
        ]);

        $contacts = [];
        foreach ($data['contacts'] as $i => [$civility, $first, $last, $function]) {
            $contacts[] = CompaniesContacts::create([
                'companies_id' => $company->id, 'ordre' => $i + 1, 'civility' => $civility,
                'first_name' => $first, 'name' => $last, 'function' => $function,
                'number' => sprintf('0%d %02d %02d %02d %02d', mt_rand(1, 5), mt_rand(10, 99), mt_rand(10, 99), mt_rand(10, 99), mt_rand(10, 99)),
                'mail' => Str::slug($first, '.') . '.' . Str::slug($last, '.') . '@example.fr',
                'default' => $i === 0 ? 1 : 0,
            ]);
        }

        return [$company, $contacts, $address];
    }

    // ------------------------------------------------------------------ stock initial

    private function initialStock(): void
    {
        $this->at('2026-05-26 10:00', $this->users['adv']);

        $byPurchase = [];
        foreach ($this->catalogue as $code => $item) {
            if ($item['stocked']) {
                $byPurchase[$item['supplier']][] = [$code, $item['maxi']];
            }
        }

        foreach ($byPurchase as $supplier => $lines) {
            $purchase = $this->createPurchase($supplier, $lines, 'Constitution du stock de rentrée', null);
            $this->at('2026-05-29 14:00', $this->users['adv']);
            $this->receivePurchase($purchase, 1.0);
            $this->at('2026-05-26 10:30', $this->users['adv']);
        }
    }

    // ------------------------------------------------------------------ agenda

    private function schedule(Carbon|string $day, Closure $event): void
    {
        $day = Carbon::parse($day)->startOfDay();
        // Jamais avant le début de l'historique ni avant le jour en cours de rejeu.
        $floor = Carbon::parse($this->currentDay ?? self::START);
        if ($day->lt($floor)) {
            $day = $floor;
        }
        while ($day->isWeekend()) {
            $day->addDay();
        }
        $this->agenda[$day->toDateString()][] = $event;
    }

    private function runAgenda(): void
    {
        $day = Carbon::parse(self::START);
        while ($day->lte($this->today)) {
            $key = $day->toDateString();
            $this->currentDay = $key;
            $this->minuteOfDay = 8 * 60 + mt_rand(0, 40);
            // Un événement peut en ajouter d'autres le même jour : on relit la liste.
            for ($i = 0; $i < count($this->agenda[$key] ?? []); $i++) {
                $this->tick();
                ($this->agenda[$key][$i])();
            }
            unset($this->agenda[$key]);
            $day->addDay();
        }
    }

    /** Avance l'horloge de la journée en cours (heures ouvrées). */
    private function tick(?User $user = null): void
    {
        $this->minuteOfDay = min($this->minuteOfDay + mt_rand(4, 25), 18 * 60 + 30);
        Carbon::setTestNow(Carbon::parse($this->currentDay)->addMinutes($this->minuteOfDay));
        if ($user) {
            Auth::setUser($user);
        }
    }

    private function at(string $datetime, User $user): void
    {
        Carbon::setTestNow(Carbon::parse($datetime));
        Auth::setUser($user);
    }

    private function isPast(Carbon $day): bool
    {
        return $day->lte($this->today);
    }

    private function businessDays(Carbon $from, int $days): Carbon
    {
        return $from->copy()->addWeekdays($days);
    }

    // ------------------------------------------------------------------ ventes

    /** Modèles de besoin client : [catégorie, poids, lignes [code, qté min, qté max]]. */
    private function needs(): array
    {
        return [
            ['OPLI', 22, [['PEU-88-R08-835', 1, 4], ['MEU-1V12-88-835', 1, 3], ['MEU-1V16-88-835', 0, 2], ['KIT-SEG-835', 0, 1]]],
            ['OPLI', 14, [['PEU-30-R08-835', 1, 2], ['PEU-28-R1-835', 0, 2], ['MEU-1V08-88-835', 1, 3]]],
            ['OPLI', 10, [['PEU-88-R08-515', 2, 6], ['MEU-2V12-16-835', 1, 3], ['ADA-AM-EU', 0, 4]]],
            ['OPLI', 6, [['MEU-4V-60-835', 1, 2], ['PEU-88-R3-835', 1, 2], ['MEU-1V24-85-835', 1, 2]]],
            ['OPLI', 5, [['MEU-ECRAS-835', 1, 1], ['PEU-30-R08-835', 1, 1]]],
            ['OPLI', 4, [['OZ-3-835', 1, 2]]],
            ['OPLI', 3, [['SER-HYD-835', 1, 2], ['KIT-SEG-835', 1, 2]]],
            ['OPOI', 20, [['PTR-RD10', 2, 8], ['MTR-RD10-02', 2, 8], ['DTR-T1', 1, 6]]],
            ['OPOI', 12, [['PTR-RD20', 1, 5], ['MTR-RD20-03', 1, 5], ['PTR-OB10X40', 0, 3], ['PTR-CA20', 0, 3]]],
            ['OPOI', 9, [['PTT-B-RD25', 2, 6], ['MTT-B-RD25', 2, 6]]],
            ['OPOI', 4, [['OF-PERSI-75', 1, 1]]],
            ['OPOI', 3, [['OF-ROLL-EBAV', 1, 1]]],
            ['OPOI', 3, [['OF-TARAUD-M6', 1, 1]]],
            ['OPOI', 4, [['AFF-MEULE-CBN', 1, 2]]],
            ['STOCK', 8, [['GRA-OUT-400', 6, 24], ['RAP-DIGIT', 0, 3]]],
            ['STOCK', 4, [['ARM-PLI-8T', 1, 2], ['CHA-PLI', 0, 1]]],
            ['STOCK', 3, [['RACK-POI-60', 1, 2]]],
            ['LOG', 2, [['LOG-JC-MAINT', 1, 1]]],
        ];
    }

    private function planSales(): void
    {
        $start = Carbon::parse(self::START);
        $days  = $start->diffInDays($this->today);

        // ~7 devis par semaine, un peu plus à la rentrée et en novembre.
        for ($d = 0; $d < $days; $d++) {
            $day = $start->copy()->addDays($d);
            if ($day->isWeekend() || ($day->month === 8 && $day->day >= 3 && $day->day <= 21)) {
                continue; // fermeture estivale
            }
            $count = mt_rand(1, 100) <= 45 ? 1 : (mt_rand(1, 100) <= 70 ? 2 : 3);
            if (in_array($day->month, [9, 10, 11], true) && mt_rand(0, 100) < 25) {
                $count++;
            }
            for ($i = 0; $i < $count; $i++) {
                $this->schedule($day, fn () => $this->createQuoteAffair());
            }
        }

        // Commandes directes (réassort par téléphone, sans devis).
        for ($d = 0; $d < $days; $d += mt_rand(3, 6)) {
            $day = $start->copy()->addDays($d);
            $this->schedule($day, fn () => $this->createDirectOrder());
        }

        // Grosses affaires suivies en opportunité : licences, machine, mobilier.
        $big = [
            ['2026-06-15', 'LOG', [['LOG-JC-EXPERT', 1, 1], ['LOG-JC-MAINT', 1, 1]], 'win', 'Logiciel d\'imbrication JETCAM'],
            ['2026-07-02', 'MACH', [['MAC-EBAV-1000', 1, 1]], 'win', 'Ébavureuse pour l\'atelier poinçonnage'],
            ['2026-07-20', 'STOCK', [['ARM-PLI-8T', 3, 3], ['CHA-PLI', 2, 2]], 'win', 'Rangement de l\'outillage de pliage'],
            ['2026-09-08', 'LOG', [['LOG-JC-EXPERT', 2, 2], ['LOG-JC-MAINT', 2, 2]], 'lost', 'Deux postes de CFAO poinçonnage'],
            ['2026-09-22', 'OPLI', [['PEU-88-R08-835', 8, 8], ['MEU-1V12-88-835', 6, 6], ['MEU-1V16-88-835', 6, 6], ['SER-HYD-835', 2, 2]], 'win', 'Équipement de la nouvelle presse plieuse'],
            ['2026-10-06', 'MACH', [['MAC-EBAV-1000', 1, 1]], 'lost', 'Remplacement de l\'ébavureuse'],
            ['2026-10-19', 'OPOI', [['OF-PERSI-75', 1, 1], ['OF-ROLL-EBAV', 1, 1], ['OF-TARAUD-M6', 2, 2]], 'win', 'Outils spéciaux pour la poinçonneuse'],
            ['2026-11-05', 'STOCK', [['ARM-PLI-8T', 2, 2], ['RACK-POI-60', 2, 2]], 'sent', 'Réaménagement du magasin outillage'],
            ['2026-11-16', 'LOG', [['LOG-JC-EXPERT', 1, 1]], 'sent', 'Licence JETCAM pour le bureau des méthodes'],
            ['2026-11-24', 'OPLI', [['PEU-30-R08-835', 4, 4], ['MEU-ECRAS-835', 2, 2], ['OZ-3-835', 2, 2]], 'open', 'Outillage spécial pour pièces de carrosserie'],
        ];
        foreach ($big as $i => [$date, $category, $lines, $outcome, $label]) {
            $this->schedule(Carbon::parse($date)->subDays(mt_rand(15, 30)), fn () => $this->createOpportunityAffair($date, $category, $lines, $outcome, $label, $i));
        }
    }

    private function pickCustomer(): array
    {
        $total = array_sum(array_column($this->customers, 'weight'));
        $draw  = mt_rand(1, $total);
        foreach ($this->customers as $customer) {
            $draw -= $customer['weight'];
            if ($draw <= 0) {
                return $customer;
            }
        }

        return $this->customers[0];
    }

    private function pickNeed(): array
    {
        $needs = $this->needs();
        $draw  = mt_rand(1, array_sum(array_column($needs, 1)));
        foreach ($needs as $need) {
            $draw -= $need[1];
            if ($draw <= 0) {
                return $need;
            }
        }

        return $needs[0];
    }

    private function createQuoteAffair(): void
    {
        $customer = mt_rand(0, 100) < 7 && $this->prospects ? $this->prospects[array_rand($this->prospects)] : $this->pickCustomer();
        [$category, , $lines] = $this->pickNeed();
        $user = mt_rand(0, 100) < 70 ? $this->users['adv'] : $this->users['sales'];

        $quote = $this->createQuote($customer, $category, $lines, $user, null, $this->labelFor($category));
        $outcome = $this->drawOutcome($quote);
        // Un prospect ne signe pas sur un devis ponctuel : il reste prospect.
        if (isset($customer['source']) && $outcome === 'win') {
            $outcome = 'sent';
        }
        $this->planQuoteOutcome($quote, $customer, $user, $outcome);
    }

    private function labelFor(string $category): string
    {
        $labels = [
            'OPLI'  => ['Outillage presse plieuse', 'Renouvellement outillage de pliage', 'Poinçons et matrices de pliage', 'Complément outillage plieuse'],
            'OPOI'  => ['Outillage poinçonnage', 'Réassort poinçons et matrices', 'Outils de poinçonnage station B', 'Outillage poinçonneuse'],
            'STOCK' => ['Consommables et accessoires', 'Stockage outillage', 'Accessoires atelier'],
            'LOG'   => ['Maintenance logiciel', 'Logiciel CFAO'],
            'MACH'  => ['Machine'],
        ];

        return $labels[$category][array_rand($labels[$category])];
    }

    private function drawOutcome(Quotes $quote): string
    {
        $age = Carbon::parse($quote->created_at)->diffInDays($this->today);
        $r = mt_rand(1, 100);
        if ($age > 40) {
            return match (true) { $r <= 60 => 'win', $r <= 83 => 'lost', $r <= 90 => 'closed', default => 'sent' };
        }
        if ($age > 10) {
            return match (true) { $r <= 50 => 'win', $r <= 62 => 'lost', default => 'sent' };
        }

        return match (true) { $r <= 15 => 'win', $r <= 45 => 'open', default => 'sent' };
    }

    private function createQuote(array $customer, string $category, array $lines, User $user, ?int $opportunityId, string $label): Quotes
    {
        $this->tick($user);
        $factory = Factory::first();

        $quote = Quotes::create([
            'uuid' => (string) Str::uuid(),
            'code' => $this->codes->generateDocumentCode('quote'),
            'label' => $label,
            'customer_reference' => mt_rand(0, 100) < 55 ? 'DA-' . mt_rand(2600, 2999) : null,
            'companies_id' => $customer['company']->id,
            'companies_contacts_id' => $customer['contacts'][array_rand($customer['contacts'])]->id,
            'companies_addresses_id' => $customer['address']->id,
            'validity_date' => now()->addDays((int) ($factory->add_day_validity_quote ?: 30))->toDateString(),
            'statu' => 1,
            'user_id' => $user->id,
            'opportunities_id' => $opportunityId,
            'accounting_payment_conditions_id' => $customer['condition'],
            'accounting_payment_methods_id' => 1,
            'accounting_deliveries_id' => 2,
            'affair_category_id' => $this->categories[$category] ?? null,
        ]);

        $ordre = 10;
        foreach ($lines as [$code, $min, $max]) {
            $qty = mt_rand($min, $max);
            if ($opportunityId === null && $qty > 0 && $this->catalogue[$code]['sell'] < 1500) {
                $qty = (int) ceil($qty * (mt_rand(10, 25) / 10)); // un client équipe plusieurs machines
            }
            if ($qty <= 0) {
                continue;
            }
            $item = $this->catalogue[$code];
            $line = QuoteLines::create([
                'quotes_id' => $quote->id, 'ordre' => $ordre, 'code' => $code,
                'product_id' => $this->products[$code]->id, 'label' => $item['label'],
                'qty' => $qty, 'methods_units_id' => $this->unitId,
                'selling_price' => $item['sell'], 'discount' => $customer['discount'],
                'accounting_vats_id' => AccountingVat::getDefault()->id,
                'delivery_date' => $this->businessDays(now(), $this->leadDays($code) + 3)->toDateString(),
                'statu' => 1,
            ]);
            if (in_array($item['family'], ['OPLI', 'OPOI'], true) && ! str_starts_with($code, 'AFF-') && ! str_starts_with($code, 'OF-') && mt_rand(0, 100) < 30) {
                QuoteLineDetails::create([
                    'quote_lines_id' => $line->id,
                    'external_comment' => $item['family'] === 'OPLI'
                        ? 'Acier trempé 56-60 HRC, rayon et angle contrôlés. Compatible serrage européen.'
                        : 'Acier rapide revêtu, livré affûté. Jeu de matrice selon épaisseur à confirmer.',
                ]);
            }
            $ordre += 10;
        }

        // Frais de port sur les petites commandes.
        if (mt_rand(0, 100) < 35) {
            QuoteLines::create([
                'quotes_id' => $quote->id, 'ordre' => $ordre, 'code' => 'PORT', 'label' => 'Frais de port et emballage',
                'qty' => 1, 'methods_units_id' => $this->unitId, 'selling_price' => [35, 45, 65, 90][mt_rand(0, 3)],
                'discount' => 0, 'accounting_vats_id' => AccountingVat::getDefault()->id,
                'delivery_date' => $this->businessDays(now(), 8)->toDateString(), 'statu' => 1,
            ]);
        }

        return $quote;
    }

    /** Délai de mise à disposition d'un article : stock (2 j) ou délai fournisseur. */
    private function leadDays(string $code): int
    {
        $item = $this->catalogue[$code];

        return $item['stocked'] ? 2 : $item['lead'] + 2;
    }

    private function planQuoteOutcome(Quotes $quote, array $customer, User $user, string $outcome): void
    {
        $created = Carbon::parse($quote->created_at);
        if ($outcome === 'open') {
            return;
        }

        $sent = $this->businessDays($created, mt_rand(0, 2));
        if (! $this->isPast($sent)) {
            return;
        }
        $this->schedule($sent, function () use ($quote, $user) {
            $this->tick($user);
            $quote->refresh()->update(['statu' => 2]);
        });

        $decision = $this->businessDays($sent, mt_rand(3, 18));
        if (in_array($outcome, ['sent', 'open'], true) || ! $this->isPast($decision)) {
            return;
        }

        $this->schedule($decision, function () use ($quote, $customer, $user, $outcome) {
            $this->tick($user);
            match ($outcome) {
                'win'    => $this->convertQuote($quote, $customer),
                'lost'   => $quote->refresh()->update([
                    'statu' => 4,
                    'loss_reason_id' => LossReason::inRandomOrder()->value('id'),
                    'loss_comment' => ['Prix supérieur à la concurrence', 'Délai trop long pour le client', 'Projet reporté à 2027', 'Client resté chez son fournisseur habituel'][mt_rand(0, 3)],
                ]),
                'closed' => $quote->refresh()->update(['statu' => 5]),
                default  => null,
            };
        });
    }

    private function convertQuote(Quotes $quote, array $customer): Orders
    {
        $quote->refresh();
        $order = $this->createOrderHeader($customer, $quote->label, $quote->customer_reference ?: 'BC-' . mt_rand(10000, 99999), $quote->id, $quote->accounting_payment_conditions_id);

        $converter = app(QuoteLineToOrderLineConverter::class);
        foreach (QuoteLines::with(['QuoteLineDetails', 'Task', 'files'])->where('quotes_id', $quote->id)->orderBy('ordre')->get() as $quoteLine) {
            $days = $quoteLine->code && isset($this->catalogue[$quoteLine->code]) ? $this->leadDays($quoteLine->code) + mt_rand(1, 4) : 5;
            $quoteLine->update(['delivery_date' => $this->businessDays(now(), $days)->toDateString()]);
            $converter->convert($quoteLine->refresh(), $order->id, 7);
            $quoteLine->update(['statu' => 3]);
        }
        $quote->update(['statu' => 3]);
        // Première commande d'un prospect : il devient client.
        Companies::whereKey($quote->companies_id)->where('statu_customer', 3)->update(['statu_customer' => 2]);

        if ($quote->opportunities_id) {
            Opportunities::whereKey($quote->opportunities_id)->update(['statu' => 4, 'probality' => 100]);
        }

        $this->afterOrder($order);

        return $order;
    }

    private function createOrderHeader(array $customer, string $label, ?string $reference, ?int $quoteId, ?int $condition): Orders
    {
        return Orders::create([
            'uuid' => (string) Str::uuid(),
            'code' => $this->codes->generateDocumentCode('order'),
            'label' => $label,
            'customer_reference' => $reference,
            'companies_id' => $customer['company']->id,
            'companies_contacts_id' => $customer['contact']->id,
            'companies_addresses_id' => $customer['address']->id,
            'validity_date' => $this->businessDays(now(), 10)->toDateString(),
            'statu' => 1,
            'user_id' => Auth::id(),
            'accounting_payment_conditions_id' => $condition ?? $customer['condition'],
            'accounting_payment_methods_id' => 1,
            'accounting_deliveries_id' => 2,
            'quotes_id' => $quoteId,
            'type' => 1,
        ]);
    }

    private function createDirectOrder(): void
    {
        $customer = $this->pickCustomer();
        $this->tick($this->users['adv']);

        $codes = ['GRA-OUT-400', 'PTR-RD10', 'MTR-RD10-02', 'DTR-T1', 'PEU-88-R08-835', 'MEU-1V12-88-835', 'PTT-B-RD25', 'MTT-B-RD25', 'RAP-DIGIT', 'ADA-AM-EU'];
        shuffle($codes);
        $order = $this->createOrderHeader($customer, 'Réassort ' . ['outillage', 'consommables', 'poinçons', 'pliage'][mt_rand(0, 3)], 'BC-' . mt_rand(10000, 99999), null, null);

        $ordre = 10;
        foreach (array_slice($codes, 0, mt_rand(1, 3)) as $code) {
            $item = $this->catalogue[$code];
            $qty  = $code === 'GRA-OUT-400' ? mt_rand(12, 48) : mt_rand(2, 8);
            OrderLines::create([
                'orders_id' => $order->id, 'ordre' => $ordre, 'code' => $code,
                'product_id' => $this->products[$code]->id, 'label' => $item['label'], 'qty' => $qty,
                'delivered_qty' => 0, 'delivered_remaining_qty' => $qty, 'invoiced_qty' => 0, 'invoiced_remaining_qty' => $qty,
                'methods_units_id' => $this->unitId, 'selling_price' => $item['sell'], 'discount' => $customer['discount'],
                'accounting_vats_id' => AccountingVat::getDefault()->id,
                'internal_delay' => $this->businessDays(now(), 2)->toDateString(),
                'delivery_date' => $this->businessDays(now(), mt_rand(2, 5))->toDateString(),
            ]);
            $ordre += 10;
        }

        $this->afterOrder($order);
    }

    /** Achat à la commande des articles non stockés, puis livraison planifiée. */
    private function afterOrder(Orders $order): void
    {
        $lines = OrderLines::where('orders_id', $order->id)->get();
        $order->update(['validity_date' => $lines->max('delivery_date')]);

        $special = [];
        foreach ($lines as $line) {
            $item = $this->catalogue[$line->code] ?? null;
            if ($item && ! $item['stocked']) {
                $special[$item['supplier']][] = [$line->code, (int) $line->qty];
            }
        }

        foreach ($special as $supplier => $purchaseLines) {
            $purchase = $this->createPurchase($supplier, $purchaseLines, 'Achat pour ' . $order->code, $order->id);
            $lead = max(array_map(fn ($l) => $this->catalogue[$l[0]]['lead'], $purchaseLines));
            $this->planReceipt($purchase, $lead);
        }
        if ($special) {
            $order->update(['statu' => 2]);
        }

        $first = Carbon::parse($lines->min('delivery_date'));
        $late  = mt_rand(0, 100) < 8 ? mt_rand(2, 6) : 0;
        $this->scheduleDelivery($order, $this->businessDays($first, $late - mt_rand(0, 1)));
    }

    private function scheduleDelivery(Orders $order, Carbon $day): void
    {
        if ($day->lt(Carbon::parse($order->created_at)->startOfDay())) {
            $day = Carbon::parse($order->created_at)->addWeekday();
        }
        if (! $this->isPast($day)) {
            return;
        }
        $this->schedule($day, fn () => $this->deliver($order));
    }

    // ------------------------------------------------------------------ livraison, facture, règlement

    private function deliver(Orders $order): void
    {
        $this->tick($this->users['adv']);
        $order->refresh();

        $lines = OrderLines::where('orders_id', $order->id)->where('delivered_remaining_qty', '>', 0)->orderBy('ordre')->get();
        if ($lines->isEmpty()) {
            return;
        }

        $ready = [];
        foreach ($lines as $line) {
            $qty = (float) $line->delivered_remaining_qty;
            if (! $line->product_id) {
                $ready[] = [$line, $qty];
                continue;
            }
            $item = $this->catalogue[$line->code];
            if ($item['family'] === 'LOG') {
                if ($this->specialReceived($order, $line->code)) {
                    $ready[] = [$line, $qty];
                }
                continue;
            }
            $available = $this->available($this->stockLines[$line->product_id]->id);
            if ($available >= $qty) {
                $ready[] = [$line, $qty];
            } elseif ($available > 0 && $item['stocked'] && mt_rand(0, 100) < 30) {
                $ready[] = [$line, $available]; // livraison partielle
            }
        }

        $onlyFees = collect($ready)->every(fn ($r) => ! $r[0]->product_id);
        if (! $ready || ($onlyFees && $lines->count() > count($ready))) {
            $this->retryDelivery($order);
            return;
        }

        $delivery = app(DeliveryService::class)->createDelivery(
            $this->codes->generateDocumentCode('delivery'),
            $order->label,
            $order->companies_id,
            $order->companies_addresses_id,
            $order->companies_contacts_id,
            Auth::id(),
            $order->customer_reference,
        );
        $delivery->update(['order_id' => $order->id]);

        $ordre = 10;
        foreach ($ready as [$line, $qty]) {
            app(DeliveryLineService::class)->createDeliveryLine($delivery, $line->id, $ordre, $qty);
            $line->refresh();
            $line->delivered_qty += $qty;
            $line->delivered_remaining_qty -= $qty;
            $line->delivery_status = $line->delivered_remaining_qty <= 0 ? 3 : 2;
            $line->save();
            event(new OrderLineUpdated($line));

            if ($line->product_id && isset($this->stockLines[$line->product_id])) {
                app(StockService::class)->createStockMove([
                    'user_id' => Auth::id(), 'qty' => $qty,
                    'stock_location_products_id' => $this->stockLines[$line->product_id]->id,
                    'order_line_id' => $line->id, 'typ_move' => 9,
                ]);
            }
            $ordre += 10;
        }

        $sentAt = now()->copy();
        $delivery->update(['statu' => 2, 'tracking_number' => mt_rand(0, 100) < 60 ? 'XY' . mt_rand(10000000, 99999999) . 'FR' : null]);

        if (OrderLines::where('orders_id', $order->id)->where('delivered_remaining_qty', '>', 0)->exists()) {
            $this->retryDelivery($order);
        }

        $invoiceDay = $this->businessDays($sentAt, mt_rand(0, 2));
        if ($this->isPast($invoiceDay)) {
            $this->schedule($invoiceDay, fn () => $this->invoice($delivery));
        }
    }

    private function retryDelivery(Orders $order): void
    {
        $next = $this->businessDays(Carbon::parse($this->currentDay), mt_rand(2, 4));
        if ($this->isPast($next)) {
            $this->schedule($next, fn () => $this->deliver($order));
        }
    }

    private function available(int $stockLineId): float
    {
        return (float) StockMove::where('stock_location_products_id', $stockLineId)
            ->selectRaw('COALESCE(SUM(CASE WHEN typ_move IN (1,3,5,12,14) THEN qty WHEN typ_move IN (2,4,6,9,15) THEN -qty ELSE 0 END), 0) AS available')
            ->value('available');
    }

    private function specialReceived(Orders $order, string $code): bool
    {
        return PurchaseLines::whereHas('purchase', fn ($q) => $q->where('orders_id', $order->id))
            ->where('code', $code)
            ->whereColumn('receipt_qty', '>=', 'qty')
            ->exists();
    }

    private function invoice(Deliverys $delivery): void
    {
        $this->tick($this->users['adv']);
        $delivery->refresh();
        $order = Orders::find($delivery->order_id);

        $invoice = app(InvoiceService::class)->createInvoice(
            $this->codes->generateDocumentCode('invoice'),
            $delivery->label,
            $delivery->companies_id,
            $delivery->companies_addresses_id,
            $delivery->companies_contacts_id,
            Auth::id(),
            $delivery->customer_reference,
            $order?->accounting_payment_conditions_id,
        );
        $invoice->update(['order_id' => $order?->id]);

        foreach (DeliveryLines::with('OrderLine')->where('deliverys_id', $delivery->id)->orderBy('ordre')->get() as $deliveryLine) {
            app(InvoiceLineService::class)->createInvoiceLine($invoice, $deliveryLine->order_line_id, $deliveryLine->id, $deliveryLine->ordre, $deliveryLine->qty, $deliveryLine->OrderLine->accounting_vats_id);
            $deliveryLine->update(['invoice_status' => 4]);
            $orderLine = OrderLines::find($deliveryLine->order_line_id);
            $orderLine->invoiced_qty += $deliveryLine->qty;
            $orderLine->invoiced_remaining_qty -= $deliveryLine->qty;
            $orderLine->invoice_status = $orderLine->invoiced_remaining_qty <= 0 ? 3 : 2;
            $orderLine->save();
        }
        $delivery->update(['invoice_status' => 4]);

        // Émise le jour même.
        $invoice->refresh()->update(['statu' => 2]);
        $this->planPayment($invoice);
    }

    private function planPayment(Invoices $invoice): void
    {
        $due = Carbon::parse($invoice->due_date);
        $r   = mt_rand(1, 100);
        // Un client règle souvent un peu après l'échéance, parfois avant ; quelques retards nets.
        $payDay = match (true) {
            $r <= 20 => $due->copy()->subDays(mt_rand(3, 15)),
            $r <= 88 => $due->copy()->addDays(mt_rand(0, 6)),
            $r <= 96 => $due->copy()->addDays(mt_rand(15, 40)),
            default  => null, // impayé : alimente les relances
        };
        if (! $payDay || ! $this->isPast($payDay)) {
            return;
        }

        $this->schedule($payDay, function () use ($invoice) {
            $this->tick($this->users['adv']);
            $invoice->refresh();
            $total = round((float) $invoice->getTotalPriceAttribute(), 2);
            if ($total <= 0) {
                return;
            }
            $payment = InvoicePayment::create([
                'invoice_id' => $invoice->id, 'amount' => $total, 'payment_date' => now()->toDateString(),
                'payment_method_id' => 1, 'reference' => 'VIR ' . strtoupper(Str::random(8)), 'user_id' => Auth::id(),
            ]);
            $payment->load('invoice.companie', 'paymentMethod');
            app(AccountingEntryService::class)->createPaymentEntry($payment);

            $invoice->statu = 5;
            $invoice->payment_date = now()->toDateString();
            $invoice->save();
            $invoice->InvoiceLines->each(fn ($l) => $l->update(['invoice_status' => 5]));
        });
    }

    // ------------------------------------------------------------------ achats

    /** @param list<array{0: string, 1: int}> $lines [code, qté] */
    private function createPurchase(string $supplierKey, array $lines, string $label, ?int $orderId): Purchases
    {
        $supplier = $this->suppliers[$supplierKey];
        $purchase = Purchases::create([
            'code' => $this->codes->generateDocumentCode('purchase'),
            'label' => $label,
            'companies_id' => $supplier['company']->id,
            'companies_contacts_id' => $supplier['contact']->id,
            'companies_addresses_id' => $supplier['address']->id,
            'statu' => 1,
            'user_id' => Auth::id(),
            'orders_id' => $orderId,
        ]);

        $ordre = 10;
        foreach ($lines as [$code, $qty]) {
            $item  = $this->catalogue[$code];
            $total = round($item['buy'] * $qty, 2);
            $line = PurchaseLines::create([
                'purchases_id' => $purchase->id, 'tasks_id' => 0, 'ordre' => $ordre, 'code' => $code,
                'product_id' => $this->products[$code]->id, 'label' => $item['label'],
                'supplier_ref' => $supplierKey === 'tooling' ? 'REF-' . strtoupper(substr(md5($code), 0, 6)) : null,
                'qty' => $qty, 'selling_price' => $item['buy'], 'discount' => 0,
                'unit_price_after_discount' => $item['buy'], 'total_selling_price' => $total,
                'methods_units_id' => $this->unitId, 'accounting_vats_id' => $supplier['vat'],
                'stock_locations_id' => isset($this->stockLines[$this->products[$code]->id]) ? $this->stockLines[$this->products[$code]->id]->stock_locations_id : null,
                'delivery_date' => $this->businessDays(now(), $item['lead'])->toDateString(),
            ]);
            // Accusé de réception fournisseur reçu dans la plupart des cas.
            if (mt_rand(0, 100) < 80 && $this->isPast($this->businessDays(now(), 2))) {
                $line->forceFill([
                    'supplier_ack_at' => $this->businessDays(now(), mt_rand(1, 2)),
                    'supplier_ack_reference' => 'AR-' . mt_rand(100000, 999999),
                    'confirmed_delivery_date' => $this->businessDays(now(), $item['lead'] + mt_rand(-1, 3))->toDateString(),
                ])->save();
            }
            $ordre += 10;
        }

        $purchase->update(['statu' => 2]); // commandée

        return $purchase;
    }

    private function planReceipt(Purchases $purchase, int $lead): void
    {
        $day = $this->businessDays(now(), $lead + (mt_rand(0, 100) < 20 ? mt_rand(1, 5) : 0));
        if (! $this->isPast($day)) {
            return;
        }
        $split = PurchaseLines::where('purchases_id', $purchase->id)->sum('qty') > 4 && mt_rand(0, 100) < 15;
        $this->schedule($day, fn () => $this->receivePurchase($purchase, $split ? 0.5 : 1.0));
        if ($split) {
            $rest = $this->businessDays($day, mt_rand(3, 6));
            if ($this->isPast($rest)) {
                $this->schedule($rest, fn () => $this->receivePurchase($purchase, 1.0));
            }
        }
    }

    /** Réception de la part `$share` du reste à recevoir, mise en stock au prix d'achat. */
    private function receivePurchase(Purchases $purchase, float $share): void
    {
        if ($this->currentDay) {
            $this->tick($this->users['adv']);
        }
        $lines = PurchaseLines::where('purchases_id', $purchase->id)->whereColumn('receipt_qty', '<', 'qty')->orderBy('ordre')->get();
        if ($lines->isEmpty()) {
            return;
        }

        $receipt = PurchaseReceipt::create([
            'code' => $this->codes->generateDocumentCode('purchase-receipt'),
            'label' => $purchase->label,
            'companies_id' => $purchase->companies_id,
            'delivery_note_number' => 'BL' . mt_rand(100000, 999999),
            'carrier' => ['DHL Express', 'UPS', 'TNT', 'Geodis', 'Schenker'][mt_rand(0, 4)],
            'tracking_number' => (string) mt_rand(1000000000, 9999999999),
            'shipped_at' => now()->copy()->subDays(mt_rand(1, 3))->toDateString(),
            'statu' => 1,
            'user_id' => Auth::id(),
        ]);

        $ordre = 10;
        foreach ($lines as $line) {
            $remaining = (int) $line->qty - (int) $line->receipt_qty;
            $qty = $share >= 1 ? $remaining : max(1, (int) floor($remaining * $share));
            $receiptLine = PurchaseReceiptLines::create([
                'purchase_receipt_id' => $receipt->id, 'purchase_line_id' => $line->id,
                'ordre' => $ordre, 'receipt_qty' => $qty,
            ]);
            $line->update(['receipt_qty' => (int) $line->receipt_qty + $qty]);

            $stockLine = $this->stockLines[$line->product_id] ?? null;
            if ($stockLine) {
                app(ReceiptStockEntry::class)->intoExistingLine($receiptLine, $stockLine->id, [
                    'user_id' => Auth::id(), 'typ_move' => 3, 'component_price' => (float) $line->unit_price_after_discount,
                ], []);
            }
            $ordre += 10;
        }
        $receipt->update(['statu' => 2]);
        event(new PurchaseReceiptCreated($receipt));

        // Facture du fournisseur une à trois semaines plus tard.
        if ($this->currentDay) {
            $invoiceDay = $this->businessDays(now(), mt_rand(5, 15));
            if ($this->isPast($invoiceDay) && $invoiceDay->lt($this->today->copy()->subDays(2))) {
                $this->schedule($invoiceDay, fn () => $this->supplierInvoice($receipt));
            }
        }
    }

    private function supplierInvoice(PurchaseReceipt $receipt): void
    {
        $this->tick($this->users['adv']);
        $invoice = PurchaseInvoice::create([
            'code' => $this->codes->generateDocumentCode('purchase-invoice'),
            'label' => $receipt->label,
            'companies_id' => $receipt->companies_id,
            'user_id' => Auth::id(),
            'supplier_reference' => 'INV-' . mt_rand(100000, 999999),
        ]);

        $entries = app(AccountingEntryService::class);
        foreach (PurchaseReceiptLines::with('purchaseLines')->where('purchase_receipt_id', $receipt->id)->get() as $receiptLine) {
            $allocationId = $entries->getAllocationId(5, $receiptLine->purchaseLines->accounting_vats_id);
            $line = PurchaseInvoiceLines::create([
                'purchase_invoice_id' => $invoice->id,
                'purchase_receipt_line_id' => $receiptLine->id,
                'purchase_line_id' => $receiptLine->purchase_line_id,
                'accounting_allocation_id' => $allocationId,
            ]);
            if ($allocationId !== null) {
                $entries->createPurchaseEntry($line);
            }
            PurchaseLines::where('id', $receiptLine->purchase_line_id)->increment('invoiced_qty', $receiptLine->receipt_qty);
        }
    }

    /** Réassort deux fois par semaine (lundi, jeudi) des articles stockés sous leur mini, carnet compris. */
    private function planReplenishment(): void
    {
        $day = Carbon::parse(self::START)->next(Carbon::MONDAY);
        while ($day->lte($this->today)) {
            $this->schedule($day->copy(), fn () => $this->replenish());
            $this->schedule($day->copy()->addDays(3), fn () => $this->replenish());
            $day->addWeek();
        }
    }

    private function replenish(): void
    {
        $this->tick($this->users['adv']);
        $bySupplier = [];
        foreach ($this->catalogue as $code => $item) {
            if (! $item['stocked']) {
                continue;
            }
            $product = $this->products[$code];
            $stock   = $this->available($this->stockLines[$product->id]->id);
            $onOrder = (float) PurchaseLines::where('product_id', $product->id)
                ->whereHas('purchase', fn ($q) => $q->whereIn('statu', [1, 2, 3]))
                ->selectRaw('COALESCE(SUM(qty - receipt_qty), 0) AS q')->value('q');
            $backlog = (float) OrderLines::where('product_id', $product->id)
                ->whereHas('order', fn ($q) => $q->whereIn('statu', [1, 2, 4]))
                ->sum('delivered_remaining_qty');
            $projected = $stock + $onOrder - $backlog;
            if ($projected < $item['mini']) {
                $bySupplier[$item['supplier']][] = [$code, (int) ceil($item['maxi'] - $projected)];
            }
        }

        foreach ($bySupplier as $supplier => $lines) {
            $purchase = $this->createPurchase($supplier, $lines, 'Réassort stock du ' . now()->format('d/m'), null);
            $this->planReceipt($purchase, max(array_map(fn ($l) => $this->catalogue[$l[0]]['lead'], $lines)));
        }
    }

    // ------------------------------------------------------------------ CRM

    private function createOpportunityAffair(string $quoteDate, string $category, array $lines, string $outcome, string $label, int $index): void
    {
        $customer = $index % 3 === 2 && $this->prospects ? $this->prospects[$index % count($this->prospects)] : $this->pickCustomer();
        $sales = $this->users['sales'];
        $this->tick($sales);

        $lead = null;
        if (isset($customer['source']) || mt_rand(0, 100) < 40) {
            $lead = Leads::create([
                'companies_id' => $customer['company']->id, 'companies_contacts_id' => $customer['contact']->id,
                'companies_addresses_id' => $customer['address']->id, 'user_id' => $sales->id,
                'subject' => $label, 'received_at' => now(), 'sender_email' => $customer['contact']->mail,
                'statu' => 4, 'source' => $customer['source'] ?? ['Salon Global Industrie', 'Site web', 'Recommandation'][mt_rand(0, 2)],
                'priority' => 2, 'comment' => 'Demande reçue : ' . mb_strtolower($label) . '.',
            ]);
        }

        $budget = collect($lines)->sum(fn ($l) => $this->catalogue[$l[0]]['sell'] * $l[2]);
        $opportunity = Opportunities::create([
            'uuid' => (string) Str::uuid(), 'companies_id' => $customer['company']->id,
            'companies_contacts_id' => $customer['contact']->id, 'companies_addresses_id' => $customer['address']->id,
            'user_id' => $sales->id, 'leads_id' => $lead?->id, 'label' => $label, 'budget' => round($budget, -2),
            'close_date' => Carbon::parse($quoteDate)->addDays(30)->toDateString(), 'statu' => 1, 'probality' => 40,
            'affair_category_id' => $this->categories[$category] ?? null,
        ]);

        $this->commercialActivity($opportunity, $customer, 'Premier échange téléphonique', 5, now(), 3);
        $visit = Carbon::parse($quoteDate)->subDays(mt_rand(3, 8));
        $this->schedule($visit, function () use ($opportunity, $customer, $sales) {
            $this->tick($sales);
            OpportunitiesEventsLogs::create([
                'opportunities_id' => $opportunity->id, 'companies_id' => $customer['company']->id, 'user_id' => $sales->id,
                'label' => 'Visite atelier : relevé du parc machines et outillage', 'type' => 3,
                'start_date' => now()->setTime(10, 0), 'end_date' => now()->setTime(12, 0),
                'comment' => 'Visite chez le client, mesures et photos prises.',
            ]);
        });

        $this->schedule(Carbon::parse($quoteDate), function () use ($opportunity, $customer, $category, $lines, $outcome, $label, $sales) {
            $opportunity->update(['statu' => 2, 'probality' => 60]);
            $quote = $this->createQuote($customer, $category, $lines, $sales, $opportunity->id, $label);
            if ($outcome === 'lost') {
                $this->schedule($this->businessDays(now(), mt_rand(10, 20)), function () use ($opportunity) {
                    $opportunity->update(['statu' => 5, 'probality' => 0, 'loss_reason_id' => LossReason::inRandomOrder()->value('id'), 'loss_comment' => 'Choix d\'une autre solution']);
                });
            } elseif ($outcome === 'sent') {
                $opportunity->update(['statu' => 3, 'probality' => 70]);
                $this->commercialActivity($opportunity, $customer, 'Relancer le client sur le devis ' . $quote->code, 5, $this->today->copy()->addWeekdays(mt_rand(1, 6)), 1);
            }
            $this->planQuoteOutcome($quote, $customer, $sales, $outcome);
        });
    }

    private function commercialActivity(Opportunities $opportunity, array $customer, string $label, int $type, Carbon $due, int $statu): void
    {
        OpportunitiesActivitiesLogs::create([
            'opportunities_id' => $opportunity->id, 'companies_id' => $customer['company']->id,
            'user_id' => $this->users['sales']->id, 'label' => $label, 'type' => $type, 'statu' => $statu,
            'priority' => 2, 'due_date' => $due->toDateString(),
        ]);
    }

    /** Pistes récentes et agenda des semaines à venir (écran du jour de la présentation). */
    private function planCrm(): void
    {
        $sales = $this->users['sales'];
        $all   = array_merge($this->customers, $this->prospects);

        $leads = [
            ['2026-11-12', 'Demande de prix poinçons style Trumpf', 'Site web', 3],
            ['2026-11-19', 'Rendez-vous pris au salon : outillage plieuse', 'Salon Global Industrie', 2],
            ['2026-11-26', 'Besoin d\'une formation outillage pliage', 'Téléphone', 1],
            ['2026-11-30', 'Question sur le serrage hydraulique', 'LinkedIn', 1],
            ['2026-10-14', 'Devis matrices multi-V', 'Site web', 5],
        ];
        foreach ($leads as $i => [$date, $subject, $source, $statu]) {
            $customer = $all[($i * 5 + 3) % count($all)];
            $this->schedule(Carbon::parse($date), function () use ($customer, $subject, $source, $statu, $sales) {
                $this->tick($sales);
                Leads::create([
                    'companies_id' => $customer['company']->id, 'companies_contacts_id' => $customer['contact']->id,
                    'companies_addresses_id' => $customer['address']->id, 'user_id' => $statu > 1 ? $sales->id : null,
                    'subject' => $subject, 'received_at' => now(), 'sender_email' => $customer['contact']->mail,
                    'statu' => $statu, 'source' => $source, 'priority' => mt_rand(1, 3),
                    'comment' => $subject . '.',
                ]);
            });
        }

        // Rendez-vous à venir : visibles dans l'agenda commercial.
        $this->schedule($this->today, function () use ($all, $sales) {
            $this->tick($sales);
            foreach ([[1, 'Visite atelier pliage', 3], [3, 'Présentation de la gamme poinçonnage', 4], [6, 'Démonstration JETCAM', 4], [8, 'Audit du parc outillage', 3]] as $i => [$offset, $label, $type]) {
                $customer = $all[($i * 4 + 1) % count($all)];
                $start = $this->today->copy()->addWeekdays($offset)->setTime(9 + $i, 0);
                OpportunitiesEventsLogs::create([
                    'companies_id' => $customer['company']->id, 'user_id' => $sales->id, 'label' => $label, 'type' => $type,
                    'start_date' => $start, 'end_date' => $start->copy()->addHours(2),
                ]);
            }
        });
    }
}

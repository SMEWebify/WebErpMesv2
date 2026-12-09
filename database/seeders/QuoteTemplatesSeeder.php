<?php

namespace Database\Seeders;

use App\Enums\SalesLineType;
use App\Models\Accounting\AccountingDelivery;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Accounting\AccountingVat;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\QuoteLineDetails;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Trames de devis métier (sous-traitance laser, chaudronnerie, métallerie,
 * usinage, moule) : lignes, détails techniques et gamme chiffrée.
 *
 * php artisan db:seed --class=QuoteTemplatesSeeder
 *
 * - Relançable : une trame dont le libellé existe déjà (même supprimée) est ignorée.
 * - Les postes de charge sont repris par leur code (taux horaire et marge de
 *   l'instance) ; un code absent est créé avec les valeurs de SERVICES.
 * - Le client d'une trame est sans importance (choisi à l'instanciation) :
 *   on prend la première société ayant un contact et une adresse.
 * - Prix de vente d'une ligne = somme des prix de sa gamme (temps × taux horaire
 *   × (1 + marge du poste), matière et sous-traitance au coût × (1 + marge)).
 */
class QuoteTemplatesSeeder extends Seeder
{
    /** code => [type, taux horaire, marge %, couleur] ; libellé : resources/lang/{langue}/seeders.php, clé services.{code} */
    private const SERVICES = [
        'MAT'   => [3, 0, 10, '#7d7373'],
        'PROF'  => [4, 0, 10, '#8d6e63'],
        'BLOC'  => [5, 0, 10, '#a1887f'],
        'PUR'   => [6, 0, 15, '#ed07e6'],
        'CAO'   => [1, 70, 20, '#5c6bc0'],
        'LAS'   => [1, 120, 20, '#f3f702'],
        'BEND'  => [1, 75, 20, '#1af50a'],
        'ROUL'  => [1, 70, 20, '#26a69a'],
        'SCIE'  => [1, 50, 20, '#90a4ae'],
        'WELD'  => [1, 65, 25, '#f40101'],
        'EBAV'  => [1, 45, 20, '#bdbdbd'],
        'ASSY'  => [1, 60, 20, '#ff7043'],
        'TOUR'  => [1, 70, 25, '#42a5f5'],
        'FRAI'  => [1, 80, 25, '#1e88e5'],
        'FR5X'  => [1, 115, 25, '#0d47a1'],
        'EDM'   => [1, 90, 25, '#7e57c2'],
        'EDMF'  => [1, 85, 25, '#9575cd'],
        'RECT'  => [1, 75, 25, '#00897b'],
        'POLI'  => [1, 60, 25, '#ffca28'],
        'CTRL'  => [1, 70, 20, '#43a047'],
        'POSE'  => [1, 55, 25, '#6d4c41'],
        'PAINT' => [7, 0, 15, '#411fea'],
        'GALVA' => [7, 0, 15, '#78909c'],
        'TTH'   => [7, 0, 15, '#e53935'],
        'TSURF' => [7, 0, 15, '#00acc1'],
    ];

    /** @var array<string, MethodsServices> */
    private array $services = [];

    private int $statusId;
    private int $vatId;
    private int $defaultUnitId;
    private ?int $linearMeterUnitId = null;

    public function run(): void
    {
        $header = $this->headerDefaults();
        if ($header === null) {
            $this->command?->warn('Trames non créées : il faut au moins un utilisateur, une société avec contact et adresse, une TVA, une unité, une condition et un mode de paiement et un mode de livraison.');

            return;
        }

        $this->resolveServices();
        $this->statusId = (int) (Status::orderBy('order')->value('id') ?? 1);

        $created = 0;
        foreach ($this->templates() as $template) {
            $exists = Quotes::onlyTemplates()->withTrashed()->where('label', $template['label'])->exists();
            if ($exists) {
                $this->command?->line("  ignorée (existe déjà) : {$template['label']}");
                continue;
            }

            DB::transaction(fn () => $this->createTemplate($template, $header));
            $this->command?->info("  créée : {$template['label']}");
            $created++;
        }

        $this->command?->info("{$created} trame(s) de devis créée(s).");
    }

    // ---------------------------------------------------------------------
    // Référentiels
    // ---------------------------------------------------------------------

    private function headerDefaults(): ?array
    {
        $user = User::whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->orderBy('id')->first()
            ?? User::orderBy('id')->first();

        $contact = CompaniesContacts::whereIn('companies_id', CompaniesAddresses::select('companies_id'))
            ->orderByDesc('default')->orderBy('id')->first();
        $address = $contact
            ? CompaniesAddresses::where('companies_id', $contact->companies_id)->orderByDesc('default')->orderBy('id')->first()
            : null;

        $vat  = AccountingVat::getDefault() ?? AccountingVat::orderBy('id')->first();
        $unit = MethodsUnits::getDefault() ?? MethodsUnits::where('code', 'UNIT')->first() ?? MethodsUnits::orderBy('id')->first();

        $condition = AccountingPaymentConditions::getDefault() ?? AccountingPaymentConditions::orderBy('id')->first();
        $method    = AccountingPaymentMethod::getDefault() ?? AccountingPaymentMethod::orderBy('id')->first();
        $delivery  = AccountingDelivery::getDefault() ?? AccountingDelivery::orderBy('id')->first();

        if (!$user || !$contact || !$address || !$vat || !$unit || !$condition || !$method || !$delivery) {
            return null;
        }

        $this->vatId         = $vat->id;
        $this->defaultUnitId = $unit->id;
        $this->linearMeterUnitId = MethodsUnits::firstOrCreate(['code' => 'ML'], ['label' => SeedLocale::text('units.ML'), 'type' => 2])->id;

        return [
            'companies_id'                     => $contact->companies_id,
            'companies_contacts_id'            => $contact->id,
            'companies_addresses_id'           => $address->id,
            'user_id'                          => $user->id,
            'accounting_payment_conditions_id' => $condition->id,
            'accounting_payment_methods_id'    => $method->id,
            'accounting_deliveries_id'         => $delivery->id,
        ];
    }

    private function resolveServices(): void
    {
        $ordre = (int) MethodsServices::max('ordre');

        foreach (self::SERVICES as $code => [$type, $rate, $margin, $color]) {
            $this->services[$code] = MethodsServices::where('code', $code)->first()
                ?? MethodsServices::create([
                    'code'        => $code,
                    'ordre'       => ++$ordre,
                    'label'       => SeedLocale::text('services.' . $code),
                    'type'        => $type,
                    'hourly_rate' => $rate,
                    'margin'      => $margin,
                    'color'       => $color,
                ]);
        }
    }

    // ---------------------------------------------------------------------
    // Création
    // ---------------------------------------------------------------------

    private function createTemplate(array $template, array $header): void
    {
        $quote = new Quotes($header + [
            'label'   => $template['label'],
            'statu'   => 1,
            'comment' => $template['comment'] ?? null,
        ]);
        $quote->uuid        = (string) Str::uuid();
        $quote->is_template = true;
        $quote->code        = 'TRAME-' . Str::upper(Str::random(8));
        $quote->save();

        $quote->code = 'TRAME-' . $quote->id;
        $quote->save();

        foreach ($template['lines'] as $index => $line) {
            $ordre = $index + 1;

            match ($line['type'] ?? 'article') {
                'article' => $this->createArticle($quote->id, $ordre, $line),
                default   => $this->createPresentation($quote->id, $ordre, $line),
            };
        }
    }

    private function createPresentation(int $quoteId, int $ordre, array $line): void
    {
        QuoteLines::create([
            'quotes_id'          => $quoteId,
            'ordre'              => $ordre,
            'code'               => '',
            'label'              => $line['label'],
            'qty'                => 0,
            'methods_units_id'   => $this->defaultUnitId,
            'selling_price'      => 0,
            'discount'           => 0,
            'accounting_vats_id' => $this->vatId,
            'statu'              => 1,
            'line_type'          => SalesLineType::from($line['type'])->value,
            'pdf_package'        => $line['package'] ?? 0,
        ]);
    }

    private function createArticle(int $quoteId, int $ordre, array $line): void
    {
        $qty   = (float) $line['qty'];
        $tasks = [];
        $price = 0.0;
        $step  = 10;

        // Nomenclature : coût par pièce (qty 1), le libellé porte la quantité réelle.
        foreach ($line['bom'] ?? [] as [$code, $label, $unitCost]) {
            $service = $this->services[$code];
            $unitPrice = $unitCost * (1 + (float) $service->margin / 100);
            $tasks[] = $this->taskData($service, $label, $step, 0, 0, $unitCost, $unitPrice);
            $price += $unitPrice;
            $step  += 10;
        }

        // Gamme : [code, libellé, réglage h, temps unitaire h] ou [code, libellé, coût par pièce] (sous-traitance).
        foreach ($line['ops'] ?? [] as $op) {
            $service = $this->services[$op[0]];
            if (count($op) === 3) {
                [$setup, $unitTime, $unitCost] = [0, 0, (float) $op[2]];
            } else {
                [$setup, $unitTime] = [(float) $op[2], (float) $op[3]];
                $unitCost = ($setup / max($qty, 1) + $unitTime) * (float) $service->hourly_rate;
            }
            $unitPrice = $unitCost * (1 + (float) $service->margin / 100);
            $tasks[] = $this->taskData($service, $op[1], $step, $setup, $unitTime, $unitCost, $unitPrice);
            $price += $unitPrice;
            $step  += 10;
        }

        $quoteLine = QuoteLines::create([
            'quotes_id'            => $quoteId,
            'ordre'                => $ordre,
            'code'                 => $line['code'],
            'label'                => $line['label'],
            'qty'                  => $qty,
            'methods_units_id'     => ($line['unit'] ?? null) === 'ML' ? $this->linearMeterUnitId : $this->defaultUnitId,
            'selling_price'        => round($price, 2),
            'discount'             => 0,
            'accounting_vats_id'   => $this->vatId,
            'statu'                => 1,
            'use_calculated_price' => false,
        ]);

        QuoteLineDetails::create(['quote_lines_id' => $quoteLine->id] + ($line['details'] ?? []));

        foreach ($tasks as $task) {
            Task::create($task + ['quote_lines_id' => $quoteLine->id]);
        }
    }

    private function taskData(MethodsServices $service, string $label, int $ordre, float $setup, float $unitTime, float $unitCost, float $unitPrice): array
    {
        return [
            'code'                => $service->code,
            'label'               => $label,
            'ordre'               => $ordre,
            'methods_services_id' => $service->id,
            'type'                => $service->type,
            'seting_time'         => $setup,
            'unit_time'           => $unitTime,
            'qty'                 => 1,
            'qty_init'            => 1,
            'unit_cost'           => round($unitCost, 3),
            'unit_price'          => round($unitPrice, 3),
            'status_id'           => $this->statusId,
            'origin'              => '0',
        ];
    }

    // ---------------------------------------------------------------------
    // Contenu des trames
    // ---------------------------------------------------------------------

    /** Contenu dans la langue du seed : database/seeders/data/quote-templates.{langue}.php */
    private function templates(): array
    {
        return SeedLocale::data('quote-templates');
    }
}

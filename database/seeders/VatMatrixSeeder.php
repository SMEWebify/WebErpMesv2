<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;
use App\Models\Accounting\VatRegime;
use App\Models\Accounting\VatNature;
use App\Models\Accounting\AccountingVat;
use App\Models\Accounting\AccountingAllocation;
use App\Models\Accounting\AccountingVatSalesRule;
use App\Models\Accounting\AccountingVatPurchaseRule;

/**
 * Matrice de TVA de départ pour une PME industrielle française.
 *
 * Crée les codes de TVA à 0 % qui portent une catégorie EN 16931 (intracom,
 * export, autoliquidation, franchise art. 275) et les affectations comptables
 * qui leur manquent (sans affectation, une ligne ne produit aucune écriture,
 * même avec une règle de matrice), puis une règle par couple régime × nature,
 * ventes et achats.
 *
 * Sans danger sur une base en production : ne fait qu'AJOUTER ce qui manque
 * (recherche par code de TVA, par type × code de TVA pour les affectations, par
 * couple régime × nature), ne modifie ni ne supprime jamais une valeur
 * existante. Relançable.
 *
 * Les comptes sont ceux du plan comptable général : un point de départ à faire
 * valider par l'expert-comptable de chaque société déployée.
 *
 *   php artisan db:seed --class=VatMatrixSeeder
 */
class VatMatrixSeeder extends Seeder
{
    /** Natures « bien » : la ligne suit le régime des livraisons de biens. */
    private const GOODS = ['fabrication', 'matiere', 'marchandise', 'port'];

    /** Natures « service » (façon sur matière client, sous-traitance, frais). */
    private const SERVICES = ['prestation', 'sous_traitance', 'frais'];

    /** Compte de vente par nature (classe 7). */
    private const SALES_ACCOUNTS = [
        'fabrication'    => '701000',
        'matiere'        => '707000',
        'marchandise'    => '707000',
        'port'           => '708500',
        'prestation'     => '706000',
        'sous_traitance' => '706000',
        'frais'          => '708800',
    ];

    /** Compte d'achat par nature (classe 6, ou 2 pour une immobilisation). */
    private const PURCHASE_ACCOUNTS = [
        'fabrication'    => '604000',
        'matiere'        => '601000',
        'marchandise'    => '607000',
        'port'           => '624100',
        'prestation'     => '604000',
        'sous_traitance' => '604000',
        'frais'          => '606000',
        'immobilisation' => '215400',
    ];

    public function run(): void
    {
        // Les deux axes doivent exister avant la matrice.
        $this->call(VatReferenceSeeder::class);

        $regimes = VatRegime::pluck('id', 'code');
        $natures = VatNature::pluck('id', 'code');
        $vats    = $this->vatCodes();

        $this->seedAllocations($vats);
        $this->seedSales($regimes, $natures, $vats);
        $this->seedPurchases($regimes, $natures, $vats);
    }

    /**
     * Codes de TVA utilisés par la matrice. Le taux normal existant est repris
     * tel quel ; les codes à 0 % catégorisés sont créés s'ils manquent.
     *
     * @return array<string, AccountingVat>
     */
    private function vatCodes(): array
    {
        $standard = AccountingVat::where('rate', 20)->orderByDesc('default')->first()
            ?? AccountingVat::create([
                'code' => 'TVA20', 'label' => $this->vatText('TVA20')[0], 'rate' => 20, 'en16931_category' => 'S',
            ]);

        // Libellé et mention légale dans la langue du seed (resources/lang/*/seeders.php).
        $exempt = [
            'K'  => ['code' => 'TVA0-UE',  'exemption_reason_code' => 'VATEX-EU-IC'],
            'G'  => ['code' => 'TVA0-EXP', 'exemption_reason_code' => 'VATEX-EU-G'],
            'AE' => ['code' => 'TVA0-AL',  'exemption_reason_code' => 'VATEX-EU-AE'],
            'E'  => ['code' => 'TVA0-275', 'exemption_reason_code' => null],
        ];

        $codes = ['S' => $standard];
        foreach ($exempt as $category => $attributes) {
            [$label, $mention] = $this->vatText($attributes['code']);
            $attributes += ['label' => $label, 'exemption_reason_text' => $mention];

            $codes[$category] = AccountingVat::firstOrCreate(
                ['code' => $attributes['code']],
                $attributes + [
                    'rate'             => 0,
                    'en16931_category' => $category,
                    'legal_mention'    => $attributes['exemption_reason_text'],
                ]
            );
        }

        return $codes;
    }

    /**
     * Affectations Vente (1), Achats (2) et Achat (stock) (5) des codes de la
     * matrice. Une affectation existante n'est jamais touchée ; celle d'Achat
     * (stock) qui manque reprend les comptes de l'affectation Achats du code.
     *
     * @param array<string, AccountingVat> $vats
     */
    private function seedAllocations(array $vats): void
    {
        foreach ($vats as $vat) {
            $existing = AccountingAllocation::where('accounting_vats_id', $vat->id)
                ->get()
                ->keyBy('type_imputation');

            $purchase = $existing->get(2);

            $defaults = [
                1 => ['key' => 'sale_for',           'prefix' => '7070', 'code_account' => AllocationSeeder::SALES_ACCOUNT,
                      'vat_account' => (float) $vat->rate > 0 ? '445710' : '445700'],
                2 => ['key' => 'purchase_for',       'prefix' => '6070', 'code_account' => AllocationSeeder::PURCHASE_ACCOUNT,
                      'vat_account' => AllocationSeeder::PURCHASE_VAT_ACCOUNT],
                5 => ['key' => 'purchase_stock_for', 'prefix' => '6010',
                      'code_account' => $purchase?->code_account ?? AllocationSeeder::PURCHASE_ACCOUNT,
                      'vat_account'  => $purchase?->vat_account ?? AllocationSeeder::PURCHASE_VAT_ACCOUNT],
            ];

            foreach ($defaults as $type => $default) {
                if ($existing->has($type)) {
                    continue;
                }

                AccountingAllocation::create([
                    'account'            => $default['prefix'] . '-' . $vat->code,
                    'label'              => SeedLocale::text('allocations.' . $default['key'], ['vat' => $vat->label ?: $vat->code]),
                    'accounting_vats_id' => $vat->id,
                    'vat_account'        => $default['vat_account'],
                    'code_account'       => $default['code_account'],
                    'type_imputation'    => $type,
                ]);
            }
        }
    }

    /** @return array{0: string, 1: ?string} libellé, mention légale */
    private function vatText(string $code): array
    {
        return __('seeders.vat_codes.' . $code, [], SeedLocale::locale());
    }

    /**
     * Ventes : le code de TVA dépend du régime du client et, pour l'UE, de la
     * nature (bien → intracom, service → autoliquidation par le client).
     * Acompte et immobilisation ne sont pas couverts : leur traitement se
     * décide avec l'expert-comptable.
     */
    private function seedSales($regimes, $natures, array $vats): void
    {
        foreach (array_merge(self::GOODS, self::SERVICES) as $nature) {
            $isGood = in_array($nature, self::GOODS, true);

            $byRegime = [
                'FR'        => ['vat' => $vats['S'],  'vat_account' => '445710'],
                'FRANCHISE' => ['vat' => $vats['E'],  'vat_account' => null],
                'UE'        => ['vat' => $isGood ? $vats['K'] : $vats['AE'], 'vat_account' => null],
                'EXPORT'    => ['vat' => $vats['G'],  'vat_account' => null],
                'AUTOLIQ'   => ['vat' => $vats['AE'], 'vat_account' => null],
            ];

            foreach ($byRegime as $regime => $rule) {
                if (! isset($regimes[$regime], $natures[$nature])) {
                    continue; // valeur renommée ou supprimée par l'administrateur
                }

                AccountingVatSalesRule::firstOrCreate(
                    ['vat_regime_id' => $regimes[$regime], 'vat_nature_id' => $natures[$nature]],
                    [
                        'accounting_vats_id' => $rule['vat']->id,
                        'sales_account'      => self::SALES_ACCOUNTS[$nature],
                        'vat_account'        => $rule['vat_account'],
                    ]
                );
            }
        }
    }

    /**
     * Achats : TVA déductible en France ; acquisitions UE, importations et
     * autoliquidation signalées en écriture manuelle (`manual_vat`), la double
     * écriture TVA due ↔ déductible n'étant pas automatisée.
     * Le régime FRANCHISE ne concerne que les ventes (attestation du client).
     */
    private function seedPurchases($regimes, $natures, array $vats): void
    {
        foreach (self::PURCHASE_ACCOUNTS as $nature => $account) {
            $deductible = $nature === 'immobilisation' ? '445620' : '445660';

            $byRegime = [
                'FR'      => ['vat' => $vats['S'],  'autoliq' => null,     'manual' => false],
                'UE'      => ['vat' => $vats['AE'], 'autoliq' => '445200', 'manual' => true],
                'EXPORT'  => ['vat' => $vats['AE'], 'autoliq' => null,     'manual' => true],
                'AUTOLIQ' => ['vat' => $vats['AE'], 'autoliq' => null,     'manual' => true],
            ];

            foreach ($byRegime as $regime => $rule) {
                if (! isset($regimes[$regime], $natures[$nature])) {
                    continue;
                }

                AccountingVatPurchaseRule::firstOrCreate(
                    ['vat_regime_id' => $regimes[$regime], 'vat_nature_id' => $natures[$nature]],
                    [
                        'accounting_vats_id'  => $rule['vat']->id,
                        'purchase_account'    => $account,
                        'vat_account'         => $deductible,
                        'vat_account_autoliq' => $rule['autoliq'],
                        'manual_vat'          => $rule['manual'],
                    ]
                );
            }
        }
    }
}

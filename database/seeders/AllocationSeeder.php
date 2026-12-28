<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Accounting\AccountingVat;

/**
 * Codes de TVA de base (0, 5, 10, 20 %) et leurs affectations comptables.
 *
 * Une ligne de facture ne produit d'écriture que si elle trouve une affectation pour
 * son type et son code TVA (AccountingEntryService::getAllocationId) : chaque code
 * reçoit donc une affectation Vente (1), Achats (2) et Achat (stock) (5).
 *
 * Comptes du plan comptable général : point de départ à faire valider par
 * l'expert-comptable de chaque société déployée.
 */
class AllocationSeeder extends Seeder
{
    /** Compte de TVA collectée par taux (ventes). */
    private const SALES_VAT_ACCOUNTS = [0 => '445700', 5 => '445711', 10 => '445712', 20 => '445713'];

    /** TVA déductible sur autres biens et services (achats). */
    public const PURCHASE_VAT_ACCOUNT = '445660';

    public const SALES_ACCOUNT = '701';

    public const PURCHASE_ACCOUNT = '601';

    public function run()
    {
        $rows = [];

        foreach (self::SALES_VAT_ACCOUNTS as $rate => $salesVatAccount) {
            // Code créé explicitement : la factory tire un code et un taux au hasard,
            // indépendamment l'un de l'autre (« TVA5 » pouvait valoir 20 %).
            $vat    = AccountingVat::create(['code' => 'TVA' . $rate, 'label' => 'TVA' . $rate, 'rate' => $rate]);
            $suffix = str_pad((string) $rate, 2, '0', STR_PAD_LEFT);

            $rows[] = [
                'account'            => '7070' . $suffix,
                'label'              => SeedLocale::text('allocations.sale_' . $rate),
                'accounting_vats_id' => $vat->id,
                'vat_account'        => $salesVatAccount,
                'code_account'       => self::SALES_ACCOUNT,
                'type_imputation'    => 1,
            ];
            $rows[] = [
                'account'            => '6070' . $suffix,
                'label'              => SeedLocale::text('allocations.purchase_' . $rate),
                'accounting_vats_id' => $vat->id,
                'vat_account'        => self::PURCHASE_VAT_ACCOUNT,
                'code_account'       => self::PURCHASE_ACCOUNT,
                'type_imputation'    => 2,
            ];
            $rows[] = [
                'account'            => '6010' . $suffix,
                'label'              => SeedLocale::text('allocations.purchase_stock_' . $rate),
                'accounting_vats_id' => $vat->id,
                'vat_account'        => self::PURCHASE_VAT_ACCOUNT,
                'code_account'       => self::PURCHASE_ACCOUNT,
                'type_imputation'    => 5,
            ];
        }

        DB::table('accounting_allocations')->insert($rows);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Accounting\AccountingAllocation;
use App\Models\Accounting\AccountingVat;
use Database\Seeders\AllocationSeeder;
use Database\Seeders\VatMatrixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Une ligne de facture sans affectation pour son type et son code TVA n'a aucune
 * écriture (même avec une règle de matrice) : les seeders doivent en poser une par
 * type utilisé (Vente 1, Achats 2, Achat (stock) 5) et par code TVA.
 */
class AccountingAllocationSeederTest extends TestCase
{
    use RefreshDatabase;

    private const TYPES = [1, 2, 5];

    public function test_every_seeded_vat_code_has_a_sale_purchase_and_stock_purchase_allocation(): void
    {
        // Un code peut exister avant (créé par la base de test) : seuls ceux des seeders comptent.
        $before = AccountingVat::pluck('id');

        $this->seed(AllocationSeeder::class);
        $this->seed(VatMatrixSeeder::class);

        $vats = AccountingVat::whereNotIn('id', $before)->get();
        $this->assertCount(8, $vats);

        foreach ($vats as $vat) {
            $types = AccountingAllocation::where('accounting_vats_id', $vat->id)
                ->pluck('type_imputation')->map(fn ($t) => (int) $t)->sort()->values()->all();

            $this->assertSame(self::TYPES, $types, "Affectations du code {$vat->code}");
        }
    }

    public function test_purchase_allocations_use_deductible_vat(): void
    {
        $this->seed(AllocationSeeder::class);
        $this->seed(VatMatrixSeeder::class);

        $accounts = AccountingAllocation::whereIn('type_imputation', [2, 5])->pluck('vat_account')->unique()->values()->all();

        $this->assertSame([(int) AllocationSeeder::PURCHASE_VAT_ACCOUNT], array_map('intval', $accounts));
    }

    public function test_the_matrix_seeder_only_adds_missing_allocations(): void
    {
        $vat = AccountingVat::create(['code' => 'TVA0-UE', 'label' => 'Intracom', 'rate' => 0, 'en16931_category' => 'K']);
        $own = AccountingAllocation::create([
            'account' => 'X', 'label' => 'Compte du client', 'accounting_vats_id' => $vat->id,
            'vat_account' => '445999', 'code_account' => '707100', 'type_imputation' => 1,
        ]);
        AccountingAllocation::create([
            'account' => 'Y', 'label' => 'Achat du client', 'accounting_vats_id' => $vat->id,
            'vat_account' => '445661', 'code_account' => '602000', 'type_imputation' => 2,
        ]);

        $this->seed(VatMatrixSeeder::class);
        $count = AccountingAllocation::count();
        $this->seed(VatMatrixSeeder::class);

        $this->assertSame($count, AccountingAllocation::count(), 'Relancer le seeder ne crée rien');
        $this->assertSame('707100', (string) $own->fresh()->code_account);
        $this->assertSame(1, AccountingAllocation::where('accounting_vats_id', $vat->id)->where('type_imputation', 1)->count());

        $stock = AccountingAllocation::where('accounting_vats_id', $vat->id)->where('type_imputation', 5)->sole();
        $this->assertSame('602000', (string) $stock->code_account, 'Achat (stock) reprend les comptes Achats du code');
        $this->assertSame('445661', (string) $stock->vat_account);
    }
}

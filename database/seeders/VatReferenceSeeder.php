<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;
use App\Models\Accounting\VatRegime;
use App\Models\Accounting\VatNature;

/**
 * Vocabulaire initial des deux axes de la matrice de TVA : régimes (tiers) et
 * natures (ligne). Idempotent (firstOrCreate) : relançable sans doublon.
 * Les règles de la matrice elle-même restent à la main de l'administrateur.
 */
class VatReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $regimes = __('seeders.vat_regimes', [], SeedLocale::locale());
        foreach ($regimes as $code => $label) {
            VatRegime::firstOrCreate(['code' => $code], ['label' => $label]);
        }

        $natures = __('seeders.vat_natures', [], SeedLocale::locale());
        foreach ($natures as $code => $label) {
            VatNature::firstOrCreate(['code' => $code], ['label' => $label]);
        }
    }
}

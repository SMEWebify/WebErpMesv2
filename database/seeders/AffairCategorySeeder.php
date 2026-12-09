<?php

namespace Database\Seeders;

use App\Models\Workflow\AffairCategory;
use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;

/**
 * Catégories d'affaire d'exemple (instrumentation industrielle). Non appelé par
 * DatabaseSeeder : les catégories sont propres à chaque société et se créent
 * dans Méthodes → Catégories d'affaire. Pour les poser sur une instance :
 *   php artisan db:seed --class=AffairCategorySeeder
 * Idempotent : une catégorie déjà présente (même code) n'est pas modifiée.
 */
class AffairCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['code' => 'DEBIT',   'ordre' => 10],
            ['code' => 'PYRO',    'ordre' => 20],
            ['code' => 'ACCESS',  'ordre' => 30],
            ['code' => 'MECA',    'ordre' => 40],
            ['code' => 'SPECIAL', 'ordre' => 50],
        ];

        foreach ($categories as $category) {
            AffairCategory::firstOrCreate(['code' => $category['code']], $category + ['label' => SeedLocale::text('affair_categories.' . $category['code']), 'active' => true]);
        }
    }
}

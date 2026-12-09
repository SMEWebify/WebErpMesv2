<?php

namespace Tests\Feature;

use App\Models\Audit\AuditChecklist;
use App\Models\HumanResources\LeaveType;
use App\Models\Methods\MethodsUnits;
use Database\Seeders\AuditIso9001Seeder;
use Database\Seeders\Concerns\SeedLocale;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\MethodsUnitTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_locale_defaults_to_the_application_locale_and_is_normalised(): void
    {
        config(['app.seed_locale' => null, 'app.locale' => 'fr']);
        $this->assertSame('fr', SeedLocale::locale());

        config(['app.seed_locale' => 'fr_FR']);
        $this->assertSame('fr', SeedLocale::locale());

        config(['app.seed_locale' => 'EN-us']);
        $this->assertSame('en', SeedLocale::locale());
    }

    public function test_reference_labels_follow_the_seed_locale(): void
    {
        config(['app.seed_locale' => 'fr']);
        $this->seed([MethodsUnitTableSeeder::class, LeaveTypeSeeder::class]);

        $this->assertSame('Kilogramme', MethodsUnits::where('code', 'KG')->value('label'));
        $this->assertSame('Congés payés', LeaveType::where('code', 'CP')->value('label'));
    }

    public function test_english_is_used_for_a_language_without_translation(): void
    {
        config(['app.seed_locale' => 'de']);
        $this->seed([LeaveTypeSeeder::class, AuditIso9001Seeder::class]);

        $this->assertSame('Paid leave', LeaveType::where('code', 'CP')->value('label'));
        $this->assertTrue(AuditChecklist::where('title', 'Context of the organization')->exists());
    }

    /** Une clé ajoutée dans une langue doit l'être dans l'autre. */
    public function test_french_and_english_seed_texts_have_the_same_keys(): void
    {
        $keys = fn (string $locale) => array_keys(\Illuminate\Support\Arr::dot(require lang_path("$locale/seeders.php")));

        $this->assertEqualsCanonicalizing($keys('fr'), $keys('en'));

        foreach (glob(database_path('seeders/data/*.fr.php')) as $fr) {
            $this->assertFileExists(str_replace('.fr.php', '.en.php', $fr));
        }
    }
}

<?php

namespace Tests;

use App\Models\Admin\Factory as FactoryModel;
use App\Models\Accounting\AccountingVat;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Accounting\AccountingDelivery;
use App\Models\Methods\MethodsUnits;
use App\Models\Times\TimesBanckHoliday;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le cache mémoire des jours fériés est statique : il survit au rollback
        // de RefreshDatabase et un test hériterait sinon des fériés du précédent.
        TimesBanckHoliday::clearCache();

        // Prevent Vite from throwing ViteManifestNotFoundException when
        // public/build/manifest.json doesn't exist (e.g. CI without npm build).
        $this->withoutVite();

        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath::class,
            \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        ]);

        if (!FactoryModel::query()->exists()) {
            FactoryModel::create(['name' => 'Test Factory']);
        }
        if (!AccountingVat::exists()) {
            AccountingVat::factory()->create();
        }
        if (!AccountingPaymentConditions::exists()) {
            AccountingPaymentConditions::factory()->create();
        }
        if (!AccountingPaymentMethod::exists()) {
            AccountingPaymentMethod::factory()->create();
        }
        if (!AccountingDelivery::exists()) {
            AccountingDelivery::factory()->create();
        }
        if (!MethodsUnits::exists()) {
            MethodsUnits::factory()->create();
        }
    }

    protected function tearDown(): void
    {
        // Le dépôt de pré-commandes et la lecture IA des plans posent
        // set_time_limit() pour une requête web ; dans le processus unique de
        // PHPUnit, cette limite courrait sinon jusqu'à la fin de la suite.
        @set_time_limit(0);

        parent::tearDown();
    }

    /**
     * Appel par jeton d'API (Sanctum) : utilisateur qui a les droits de toutes les
     * capacités (config/api_tokens.php), jeton « * » par défaut.
     */
    protected function authenticateApiUser(array $abilities = ['*'], ?User $user = null): User
    {
        $user ??= User::factory()->create();

        $permissions = collect(config('api_tokens.abilities'))->pluck('permission')->filter()->unique();
        foreach ($permissions as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo($permissions->all());

        \Laravel\Sanctum\Sanctum::actingAs($user, $abilities);

        return $user;
    }
}

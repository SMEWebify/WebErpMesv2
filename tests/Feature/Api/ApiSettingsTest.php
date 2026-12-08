<?php

namespace Tests\Feature\Api;

use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Admin\Factory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Données de référence par jeton (settings:read) : entreprise utilisatrice, conditions
 * et modes de règlement. Coordonnées bancaires réservées au droit Factures.
 */
class ApiSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function factory(): Factory
    {
        Factory::query()->delete();

        return Factory::create([
            'name' => 'Tôlerie Test', 'address' => '1 rue de la Forge', 'zipcode' => '35000', 'city' => 'Rennes',
            'country' => 'France', 'siren' => '123456789', 'nat_regis_num' => '12345678900012',
            'vat_num' => 'FR32123456789', 'share_capital' => '10000', 'curency' => 'EUR',
            'iban' => 'FR7630001007941234567890185', 'bic' => 'BDFEFRPPXXX',
        ]);
    }

    public function test_the_company_is_read_without_bank_details_by_default(): void
    {
        $this->factory();
        Sanctum::actingAs(User::factory()->create(), ['settings:read']);

        $data = $this->getJson(route('api.settings.company'))->assertOk()->json('data');

        $this->assertSame('Tôlerie Test', $data['name']);
        $this->assertSame('123456789', $data['siren']);
        $this->assertSame('12345678900012', $data['national_registration_number']);
        $this->assertSame('FR32123456789', $data['vat_number']);
        $this->assertSame('EUR', $data['currency']);
        $this->assertArrayNotHasKey('bank', $data);
        $this->assertArrayNotHasKey('logo_base64', $data);
        $this->assertArrayNotHasKey('pdf_custom_css', $data);
    }

    public function test_bank_details_need_the_invoices_permission(): void
    {
        $this->factory();
        $user = User::factory()->create();
        Permission::firstOrCreate(['name' => 'invoices-menu', 'guard_name' => 'web']);
        $user->givePermissionTo('invoices-menu');
        Sanctum::actingAs($user, ['settings:read']);

        $bank = $this->getJson(route('api.settings.company'))->assertOk()->json('data.bank');

        $this->assertSame('FR7630001007941234567890185', $bank['iban']);
        $this->assertSame('BDFEFRPPXXX', $bank['bic']);
    }

    public function test_a_missing_logo_file_is_null_not_an_error(): void
    {
        $factory = $this->factory();
        $factory->forceFill(['picture' => 'introuvable.png'])->save();
        Sanctum::actingAs(User::factory()->create(), ['settings:read']);

        $data = $this->getJson(route('api.settings.company', ['with_logo' => 1]))->assertOk()->json('data');

        $this->assertNull($data['logo_url']);
        $this->assertNull($data['logo_base64']);
    }

    public function test_payment_conditions_and_methods_are_listed_default_first(): void
    {
        AccountingPaymentConditions::query()->delete();
        AccountingPaymentMethod::query()->delete();
        AccountingPaymentConditions::create(['code' => 'COMPTANT', 'label' => 'Comptant', 'number_of_month' => 0, 'number_of_day' => 0, 'month_end' => 2, 'default' => 0]);
        $default = AccountingPaymentConditions::create(['code' => '30FM', 'label' => '30 jours fin de mois', 'number_of_month' => 0, 'number_of_day' => 30, 'month_end' => 1, 'default' => 1]);
        AccountingPaymentMethod::create(['code' => 'CHQ', 'label' => 'Chèque', 'code_account' => '5112', 'default' => 0]);
        AccountingPaymentMethod::create(['code' => 'VIR', 'label' => 'Virement', 'code_account' => '512', 'default' => 1]);
        Sanctum::actingAs(User::factory()->create(), ['settings:read']);

        $conditions = $this->getJson(route('api.settings.payment-conditions'))->assertOk()->json('data');
        $this->assertSame($default->id, $conditions[0]['id']);
        $this->assertTrue($conditions[0]['month_end']);
        $this->assertTrue($conditions[0]['default']);
        $this->assertSame(30, $conditions[0]['number_of_day']);
        $this->assertFalse($conditions[1]['month_end']);

        $methods = $this->getJson(route('api.settings.payment-methods'))->assertOk()->json('data');
        $this->assertSame(['VIR', 'CHQ'], array_column($methods, 'code'));
        $this->assertArrayNotHasKey('code_account', $methods[0]);
    }

    public function test_another_ability_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['quotes:read']);

        $this->getJson(route('api.settings.company'))->assertForbidden();
        $this->getJson(route('api.settings.payment-conditions'))->assertForbidden();
    }
}

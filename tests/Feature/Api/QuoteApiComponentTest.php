<?php

namespace Tests\Feature\Api;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\User;
use App\Services\Quotes\QuoteMargin;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Ligne matière (nomenclature) d'un devis reçu par l'API : le logiciel de
 * chiffrage ne connaît pas les codes article du client, l'ERP retrouve la tôle
 * par matière, épaisseur et format. Jamais bloquant.
 */
class QuoteApiComponentTest extends TestCase
{
    use RefreshDatabase;

    private Companies $company;
    private MethodsServices $sheetService;
    private Products $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->company = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $this->company->id]);
        CompaniesAddresses::factory()->create(['companies_id' => $this->company->id]);

        $this->sheetService = MethodsServices::factory()->create(['code' => 'MAT-TOLE', 'type' => MethodsServices::TYPE_RAW_SHEET]);
        $family = MethodsFamilies::factory()->create(['methods_services_id' => $this->sheetService->id, 'nest_type' => 'sheet']);
        $this->sheet = Products::factory()->create([
            'code' => 'TL-S235-3000x1500-EP15', 'methods_families_id' => $family->id,
            'material' => 's235', 'thickness' => 15, 'x_size' => 3000, 'y_size' => 1500,
        ]);
        // Autre format et autre épaisseur de la même nuance : jamais retenus.
        Products::factory()->create([
            'code' => 'TL-S235-2500x1250-EP15', 'methods_families_id' => $family->id,
            'material' => 'S235', 'thickness' => 15, 'x_size' => 2500, 'y_size' => 1250,
        ]);
        Products::factory()->create([
            'code' => 'TL-S235-3000x1500-EP10', 'methods_families_id' => $family->id,
            'material' => 'S235', 'thickness' => 10, 'x_size' => 3000, 'y_size' => 1500,
        ]);
    }

    private function send(array $task): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('api.quote.store'), [
            'label'        => 'Platines',
            'companies_id' => $this->company->id,
            'accounting_payment_conditions_id' => \App\Models\Accounting\AccountingPaymentConditions::value('id'),
            'accounting_payment_methods_id'    => \App\Models\Accounting\AccountingPaymentMethod::value('id'),
            'accounting_deliveries_id'         => \App\Models\Accounting\AccountingDelivery::value('id'),
            'lines'        => [[
                'ordre' => 1, 'label' => 'Platine', 'qty' => 10, 'selling_price' => 150,
                'accounting_vats_id' => \App\Models\Accounting\AccountingVat::value('id'),
                'methods_units_id'   => \App\Models\Methods\MethodsUnits::value('id'),
                'tasks' => [array_replace([
                    'code' => 'MAT-TOLE', 'label' => 'Matière S235 ép. 15',
                    'qty' => 0.5, 'unit_cost' => 180, 'unit_price' => 216, 'unit_time' => 0, 'seting_time' => 0,
                    'material' => 'S235', 'thickness' => 15,
                    'component' => ['x_size' => 3000, 'y_size' => 1500],
                ], $task)],
            ]],
        ]);
    }

    /** Ligne d'article du catalogue de l'appelant (pièce bibliothèque), sans gamme. */
    private function sendLine(array $line): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('api.quote.store'), [
            'label'        => 'Visserie',
            'companies_id' => $this->company->id,
            'accounting_payment_conditions_id' => \App\Models\Accounting\AccountingPaymentConditions::value('id'),
            'accounting_payment_methods_id'    => \App\Models\Accounting\AccountingPaymentMethod::value('id'),
            'accounting_deliveries_id'         => \App\Models\Accounting\AccountingDelivery::value('id'),
            'lines'        => [array_replace([
                'ordre' => 1, 'code' => 'ISO4017-M8x20', 'label' => 'Vis H M8x20', 'qty' => 50, 'selling_price' => 0.12,
                'accounting_vats_id' => \App\Models\Accounting\AccountingVat::value('id'),
                'methods_units_id'   => \App\Models\Methods\MethodsUnits::value('id'),
            ], $line)],
        ]);
    }

    private function materialTask(): Task
    {
        return Task::where('code', 'MAT-TOLE')->sole();
    }

    public function test_the_sheet_is_found_by_material_thickness_and_format(): void
    {
        $this->send([])->assertCreated()->assertJsonMissingPath('warnings');

        $task = $this->materialTask();
        $this->assertSame($this->sheet->id, (int) $task->component_id);
        $this->assertSame(MethodsServices::TYPE_RAW_SHEET, (int) $task->type);
        $this->assertEqualsWithDelta(0.5, (float) $task->qty, 0.0001);
    }

    public function test_a_turned_format_and_another_spelling_still_match(): void
    {
        $this->send(['material' => ' S 235 ', 'component' => ['x_size' => 1500, 'y_size' => 3000]])->assertCreated();

        $this->assertSame($this->sheet->id, (int) $this->materialTask()->component_id);
    }

    public function test_without_format_several_articles_leave_the_line_without_article(): void
    {
        $response = $this->send(['component' => ['code' => null]])->assertCreated();

        $this->assertNull($this->materialTask()->component_id);
        $this->assertCount(1, $response->json('warnings'));
        $this->assertStringContainsString('TL-S235-3000x1500-EP15', $response->json('warnings.0'));
    }

    public function test_an_unknown_sheet_is_never_blocking(): void
    {
        $response = $this->send(['material' => 'Inox 316L'])->assertCreated();

        $this->assertNull($this->materialTask()->component_id);
        $this->assertCount(1, $response->json('warnings'));
    }

    public function test_a_given_article_code_wins(): void
    {
        $this->send(['component' => ['code' => 'TL-S235-2500x1250-EP15']])->assertCreated();

        $this->assertSame(
            Products::where('code', 'TL-S235-2500x1250-EP15')->value('id'),
            (int) $this->materialTask()->component_id
        );
    }

    public function test_without_component_key_nothing_is_looked_up(): void
    {
        // Ancien appelant : « 1 par pièce », jamais une tôle entière par pièce.
        $this->send(['component' => null, 'qty' => 1])->assertCreated()->assertJsonMissingPath('warnings');

        $this->assertNull($this->materialTask()->component_id);
    }

    public function test_an_operation_never_gets_an_article(): void
    {
        MethodsServices::factory()->create(['code' => 'LASER', 'type' => MethodsServices::TYPE_PRODUCTIVE]);

        $this->send(['code' => 'LASER', 'label' => 'Laser'])->assertCreated()->assertJsonMissingPath('warnings');

        $this->assertNull(Task::where('code', 'LASER')->sole()->component_id);
    }

    public function test_a_sheet_fraction_loses_its_floating_point_noise(): void
    {
        // Nest4Quote envoie la fraction de tôle avec le bruit des flottants Python.
        $this->send(['qty' => 0.0019122254409999998])->assertCreated();

        $stored = \Illuminate\Support\Facades\DB::table('tasks')->where('code', 'MAT-TOLE')->value('qty');
        $this->assertSame(0.001912, round((float) $stored, 12));
    }

    public function test_a_sheet_fraction_is_bought_in_whole_sheets(): void
    {
        // 0,04 tôle par pièce × 10 pièces = 0,4 tôle → 1 tôle achetée, jamais 0.
        $task = new Task(['qty' => 0.04, 'planned_qty' => 10]);
        $this->assertSame(1, $task->purchaseQty());

        $task = new Task(['qty' => 0.3, 'planned_qty' => 10]);
        $this->assertSame(3, $task->purchaseQty(), '3,0000000001 ne devient pas 4');
    }

    public function test_a_supply_or_a_bar_given_by_code_is_linked(): void
    {
        // Nest4Quote : article bibliothèque associé à la pièce (Fourniture, qté
        // par pièce décimale) et barre en fraction, toutes deux par Réf. ERP.
        MethodsServices::factory()->create(['code' => 'FOURN', 'type' => MethodsServices::TYPE_SUPPLIES]);
        MethodsServices::factory()->create(['code' => 'MAT-TUBE', 'type' => MethodsServices::TYPE_RAW_PROFILE]);
        $screw = Products::factory()->create(['code' => 'ISO4017-M8x20']);
        $bar   = Products::factory()->create(['code' => 'TUB-RHS-40x20x2']);

        $this->send(['code' => 'FOURN', 'type' => MethodsServices::TYPE_SUPPLIES, 'label' => 'Vis H M8x20',
            'qty' => 1.5, 'unit_cost' => 0.12, 'unit_price' => 0.12, 'material' => null, 'thickness' => null,
            'component' => ['code' => 'ISO4017-M8x20']])->assertCreated()->assertJsonMissingPath('warnings');
        $supply = Task::where('code', 'FOURN')->sole();
        $this->assertSame($screw->id, (int) $supply->component_id);
        $this->assertEqualsWithDelta(1.5, (float) $supply->qty, 0.0001);

        Quotes::query()->delete();
        $this->send(['code' => 'MAT-TUBE', 'type' => MethodsServices::TYPE_RAW_PROFILE, 'label' => 'Matière tube',
            'qty' => 0.25, 'unit_cost' => 48, 'unit_price' => 60, 'material' => null, 'thickness' => null,
            'component' => ['code' => 'TUB-RHS-40x20x2']])->assertCreated()->assertJsonMissingPath('warnings');
        $this->assertSame($bar->id, (int) Task::where('code', 'MAT-TUBE')->sole()->component_id);
    }

    public function test_a_line_product_code_links_the_article(): void
    {
        $screw = Products::factory()->create(['code' => 'ISO4017-M8x20']);

        $this->sendLine(['product_code' => 'ISO4017-M8x20'])->assertCreated()->assertJsonMissingPath('warnings');

        $this->assertSame($screw->id, (int) Quotes::firstOrFail()->QuoteLines()->firstOrFail()->product_id);
    }

    public function test_an_unknown_line_product_code_is_never_blocking(): void
    {
        $response = $this->sendLine(['product_code' => 'INCONNU-42'])->assertCreated();

        $this->assertNull(Quotes::firstOrFail()->QuoteLines()->firstOrFail()->product_id);
        $this->assertCount(1, $response->json('warnings'));
        $this->assertStringContainsString('INCONNU-42', $response->json('warnings.0'));
    }

    public function test_a_line_code_alone_never_links_an_article(): void
    {
        // Le code de ligne reste un simple texte (pièces P-…, codes du CSV) : sans
        // product_code, rien n'est cherché, même si un article porte ce code.
        Products::factory()->create(['code' => 'ISO4017-M8x20']);

        $this->sendLine([])->assertCreated()->assertJsonMissingPath('warnings');

        $this->assertNull(Quotes::firstOrFail()->QuoteLines()->firstOrFail()->product_id);
    }

    public function test_the_margin_counts_the_sheet_share(): void
    {
        $this->send([])->assertCreated();

        $line = Quotes::firstOrFail()->QuoteLines()->firstOrFail();
        // 0,5 tôle × 180 € = 90 € de matière par pièce.
        $this->assertEqualsWithDelta(90, app(QuoteMargin::class)->unitCosts(collect([$line]))[$line->id] ?? 0, 0.01);
    }
}

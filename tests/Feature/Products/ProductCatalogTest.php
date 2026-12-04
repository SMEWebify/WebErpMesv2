<?php

namespace Tests\Feature\Products;

use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Products\Products;
use App\Models\User;
use App\Services\Products\CatalogCodes;
use App\Services\Products\CatalogReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Catalogues standard : mêmes codes que Nest4Quote (fixture partagée), le
 * catalogue propose et ne touche jamais un article existant.
 */
class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    private MethodsFamilies $sheetFamily;
    private MethodsFamilies $barFamily;
    private MethodsUnits $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        Permission::findOrCreate('products-menu');
        Permission::findOrCreate('products-edit');

        $this->unit = MethodsUnits::factory()->create();
        $service = MethodsServices::factory()->create(['type' => MethodsServices::TYPE_RAW_SHEET]);
        $this->sheetFamily = MethodsFamilies::factory()->create(['methods_services_id' => $service->id, 'nest_type' => 'sheet']);
        $this->barFamily = MethodsFamilies::factory()->create(['methods_services_id' => $service->id, 'nest_type' => 'bar']);

        $user = User::factory()->create();
        $user->givePermissionTo(['products-menu', 'products-edit']);
        $this->actingAs($user);
    }

    public function test_codes_match_the_fixture_shared_with_nest4quote(): void
    {
        $fx = json_decode(file_get_contents(base_path('tests/Fixtures/catalog-codes.json')), true);
        foreach ($fx['sheets'] as $s) {
            $this->assertSame($s['code'], CatalogCodes::sheet($s['material'], $s['thickness'], $s['x'], $s['y']));
        }
        foreach ($fx['tubes'] as $t) {
            $this->assertSame($t['code'], CatalogCodes::tube($t['material'], $t['ref']));
        }
    }

    public function test_the_reference_holds_materials_tubes_and_articles_with_codes(): void
    {
        $ref = app(CatalogReference::class);
        $this->assertNotSame('', $ref->version());
        $this->assertSame('S235', $ref->material('s235')['code']);
        $this->assertArrayHasKey('RHS-40x20x2', $ref->tubes());
        $this->assertNotEmpty($ref->articles());
        foreach ($ref->all()['materials'] as $m) {
            $this->assertNotEmpty($m['code'], "code manquant pour {$m['id']}");
        }
    }

    private function sheetSelection(): array
    {
        return ['material' => 's235', 'thicknesses' => [3], 'formats' => [['w' => 3000, 'h' => 1500], ['w' => 2500, 'h' => 1250]]];
    }

    public function test_the_preview_proposes_without_writing(): void
    {
        $rows = $this->postJson(route('products.catalog.json.preview'), ['kind' => 'sheet', 'selection' => $this->sheetSelection()])
            ->assertOk()->json('rows');

        $this->assertSame(['TOL-S235-3-3000x1500', 'TOL-S235-3-2500x1250'], array_column($rows, 'code'));
        $this->assertSame('new', $rows[0]['status']);
        $this->assertEqualsWithDelta(105.975, $rows[0]['attributes']['weight'], 0.001);
        $this->assertSame(0, Products::count());
    }

    public function test_existing_codes_and_customer_articles_are_never_touched(): void
    {
        $mine = Products::factory()->create(['code' => 'TOL-S235-3-3000x1500', 'label' => 'Ma tôle', 'purchased_price' => 99]);
        // Article du client, autre code, même tôle : signalé, pas recréé par défaut.
        Products::factory()->create(['code' => 'T3-2500', 'material' => 'S235 JR', 'thickness' => 3, 'x_size' => 1250, 'y_size' => 2500]);

        $rows = $this->postJson(route('products.catalog.json.preview'), ['kind' => 'sheet', 'selection' => $this->sheetSelection()])
            ->json('rows');
        $this->assertSame('exists', $rows[0]['status']);
        $this->assertSame('similar', $rows[1]['status']);
        $this->assertSame('T3-2500', $rows[1]['existing_code']);

        $res = $this->postJson(route('products.catalog.json.store'), [
            'kind' => 'sheet', 'selection' => $this->sheetSelection(),
            'codes' => ['TOL-S235-3-3000x1500'], 'family_id' => $this->sheetFamily->id, 'unit_id' => $this->unit->id,
        ])->assertOk();

        $this->assertSame([], $res->json('created'));
        $this->assertSame(['TOL-S235-3-3000x1500'], $res->json('skipped'));
        $this->assertSame('Ma tôle', $mine->fresh()->label);
        $this->assertEquals(99, $mine->fresh()->purchased_price);
    }

    public function test_a_sheet_is_created_in_a_sheet_family_with_its_geometry(): void
    {
        $this->postJson(route('products.catalog.json.store'), [
            'kind' => 'sheet', 'selection' => $this->sheetSelection(),
            'codes' => ['TOL-S235-3-3000x1500'], 'family_id' => $this->sheetFamily->id, 'unit_id' => $this->unit->id,
            'with_prices' => true,
        ])->assertOk()->assertJsonPath('created', ['TOL-S235-3-3000x1500']);

        $p = Products::where('code', 'TOL-S235-3-3000x1500')->sole();
        $this->assertSame('S235 JR', $p->material);
        $this->assertEquals(3, $p->thickness);
        $this->assertEquals(3000, $p->x_size);
        $this->assertEquals(1500, $p->y_size);
        $this->assertSame($this->sheetFamily->id, (int) $p->methods_families_id);
        $this->assertSame($this->sheetFamily->methods_services_id, (int) $p->methods_services_id);
        $this->assertGreaterThan(0, (float) $p->purchased_price);
        $this->assertSame(1, Products::count(), 'seul le code coché est créé');
    }

    public function test_a_sheet_needs_a_sheet_nesting_family(): void
    {
        $this->postJson(route('products.catalog.json.store'), [
            'kind' => 'sheet', 'selection' => $this->sheetSelection(),
            'codes' => ['TOL-S235-3-3000x1500'], 'family_id' => $this->barFamily->id, 'unit_id' => $this->unit->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('family_id');

        $this->assertSame(0, Products::count());
    }

    public function test_tubes_carry_the_material_in_their_code_and_a_bar_profile(): void
    {
        $selection = ['material' => 's355', 'refs' => ['RHS-40x20x2', 'CHS-21.3x2.6'], 'bar_length' => 6000];
        $this->postJson(route('products.catalog.json.store'), [
            'kind' => 'tube', 'selection' => $selection,
            'codes' => ['TUB-S355-RHS-40x20x2', 'TUB-S355-CHS-21.3x2.6'],
            'family_id' => $this->barFamily->id, 'unit_id' => $this->unit->id,
        ])->assertOk();

        $rhs = Products::where('code', 'TUB-S355-RHS-40x20x2')->sole();
        $this->assertEquals(6000, $rhs->x_size);
        $this->assertEquals(40, $rhs->y_size);
        $this->assertEquals(20, $rhs->z_size);
        $this->assertEquals(2, $rhs->thickness);
        $this->assertEquals(0, (float) $rhs->purchased_price, 'prix indicatif seulement sur demande');

        $chs = Products::where('code', 'TUB-S355-CHS-21.3x2.6')->sole();
        $this->assertEquals(21.3, $chs->diameter);
        $this->assertNull($chs->y_size);
    }

    public function test_fasteners_keep_their_standard_reference(): void
    {
        $ref = array_key_first(app(CatalogReference::class)->articles());
        $family = MethodsFamilies::factory()->create();

        $this->postJson(route('products.catalog.json.store'), [
            'kind' => 'article', 'selection' => ['refs' => [$ref]],
            'codes' => [$ref], 'family_id' => $family->id, 'unit_id' => $this->unit->id,
        ])->assertOk()->assertJsonPath('created', [$ref]);
    }

    public function test_the_screen_needs_products_edit(): void
    {
        $reader = User::factory()->create();
        $reader->givePermissionTo('products-menu');
        $this->actingAs($reader);

        $this->get(route('products.catalog'))->assertForbidden();
        $this->postJson(route('products.catalog.json.store'), [])->assertForbidden();
    }
}

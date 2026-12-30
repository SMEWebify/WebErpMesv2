<?php

namespace Tests\Feature\Products;

use App\Models\Methods\MethodsFamilies;
use App\Models\Products\Products;
use App\Models\User;
use App\Services\Products\MaterialKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Nest4Quote envoie le code de la matière (« 304L »), le catalogue standard
 * écrit son nom (« Inox 304L ») : les deux doivent se rapprocher.
 */
class MaterialKeyTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    public function test_code_and_name_of_a_reference_material_share_the_same_key(): void
    {
        $this->assertSame(MaterialKey::of('304L'), MaterialKey::of('Inox 304L'));
        $this->assertSame(MaterialKey::of('304L'), MaterialKey::of(' inox 304 l '));
        $this->assertSame(MaterialKey::of('S235'), MaterialKey::of('S235 JR'));
        $this->assertNotSame(MaterialKey::of('304L'), MaterialKey::of('316L'));
    }

    public function test_a_material_outside_the_reference_is_compared_as_written(): void
    {
        $this->assertSame('hardox450', MaterialKey::of('Hardox 450'));
        $this->assertSame('', MaterialKey::of(null));
    }

    public function test_the_query_finds_every_spelling_of_the_material(): void
    {
        MethodsFamilies::factory()->create();
        $catalog = Products::factory()->create(['material' => 'Inox 304L']);
        $client  = Products::factory()->create(['material' => '304 L']);
        Products::factory()->create(['material' => 'Inox 316L']);

        $ids = MaterialKey::constrain(Products::query(), 'products.material', '304L')->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$catalog->id, $client->id], $ids);
        $this->assertSame([], MaterialKey::constrain(Products::query(), 'products.material', '')->pluck('id')->all());
    }

    public function test_bar_stock_carries_the_key_used_by_the_nesting_screen(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
        $family = MethodsFamilies::factory()->create(['nest_type' => 'bar']);
        Products::factory()->create([
            'code' => 'TUB-304L-RHS-120x60x5', 'methods_families_id' => $family->id,
            'material' => 'Inox 304L', 'x_size' => 6000, 'y_size' => 120, 'z_size' => 60, 'diameter' => null,
        ]);

        $row = collect($this->actingAs(User::factory()->create())
            ->getJson(route('nesting.bar-stock'))
            ->assertOk()
            ->json())->firstWhere('code', 'TUB-304L-RHS-120x60x5');

        $this->assertSame(MaterialKey::of('304L'), $row['material_key']);
    }
}

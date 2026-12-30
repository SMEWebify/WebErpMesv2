<?php

namespace Tests\Feature\Planning;

use App\Models\Planning\SubAssembly;
use App\Models\Planning\SubAssemblyDetail;
use App\Models\User;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use App\Services\Planning\SubAssemblyTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 3 du chantier nomenclature multi-niveau — endpoints JSON.
 *
 * Teste storeSubAssemblyJson (mode ad hoc + garde-fou profondeur) et treeJson
 * (arborescence depuis une racine documentaire). Reste court : le service
 * SubAssemblyTree a ses propres tests unitaires (SubAssemblyTreeTest), ici on
 * vérifie seulement le branchement côté API.
 */
class TaskManageSubAssemblyApiTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
    }

    private function quoteLine(): QuoteLines
    {
        // statu = 1 : devis modifiable (abortIfDocumentLocked ne lève pas).
        $quote = Quotes::factory()->create(['statu' => 1]);
        return QuoteLines::factory()->create(['quotes_id' => $quote->id]);
    }

    private function storeUrl(QuoteLines $line): string
    {
        return route('task.manage.json.subassembly.store', [
            'id_type' => 'quote_lines_id',
            'id_page' => $line->quotes_id,
            'id_line' => $line->id,
        ]);
    }

    public function test_an_ad_hoc_sub_assembly_can_be_stored_without_child_id(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->quoteLine();

        $response = $this->postJson($this->storeUrl($line), [
            'ordre'      => 10,
            'child_id'   => null,
            'code'       => 'EXT-0001',
            'label'      => 'Sous-ensemble importé',
            'qty'        => 1,
            'unit_cost'  => 12.5,
            'unit_price' => 18.0,
            'origin'     => '8',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('sub_assembly.child_id', null);
        $response->assertJsonPath('sub_assembly.code', 'EXT-0001');
        $response->assertJsonPath('sub_assembly.label', 'Sous-ensemble importé');
        $response->assertJsonPath('sub_assembly.unit_cost', 12.5);
        $response->assertJsonPath('sub_assembly.origin', '8');
        $response->assertJsonPath('sub_assembly.has_children', false);
    }

    public function test_a_sub_assembly_without_child_id_and_without_label_is_refused(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->quoteLine();

        $this->postJson($this->storeUrl($line), [
            'ordre'      => 10,
            'child_id'   => null,
            'qty'        => 1,
            'unit_price' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors('label');
    }

    public function test_depth_limit_blocks_creation_beyond_max_depth(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->quoteLine();

        // Construit une chaîne de profondeur = MAX_DEPTH, puis essaie d'ajouter
        // un enfant → doit être refusé en 422.
        $root = SubAssembly::create([
            'ordre' => 10,
            'quote_lines_id' => $line->id,
            'label' => 'Niveau 1',
            'qty' => 1,
            'unit_price' => 0,
        ]);
        $parent = $root;
        for ($level = 2; $level <= SubAssemblyTree::MAX_DEPTH; $level++) {
            $parent = SubAssembly::create([
                'ordre' => 10,
                'sub_assembly_id' => $parent->id,
                'label' => "Niveau {$level}",
                'qty' => 1,
                'unit_price' => 0,
            ]);
        }

        // Tentative de création d'un (MAX_DEPTH + 1)ᵉ niveau.
        $response = $this->postJson(route('task.manage.json.subassembly.store', [
            'id_type' => 'sub_assembly_id',
            'id_page' => $line->quotes_id,
            'id_line' => $parent->id,
        ]), [
            'ordre'      => 10,
            'label'      => 'Niveau trop profond',
            'qty'        => 1,
            'unit_price' => 0,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('sub_assembly_id');
    }

    public function test_tree_json_returns_the_full_arborescence_from_a_document_root(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->quoteLine();

        $root = SubAssembly::create([
            'ordre' => 10,
            'quote_lines_id' => $line->id,
            'label' => 'Assemblage racine',
            'qty' => 1,
            'unit_price' => 0,
        ]);
        $level2 = SubAssembly::create([
            'ordre' => 10,
            'sub_assembly_id' => $root->id,
            'label' => 'Sous-assemblage',
            'qty' => 1,
            'unit_price' => 0,
        ]);
        SubAssembly::create([
            'ordre' => 10,
            'sub_assembly_id' => $level2->id,
            'label' => 'Petite pièce',
            'qty' => 1,
            'unit_price' => 0,
        ]);

        $response = $this->getJson(route('task.manage.json.tree', [
            'id_type' => 'quote_lines_id',
            'id_page' => $line->quotes_id,
            'id_line' => $line->id,
        ]));

        $response->assertOk();
        $response->assertJsonPath('root.type', 'quote_lines_id');
        $response->assertJsonPath('root.id', $line->id);
        $response->assertJsonCount(1, 'nodes');
        $response->assertJsonPath('nodes.0.id', $root->id);
        $response->assertJsonPath('nodes.0.has_children', true);
        $response->assertJsonPath('nodes.0.children.0.id', $level2->id);
        $response->assertJsonPath('nodes.0.children.0.has_children', true);
        $response->assertJsonPath('nodes.0.children.0.children.0.has_children', false);
    }

    public function test_tree_json_refuses_a_sub_assembly_context(): void
    {
        $this->actingAs(User::factory()->create());

        // La vue arbre ne se construit que depuis une racine documentaire.
        // Depuis un contexte sub_assembly_id, il faut d'abord remonter à la racine.
        $this->getJson(route('task.manage.json.tree', [
            'id_type' => 'sub_assembly_id',
            'id_page' => 1,
            'id_line' => 1,
        ]))->assertStatus(422);
    }

    // -------------------------------------------------------------------------
    // Phase 6 : détails techniques (SubAssemblyDetail)
    // -------------------------------------------------------------------------

    public function test_store_persists_the_technical_detail_when_provided(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->quoteLine();

        $response = $this->postJson($this->storeUrl($line), [
            'ordre'      => 10,
            'label'      => 'Pièce A',
            'ind'        => 'B',
            'qty'        => 1,
            'unit_price' => 50,
            'detail'     => [
                'x_size'           => 150.5,
                'y_size'           => 80,
                'material'         => 'S235',
                'thickness'        => 5,
                'bend_count'       => 3,
                'internal_comment' => 'À contrôler cote F',
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('sub_assembly.ind', 'B');
        $response->assertJsonPath('sub_assembly.detail.material', 'S235');
        $response->assertJsonPath('sub_assembly.detail.x_size', 150.5);
        $response->assertJsonPath('sub_assembly.detail.bend_count', 3);

        $sa = SubAssembly::whereNotNull('quote_lines_id')->firstOrFail();
        $detail = SubAssemblyDetail::where('sub_assemblies_id', $sa->id)->firstOrFail();
        $this->assertEquals(80, (float) $detail->y_size);
        $this->assertSame('À contrôler cote F', $detail->internal_comment);
    }

    public function test_store_without_detail_does_not_create_a_detail_row(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->quoteLine();

        $this->postJson($this->storeUrl($line), [
            'ordre'      => 10,
            'label'      => 'Pièce sans détail',
            'qty'        => 1,
            'unit_price' => 10,
        ])->assertCreated();

        $sa = SubAssembly::whereNotNull('quote_lines_id')->firstOrFail();
        $this->assertSame(0, SubAssemblyDetail::where('sub_assemblies_id', $sa->id)->count());
    }

    public function test_update_upserts_the_detail(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->quoteLine();

        // Création sans détail.
        $sa = SubAssembly::create([
            'ordre' => 10, 'quote_lines_id' => $line->id, 'label' => 'A',
            'qty' => 1, 'unit_price' => 0,
        ]);

        // Mise à jour qui amène un détail pour la première fois.
        $this->putJson(route('task.manage.json.subassembly.update', [
            'id_type' => 'quote_lines_id', 'id_page' => $line->quotes_id, 'id' => $sa->id,
        ]), [
            'ordre' => 10, 'label' => 'A', 'qty' => 1, 'unit_price' => 0,
            'detail' => ['material' => 'Inox', 'thickness' => 3],
        ])->assertOk();

        $detail = SubAssemblyDetail::where('sub_assemblies_id', $sa->id)->firstOrFail();
        $this->assertSame('Inox', $detail->material);
        $this->assertEquals(3, (float) $detail->thickness);

        // Nouvelle mise à jour : le détail existant est écrasé (updateOrCreate).
        $this->putJson(route('task.manage.json.subassembly.update', [
            'id_type' => 'quote_lines_id', 'id_page' => $line->quotes_id, 'id' => $sa->id,
        ]), [
            'ordre' => 10, 'label' => 'A', 'qty' => 1, 'unit_price' => 0,
            'detail' => ['material' => 'Alu', 'thickness' => 2.5],
        ])->assertOk();

        $this->assertSame(1, SubAssemblyDetail::where('sub_assemblies_id', $sa->id)->count());
        $this->assertSame('Alu', $detail->fresh()->material);
    }
}

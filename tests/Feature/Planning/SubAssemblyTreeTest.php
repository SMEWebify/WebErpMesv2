<?php

namespace Tests\Feature\Planning;

use App\Models\Planning\SubAssembly;
use App\Services\Planning\SubAssemblyTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 du chantier nomenclature multi-niveau — primitives de traversée.
 *
 * Toutes les chaînes respectent la convention : la racine seule porte la clé
 * document (`quote_lines_id` / `order_lines_id` / `products_id`), les enfants
 * ne portent QUE `sub_assembly_id`.
 */
class SubAssemblyTreeTest extends TestCase
{
    use RefreshDatabase;

    private SubAssemblyTree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tree = new SubAssemblyTree();
    }

    private function root(string $type, int $id, array $extra = []): SubAssembly
    {
        return SubAssembly::create(array_merge([
            'ordre' => 10,
            $type => $id,
            'qty' => 1,
            'unit_price' => 0,
        ], $extra));
    }

    private function child(int $parentId, array $extra = []): SubAssembly
    {
        return SubAssembly::create(array_merge([
            'ordre' => 10,
            'sub_assembly_id' => $parentId,
            'qty' => 1,
            'unit_price' => 0,
        ], $extra));
    }

    public function test_root_of_finds_the_document_of_a_direct_quote_line_child(): void
    {
        $root = $this->root('quote_lines_id', 42);

        $this->assertSame(
            ['type' => 'quote_lines_id', 'id' => 42],
            $this->tree->rootOf($root)
        );
    }

    public function test_root_of_finds_the_document_from_a_nested_sub_assembly(): void
    {
        $root = $this->root('order_lines_id', 7);
        $level2 = $this->child($root->id);
        $level3 = $this->child($level2->id);

        $this->assertSame(
            ['type' => 'order_lines_id', 'id' => 7],
            $this->tree->rootOf($level3)
        );
    }

    public function test_root_of_handles_product_context(): void
    {
        $root = $this->root('products_id', 99);
        $level2 = $this->child($root->id);

        $this->assertSame(
            ['type' => 'products_id', 'id' => 99],
            $this->tree->rootOf($level2)
        );
    }

    public function test_root_of_returns_null_for_an_orphan_chain(): void
    {
        // Chaîne qui ne remonte à aucun document : donnée corrompue qu'on
        // doit détecter sans crasher.
        $orphan = SubAssembly::create([
            'ordre' => 10,
            'qty' => 1,
            'unit_price' => 0,
        ]);

        $this->assertNull($this->tree->rootOf($orphan));
    }

    public function test_depth_of_is_one_for_a_root_child(): void
    {
        $root = $this->root('quote_lines_id', 1);
        $this->assertSame(1, $this->tree->depthOf($root));
    }

    public function test_depth_of_counts_each_nested_level(): void
    {
        $root = $this->root('quote_lines_id', 1);
        $level2 = $this->child($root->id);
        $level3 = $this->child($level2->id);
        $level4 = $this->child($level3->id);

        $this->assertSame(2, $this->tree->depthOf($level2));
        $this->assertSame(3, $this->tree->depthOf($level3));
        $this->assertSame(4, $this->tree->depthOf($level4));
    }

    public function test_assert_no_cycle_accepts_null_parent(): void
    {
        $sa = $this->root('quote_lines_id', 1);
        $this->tree->assertNoCycle(null, $sa->id); // doit passer
        $this->assertTrue(true);
    }

    public function test_assert_no_cycle_refuses_self_parenting(): void
    {
        $sa = $this->root('quote_lines_id', 1);

        $this->expectException(\DomainException::class);
        $this->tree->assertNoCycle($sa->id, $sa->id);
    }

    public function test_assert_no_cycle_refuses_a_parent_that_descends_from_the_child(): void
    {
        // Chaîne : A → B → C. On veut rattacher A sous C → cycle.
        $a = $this->root('quote_lines_id', 1);
        $b = $this->child($a->id);
        $c = $this->child($b->id);

        $this->expectException(\DomainException::class);
        $this->tree->assertNoCycle($c->id, $a->id);
    }

    public function test_assert_no_cycle_passes_for_an_unrelated_parent(): void
    {
        $a = $this->root('quote_lines_id', 1);
        $other = $this->root('quote_lines_id', 2);

        $this->tree->assertNoCycle($other->id, $a->id);
        $this->assertTrue(true);
    }

    public function test_children_count_for_returns_zero_for_a_leaf(): void
    {
        $root = $this->root('quote_lines_id', 1);

        $counts = $this->tree->childrenCountFor([$root->id]);

        $this->assertSame([$root->id => 0], $counts);
    }

    public function test_children_count_for_counts_direct_children_only(): void
    {
        $root = $this->root('quote_lines_id', 1);
        $child1 = $this->child($root->id);
        $child2 = $this->child($root->id);
        $this->child($child1->id); // petit-enfant de root — ne compte pas
        $this->child($child1->id);

        $counts = $this->tree->childrenCountFor([$root->id, $child1->id, $child2->id]);

        $this->assertSame([
            $root->id   => 2, // child1 + child2
            $child1->id => 2, // deux petits-enfants
            $child2->id => 0,
        ], $counts);
    }

    public function test_children_count_for_returns_empty_on_empty_input(): void
    {
        $this->assertSame([], $this->tree->childrenCountFor([]));
    }

    public function test_root_children_lists_direct_children_of_a_document(): void
    {
        $root1 = $this->root('quote_lines_id', 1, ['ordre' => 20]);
        $root2 = $this->root('quote_lines_id', 1, ['ordre' => 10]);
        $this->child($root1->id); // enfant d'un sous-ensemble racine, pas du document
        $this->root('order_lines_id', 1); // autre document

        $children = $this->tree->rootChildren('quote_lines_id', 1);

        // Deux sous-ensembles racines, triés par ordre.
        $this->assertCount(2, $children);
        $this->assertSame($root2->id, $children->first()->id);
        $this->assertSame($root1->id, $children->last()->id);
    }

    public function test_root_children_refuses_an_unknown_root_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->tree->rootChildren('sub_assembly_id', 42);
    }

    public function test_descendant_ids_returns_all_levels_in_one_query(): void
    {
        // Chaîne : line 1 → A → B → C ; line 2 → D (indépendant).
        $a = $this->root('quote_lines_id', 1);
        $b = $this->child($a->id);
        $c = $this->child($b->id);
        $d = $this->root('quote_lines_id', 2);

        $ids = $this->tree->descendantIds('quote_lines_id', [1]);
        sort($ids);
        $expected = [$a->id, $b->id, $c->id];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertNotContains($d->id, $ids);
    }

    public function test_descendant_ids_handles_multiple_roots_in_batch(): void
    {
        // Appel batch avec 2 racines : les 2 arbres sont ramenés en une seule requête.
        $a = $this->root('quote_lines_id', 1);
        $a2 = $this->child($a->id);
        $b = $this->root('quote_lines_id', 2);

        $ids = $this->tree->descendantIds('quote_lines_id', [1, 2]);
        sort($ids);
        $expected = [$a->id, $a2->id, $b->id];
        sort($expected);
        $this->assertSame($expected, $ids);
    }

    public function test_descendant_ids_returns_empty_for_no_roots(): void
    {
        $this->assertSame([], $this->tree->descendantIds('quote_lines_id', []));
    }

    public function test_descendant_ids_ignores_soft_deleted_nodes(): void
    {
        $a = $this->root('quote_lines_id', 1);
        $b = $this->child($a->id);
        $b->delete();

        $ids = $this->tree->descendantIds('quote_lines_id', [1]);
        $this->assertContains($a->id, $ids);
        $this->assertNotContains($b->id, $ids);
    }

    public function test_descendant_summary_counts_and_depths_per_root(): void
    {
        // Ligne 1 : A → B → C (3 niveaux)
        $a1 = $this->root('quote_lines_id', 1);
        $b1 = $this->child($a1->id);
        $this->child($b1->id);
        // Ligne 2 : D seul (1 niveau)
        $this->root('quote_lines_id', 2);
        // Ligne 3 : rien
        $expected = [
            1 => ['count' => 3, 'depth' => 3],
            2 => ['count' => 1, 'depth' => 1],
            3 => ['count' => 0, 'depth' => 0],
        ];

        $summary = $this->tree->descendantSummary('quote_lines_id', [1, 2, 3]);
        $this->assertSame($expected, $summary);
    }
}

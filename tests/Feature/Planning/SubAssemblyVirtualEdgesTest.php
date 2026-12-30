<?php

namespace Tests\Feature\Planning;

use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Planning\DependencyGraph;
use App\Services\Planning\SubAssemblyTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 12 du chantier nomenclature multi-niveau — dépendances implicites.
 *
 * Un assemblage parent (Soudure MIG/TIG sur la ligne) ne doit pas commencer
 * avant la fin des opérations des sous-ensembles qu'il consomme (Découpes
 * laser des pièces). Jusqu'à Phase 12, rien n'empêchait l'ordonnanceur de
 * planifier l'assemblage avant ses composants ni le Gantt de tracer la flèche
 * au mauvais endroit : `DependencyGraph` ne voyait que « l'opération
 * précédente » dans un tas mélangé des deux scopes.
 *
 * Les tests couvrent le service pur (virtualAssemblyEdges), le DependencyGraph
 * qui les consomme, et l'intégration dans l'endpoint du Gantt.
 */
class SubAssemblyVirtualEdgesTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    private SubAssemblyTree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tree = new SubAssemblyTree();
    }

    private function sa(array $attrs): SubAssembly
    {
        return SubAssembly::create(array_merge([
            'ordre'      => 10,
            'qty'        => 1,
            'unit_price' => 0,
        ], $attrs));
    }

    private function task(array $attrs): Task
    {
        return Task::factory()->create(array_merge([
            'quote_lines_id'  => null,
            'order_lines_id'  => null,
            'products_id'     => null,
            'sub_assembly_id' => null,
            'type'            => 1,
        ], $attrs));
    }

    // -------------------------------------------------------------------------
    // virtualAssemblyEdges — scenarios élémentaires
    // -------------------------------------------------------------------------

    public function test_a_single_level_sub_assembly_feeds_the_next_line_task(): void
    {
        $line = OrderLines::factory()->create();
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);

        $decoupe = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 10]);
        $soudure = $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $edges = $this->tree->virtualAssemblyEdges([$decoupe, $soudure]);

        $this->assertSame([
            ['from' => $decoupe->id, 'to' => $soudure->id],
        ], $edges);
    }

    public function test_the_last_task_of_the_sub_assembly_is_the_sink(): void
    {
        $line = OrderLines::factory()->create();
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);

        $first  = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 10]);
        $last   = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 20]);
        $parent = $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $edges = $this->tree->virtualAssemblyEdges([$first, $last, $parent]);

        // Seule la dernière opération du SA alimente le parent, pas la première.
        $this->assertSame([
            ['from' => $last->id, 'to' => $parent->id],
        ], $edges);
    }

    public function test_several_sub_assemblies_feed_the_same_parent_task(): void
    {
        $line = OrderLines::factory()->create();
        $saA = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);
        $saB = $this->sa(['order_lines_id' => $line->id, 'ordre' => 2]);

        $decoupeA = $this->task(['sub_assembly_id' => $saA->id, 'ordre' => 10]);
        $decoupeB = $this->task(['sub_assembly_id' => $saB->id, 'ordre' => 10]);
        $soudure  = $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $edges = $this->tree->virtualAssemblyEdges([$decoupeA, $decoupeB, $soudure]);

        $this->assertEqualsCanonicalizing([
            ['from' => $decoupeA->id, 'to' => $soudure->id],
            ['from' => $decoupeB->id, 'to' => $soudure->id],
        ], $edges);
    }

    public function test_a_sub_assembly_without_a_successor_at_parent_scope_produces_no_edge(): void
    {
        $line = OrderLines::factory()->create();
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 100]);

        // Rien à faire au niveau ligne après le SA : son puits est le point de sortie.
        $decoupe = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 10]);

        $edges = $this->tree->virtualAssemblyEdges([$decoupe]);

        $this->assertSame([], $edges);
    }

    public function test_a_nested_sub_assembly_propagates_its_sink_through_an_empty_parent(): void
    {
        $line = OrderLines::factory()->create();
        $saA = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);
        // SA sans tâche directe, contient un sous-SA qui en a une.
        $saB = $this->sa(['sub_assembly_id' => $saA->id, 'ordre' => 1]);

        $decoupe = $this->task(['sub_assembly_id' => $saB->id, 'ordre' => 10]);
        $soudure = $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $edges = $this->tree->virtualAssemblyEdges([$decoupe, $soudure]);

        // Le puits du SA A (vide) propage celui de B → B = decoupe ; une seule arête.
        $this->assertEqualsCanonicalizing([
            ['from' => $decoupe->id, 'to' => $soudure->id],
        ], $edges);
    }

    public function test_tasks_only_before_the_sub_assembly_are_not_consumers(): void
    {
        $line = OrderLines::factory()->create();
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 50]);

        // Tâche AVANT le SA au scope ligne : elle ne consomme pas le SA.
        $prepare = $this->task(['order_lines_id' => $line->id, 'ordre' => 10]);
        $decoupe = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 10]);

        $edges = $this->tree->virtualAssemblyEdges([$prepare, $decoupe]);

        $this->assertSame([], $edges);
    }

    // -------------------------------------------------------------------------
    // DependencyGraph — consomme les virtual edges, supprime le repli faux
    // -------------------------------------------------------------------------

    public function test_the_graph_uses_the_virtual_edge_instead_of_the_previous_operation(): void
    {
        $line = OrderLines::factory()->create();
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);

        $d1 = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 10]);
        $d2 = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 20]);
        $soudure = $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $tasks = Task::whereIn('id', [$d1->id, $d2->id, $soudure->id])->with('predecessorLinks')->get();
        $edges = $this->tree->virtualAssemblyEdges($tasks);
        $graph = DependencyGraph::fromTasks($tasks, $edges);

        // Soudure a UNE seule entrée : puits(SA) = d2, PAS « op. précédente » = d2 (coïncide ici)
        // mais surtout pas d1. Ici d2 est le dernier => même id, test implicite : exactement 1.
        $incoming = $graph->incoming($soudure->id);
        $this->assertCount(1, $incoming);
        $this->assertSame($d2->id, $incoming[0]->from);
    }

    public function test_the_graph_does_not_double_the_edge_when_virtual_coincides_with_previous(): void
    {
        $line = OrderLines::factory()->create();
        $sa = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);

        $decoupe = $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 10]);
        $soudure = $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $tasks = Task::whereIn('id', [$decoupe->id, $soudure->id])->with('predecessorLinks')->get();
        $edges = $this->tree->virtualAssemblyEdges($tasks);
        $graph = DependencyGraph::fromTasks($tasks, $edges);

        // Un seul lien, pas deux (virtuel + repli ordre).
        $this->assertCount(1, $graph->incoming($soudure->id));
    }

    // -------------------------------------------------------------------------
    // Endpoint Gantt : barres SA + flèches implicites rendues au front
    // -------------------------------------------------------------------------

    public function test_the_gantt_endpoint_returns_a_sub_assembly_bar_with_a_depth(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());

        $order = Orders::factory()->create(['statu' => 1]);
        $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'line_type' => 'article', 'qty' => 1]);
        $sa    = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1, 'code' => 'SA-001', 'label' => 'Platine']);
        $this->task(['sub_assembly_id' => $sa->id, 'ordre' => 10]);
        $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $data = $this->getJson(route('production.gantt.order', ['order_id' => $order->id]))
            ->assertOk()
            ->json('data');

        $saRow = collect($data)->firstWhere('id', 'sa_' . $sa->id);
        $this->assertNotNull($saRow, 'La barre du sous-ensemble doit figurer dans le Gantt.');
        $this->assertSame(1, $saRow['depth']);
        $this->assertStringContainsString('SA-001', $saRow['label']);
        $this->assertSame('ol_' . $line->id, $saRow['dependencies']);
    }

    public function test_the_parent_task_depends_on_the_sub_assembly_sink_in_the_gantt_arrows(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        $this->actingAs(User::factory()->create());

        $order = Orders::factory()->create(['statu' => 1]);
        $line  = OrderLines::factory()->create(['orders_id' => $order->id, 'line_type' => 'article', 'qty' => 1]);
        $saA = $this->sa(['order_lines_id' => $line->id, 'ordre' => 1]);
        $saB = $this->sa(['order_lines_id' => $line->id, 'ordre' => 2]);

        $decoupeA = $this->task(['sub_assembly_id' => $saA->id, 'ordre' => 10]);
        $decoupeB = $this->task(['sub_assembly_id' => $saB->id, 'ordre' => 10]);
        $soudure  = $this->task(['order_lines_id' => $line->id, 'ordre' => 100]);

        $data = $this->getJson(route('production.gantt.order', ['order_id' => $order->id]))
            ->assertOk()
            ->json('data');

        $soudureRow = collect($data)->firstWhere('id', 'task_' . $soudure->id);
        $this->assertNotNull($soudureRow);

        // La soudure doit dépendre des DEUX puits de SA, pas de la ligne ni d'un seul.
        $deps = array_filter(array_map('trim', explode(',', $soudureRow['dependencies'])));
        $this->assertEqualsCanonicalizing([
            'task_' . $decoupeA->id,
            'task_' . $decoupeB->id,
        ], $deps);
    }
}

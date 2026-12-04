<?php

namespace Tests\Feature\Planning;

use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1 du chantier nomenclature multi-niveau — socle de schéma.
 *
 * Ne teste que la migration elle-même : les colonnes additives sont en place et la
 * contrainte NOT NULL sur `sub_assemblies.child_id` a bien sauté. Les règles
 * métier (profondeur max, anti-cycle, propagation de la racine, lecture seule
 * cross-contexte) viendront avec SubAssemblyTree en Phase 2.
 */
class SubAssemblyAdHocMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_sub_assembly_without_child_id_can_be_stored(): void
    {
        $sa = SubAssembly::create([
            'ordre'       => 10,
            'quote_lines_id' => 1,
            'child_id'    => null,
            'code'        => 'EXT-0001',
            'label'       => 'Sous-ensemble importé sans article catalogue',
            'qty'         => 1,
            'unit_cost'   => 12.5,
            'unit_price'  => 18.0,
            'origin'      => '8',
        ]);

        $this->assertNotNull($sa->id);
        $this->assertNull($sa->fresh()->child_id);
        $this->assertSame('EXT-0001', $sa->fresh()->code);
        $this->assertSame('Sous-ensemble importé sans article catalogue', $sa->fresh()->label);
        $this->assertEquals(12.5, (float) $sa->fresh()->unit_cost);
        $this->assertSame('8', $sa->fresh()->origin);
    }

    public function test_a_sub_assembly_can_be_nested_under_another_one(): void
    {
        // Convention (voir ProductCatalogAccess::subAssemblyIsProduct, section
        // « Trames de devis » du CLAUDE.md) : seule la racine porte la clé document,
        // les enfants ne portent QUE sub_assembly_id.
        $parent = SubAssembly::create([
            'ordre' => 10,
            'quote_lines_id' => 1,
            'code'  => 'ASM-PARENT',
            'label' => 'Assemblage parent',
            'qty'   => 1,
            'unit_price' => 0,
        ]);

        $child = SubAssembly::create([
            'ordre' => 10,
            'sub_assembly_id' => $parent->id,
            'code'  => 'ASM-CHILD',
            'label' => 'Sous-assemblage de ASM-PARENT',
            'qty'   => 2,
            'unit_price' => 0,
        ]);

        $this->assertSame($parent->id, $child->fresh()->sub_assembly_id);
        $this->assertNull($child->fresh()->quote_lines_id);
    }

    public function test_a_task_without_component_id_can_hold_an_external_component_code(): void
    {
        $task = Task::create([
            'label' => 'Composant importé sans article',
            'ordre' => 10,
            'quote_lines_id' => 1,
            'type' => 2,
            'component_id' => null,
            'component_code' => 'EXT-COMP-0042',
            'qty' => 1,
            'unit_cost' => 0,
            'unit_price' => 0,
        ]);

        $this->assertNull($task->fresh()->component_id);
        $this->assertSame('EXT-COMP-0042', $task->fresh()->component_code);
    }
}

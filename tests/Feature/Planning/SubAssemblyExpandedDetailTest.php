<?php

namespace Tests\Feature\Planning;

use App\Models\File;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\SubAssemblyDetail;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Détail déplié sous un sous-ensemble (écran de gamme) : notes, matière,
 * fichiers, vignette et gamme du seul sous-ensemble.
 */
class SubAssemblyExpandedDetailTest extends TestCase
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
        $this->actingAs(User::factory()->create());
    }

    private function url(QuoteLines $line, SubAssembly $sa): string
    {
        return route('task.manage.json.subassembly.detail', [
            'id_type' => 'quote_lines_id', 'id_page' => $line->quotes_id, 'id' => $sa->id,
        ]);
    }

    public function test_it_returns_notes_material_files_plan_and_routing_of_the_sub_assembly(): void
    {
        $line = QuoteLines::factory()->create(['quotes_id' => Quotes::factory()->create(['statu' => 1])->id]);
        $sa = SubAssembly::create(['ordre' => 10, 'quote_lines_id' => $line->id, 'label' => 'Platine', 'qty' => 2, 'unit_price' => 0]);
        SubAssemblyDetail::updateOrCreate(['sub_assemblies_id' => $sa->id], [
            'internal_comment' => 'Ébavurer', 'external_comment' => 'Repère A', 'material' => 'S235', 'thickness' => 8,
        ]);
        $plan = File::create(['name' => 'p.pdf', 'original_file_name' => 'p.pdf', 'type' => 'application/pdf',
            'size' => 10, 'kind' => 'doc', 'extension' => 'pdf']);
        $sa->files()->attach($plan->id, ['role' => 'plan', 'is_primary' => true]);

        $other = SubAssembly::create(['ordre' => 20, 'quote_lines_id' => $line->id, 'label' => 'Autre', 'qty' => 1, 'unit_price' => 0]);
        $mine = Task::factory()->create(['quote_lines_id' => null, 'order_lines_id' => null, 'products_id' => null,
            'sub_assembly_id' => $sa->id, 'ordre' => 10, 'type' => 1]);
        Task::factory()->create(['quote_lines_id' => null, 'order_lines_id' => null, 'products_id' => null,
            'sub_assembly_id' => $other->id, 'ordre' => 10, 'type' => 1]);

        $json = $this->getJson($this->url($line, $sa))->assertOk()->json();

        $this->assertSame('Ébavurer', $json['detail']['internal_comment']);
        $this->assertSame('Repère A', $json['detail']['external_comment']);
        $this->assertSame('S235', $json['detail']['material']);
        $this->assertSame([$plan->id], array_column($json['files'], 'id'));
        $this->assertSame($plan->id, $json['plan_file']['id']);
        $this->assertSame([$mine->id], array_column($json['tasks'], 'id'), 'gamme du seul sous-ensemble');
        $this->assertStringContainsString('sub_assembly_id', $json['task_url']);
    }

    public function test_a_sub_assembly_without_detail_or_file_returns_empty_values(): void
    {
        $line = QuoteLines::factory()->create();
        $sa = SubAssembly::create(['ordre' => 10, 'quote_lines_id' => $line->id, 'label' => 'Nu', 'qty' => 1, 'unit_price' => 0]);
        SubAssemblyDetail::where('sub_assemblies_id', $sa->id)->delete();

        $json = $this->getJson($this->url($line, $sa))->assertOk()->json();

        $this->assertNull($json['detail']['material']);
        $this->assertSame([], $json['files']);
        $this->assertNull($json['plan_file']);
        $this->assertSame([], $json['tasks']);
    }
}

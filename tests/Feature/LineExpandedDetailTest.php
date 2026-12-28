<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\Workflow\OrderLineDetails;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\QuoteLineDetails;
use App\Models\Workflow\QuoteLines;
use App\Models\User;
use Tests\TestCase;

/**
 * Détail déplié sous une ligne de devis / commande : l'endpoint des tâches
 * renvoie aussi notes interne et client, matière et fichiers de la ligne
 * (dernières versions seulement).
 */
class LineExpandedDetailTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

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

    private function file(string $name, array $attributes = []): File
    {
        return File::create($attributes + [
            'name' => $name, 'original_file_name' => $name, 'type' => 'application/pdf',
            'size' => 100, 'kind' => 'doc', 'extension' => pathinfo($name, PATHINFO_EXTENSION),
        ]);
    }

    public function test_order_line_tasks_endpoint_returns_notes_material_and_files(): void
    {
        $line = OrderLines::factory()->create(['line_type' => 'article']);
        OrderLineDetails::updateOrCreate(['order_lines_id' => $line->id], [
            'internal_comment' => "Alu 2017\nMicrobillage partiel",
            'external_comment' => 'Livrer avec certificat',
            'material'         => 'S355',
            'thickness'        => 20,
        ]);
        $plan = $this->file('plan.pdf');
        $old = $this->file('ancien.pdf');
        $old->forceFill(['superseded_at' => now()])->save();
        $line->files()->attach($plan->id, ['role' => 'plan', 'is_primary' => true]);
        $line->files()->attach($old->id, ['role' => 'plan', 'is_primary' => false]);

        $json = $this->getJson(route('orders.lines.json.tasks', ['orderId' => $line->orders_id, 'id' => $line->id]))
            ->assertOk()
            ->json();

        $this->assertSame("Alu 2017\nMicrobillage partiel", $json['detail']['internal_comment']);
        $this->assertSame('Livrer avec certificat', $json['detail']['external_comment']);
        $this->assertSame('S355', $json['detail']['material']);
        $this->assertEquals(20, $json['detail']['thickness']);
        $this->assertSame([$plan->id], array_column($json['files'], 'id'), 'version remplacée exclue');
        $this->assertSame('PDF', $json['files'][0]['extension']);
        $this->assertArrayHasKey('tasks', $json);
        $this->assertArrayHasKey('part_totals', $json);
    }

    public function test_quote_line_without_detail_returns_empty_values(): void
    {
        $line = QuoteLines::factory()->create(['line_type' => 'article']);
        QuoteLineDetails::where('quote_lines_id', $line->id)->update([
            'internal_comment' => '  ', 'external_comment' => null, 'material' => null,
        ]);

        $json = $this->getJson(route('quotes.lines.json.tasks', ['quoteId' => $line->quotes_id, 'id' => $line->id]))
            ->assertOk()
            ->json();

        $this->assertNull($json['detail']['internal_comment']);
        $this->assertNull($json['detail']['external_comment']);
        $this->assertSame([], $json['files']);
    }
}

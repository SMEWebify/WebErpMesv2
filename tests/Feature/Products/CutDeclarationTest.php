<?php

namespace Tests\Feature\Products;

use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\Products\Nest;
use App\Models\Products\Products;
use App\Models\Products\StockLocation;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Files\FileStorageService;
use App\Services\Stock\SheetRemnants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Tests\Unit\Cad\BvcFixture;

/**
 * Écran « Déclarer une découpe » : programme BySoft (.bvc) ou saisie, pièce de
 * stock proposée, pièces rattachées aux tâches, chutes, sans doublon.
 *
 * Le .bvc de test : S235 10 mm, tôle 3000 × 1500, pièce P1 ; JOB-01 (1 tôle,
 * 2 pièces, chute 2700 × 1500) et JOB-02 (2 tôles, 4 pièces, sans chute).
 */
class CutDeclarationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Products $sheet;
    private StockLocationProducts $slp;
    private Orders $order;
    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        Permission::firstOrCreate(['name' => 'stock-cut-declare', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'stock-lot-serial-management', 'guard_name' => 'web']);
        $this->user->givePermissionTo('stock-cut-declare');

        StockLocation::query()->exists() || StockLocation::factory()->create();
        $service = MethodsServices::factory()->create(['type' => 3]);
        $family = MethodsFamilies::factory()->create(['methods_services_id' => $service->id, 'nest_type' => 'sheet']);
        MethodsUnits::factory()->create(['code' => 'PC']);

        $this->sheet = Products::factory()->create([
            'methods_families_id' => $family->id,
            'material' => 'S235', 'thickness' => 10,
            'x_size' => 1500, 'y_size' => 3000, 'z_size' => 10,
        ]);
        $this->slp = StockLocationProducts::factory()->create(['products_id' => $this->sheet->id]);
        $this->slp->update(['unit_cost' => 120]);
        $this->stockIn(5, 1500, 3000);

        $this->order = Orders::factory()->create(['statu' => 2]);
        $this->task = $this->taskFor($this->order, 'P1');
    }

    private function stockIn(float $qty, float $x, float $y): void
    {
        StockMove::create([
            'user_id' => $this->user->id, 'qty' => $qty, 'stock_location_products_id' => $this->slp->id, 'typ_move' => 3,
            'x_size' => $x, 'y_size' => $y, 'z_size' => 10, 'component_price' => 120,
        ]);
    }

    private function taskFor(Orders $order, string $code): Task
    {
        $line = OrderLines::factory()->create(['orders_id' => $order->id, 'code' => $code]);

        return Task::factory()->create([
            'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'order_lines_id' => $line->id, 'component_id' => $this->sheet->id,
        ]);
    }

    private function bvcUpload(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bvc');
        file_put_contents($path, BvcFixture::archive());

        return new UploadedFile($path, 'JOB.bvc', 'application/zip', null, true);
    }

    private function prepare(array $nest): array
    {
        return $this->postJson(route('products.cuts.json.prepare'), [
            'product_id' => $this->sheet->id,
            'order_id'   => $this->order->id,
            'nest'       => $nest,
        ])->assertOk()->json();
    }

    public function test_a_bysoft_program_is_read_into_nests_with_parts_and_remnants(): void
    {
        $response = $this->post(route('products.cuts.json.read'), ['file' => $this->bvcUpload()], ['Accept' => 'application/json'])
            ->assertOk();

        $nests = collect($response->json('nests'))->keyBy('key');
        $this->assertSame(['JOB-01', 'JOB-02'], $nests->keys()->all());
        $this->assertEquals([['reference' => 'P1', 'qty' => 2]], $nests['JOB-01']['parts']);
        $this->assertEquals([['x_size' => 2700, 'y_size' => 1500, 'qty' => 1]], $nests['JOB-01']['remnants']);
        $this->assertEquals(2, $nests['JOB-02']['sheet_qty']);
        $this->assertEquals([['reference' => 'P1', 'qty' => 4]], $nests['JOB-02']['parts']);
        // Article de la matière et de l'épaisseur du programme proposé.
        $this->assertSame([$this->sheet->id], array_column($nests['JOB-01']['products'], 'id'));
        $this->assertTrue($nests['JOB-01']['products'][0]['matches']);
        $this->assertEquals([5, 0], [$nests['JOB-01']['products'][0]['stock_full'], $nests['JOB-01']['products'][0]['stock_remnant']]);
        $this->assertStringStartsWith('sha1-', $response->json('source.key'));
        $this->assertSame(0, Nest::count(), 'lire un programme n\'écrit rien');
    }

    public function test_a_bysoft_program_renamed_to_zip_is_read_by_its_content(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bvc');
        file_put_contents($path, BvcFixture::archive());
        $upload = new UploadedFile($path, 'JOB.zip', 'application/zip', null, true);

        $this->post(route('products.cuts.json.read'), ['file' => $upload], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(2, 'nests');
    }

    public function test_a_zip_that_is_not_a_cutting_program_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('notes.txt', 'rien');
        $zip->close();
        $upload = new UploadedFile($path, 'archive.zip', 'application/zip', null, true);

        $this->post(route('products.cuts.json.read'), ['file' => $upload], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', __('cut_declaration.unsupported'));
    }

    private function fakeClaude(array $answer): void
    {
        config([
            'ai.providers.claude.api_key' => 'test-key',
            'ai.providers.claude.default_model' => 'claude-haiku-4-5-20251001',
        ]);
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [['type' => 'text', 'text' => json_encode($answer)]],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
            ]),
        ]);
    }

    public function test_a_printed_nesting_report_is_read_by_the_ai_into_nests(): void
    {
        $bench = $this->taskFor($this->order, 'NUT-BQ-01');
        $this->fakeClaude([
            'is_nesting_report' => true,
            'material' => 'S235',
            'thickness' => 10,
            'nests' => [
                [
                    'name' => 'JOB-01', 'sheet_x' => 3000, 'sheet_y' => 1500, 'sheet_qty' => 2, 'usage_percent' => 75.5,
                    'parts' => [['reference' => 'S235 - 10mm - BANQUETTE NUT-BQ-01 (x2)', 'qty_per_sheet' => 3]],
                    'remnants' => [['x_size' => 2220, 'y_size' => 1500]],
                ],
                ['name' => 'Vide', 'sheet_x' => null, 'sheet_y' => null, 'parts' => []],
            ],
        ]);

        $response = $this->post(route('products.cuts.json.read-report'), [
            'file' => UploadedFile::fake()->create('rapport.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertTrue($response->json('source.ai'));
        $this->assertStringStartsWith('sha1-', $response->json('source.key'));
        $this->assertCount(1, $response->json('nests'), 'une imbrication sans format ni pièce est écartée');
        $nest = $response->json('nests.0');
        $this->assertEquals(2, $nest['sheet_qty']);
        // Quantité lue par tôle, rendue pour toute l'imbrication.
        $this->assertEquals([['reference' => 'S235 - 10mm - BANQUETTE NUT-BQ-01 (x2)', 'qty' => 6]], $nest['parts']);
        $this->assertEquals([['x_size' => 2220, 'y_size' => 1500, 'qty' => 2]], $nest['remnants']);
        $this->assertTrue($nest['products'][0]['matches']);
        Http::assertSent(fn (HttpRequest $r) => ($r['messages'][0]['content'][0]['type'] ?? null) === 'document');
        $this->assertSame(0, Nest::count(), 'lire un rapport n\'écrit rien');

        // Le code de la ligne de commande contenu dans le nom imprimé rattache la pièce.
        $prep = $this->prepare(['sheet_x' => 3000, 'sheet_y' => 1500, 'sheet_qty' => 2, 'parts' => $nest['parts']]);
        $this->assertSame($bench->id, $prep['parts'][0]['task_id']);
    }

    public function test_a_photo_of_a_report_is_sent_as_an_image(): void
    {
        $this->fakeClaude(['is_nesting_report' => true, 'material' => 'S235', 'thickness' => 10, 'nests' => [
            ['name' => 'A', 'sheet_x' => 3000, 'sheet_y' => 1500, 'sheet_qty' => 1, 'parts' => [['reference' => 'P1', 'qty_per_sheet' => 2]]],
        ]]);

        $this->post(route('products.cuts.json.read-report'), [
            'file' => UploadedFile::fake()->image('feuille.jpg', 3000, 2000),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('nests.0.parts.0.qty', 2);

        Http::assertSent(fn (HttpRequest $r) => ($r['messages'][0]['content'][0]['type'] ?? null) === 'image');
    }

    public function test_a_document_that_is_not_a_nesting_report_is_refused(): void
    {
        $this->fakeClaude(['is_nesting_report' => false]);

        $this->post(route('products.cuts.json.read-report'), [
            'file' => UploadedFile::fake()->create('facture.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', __('cut_declaration.ai.not_a_report'));
    }

    public function test_a_standard_format_proposes_the_oldest_full_sheet_and_links_the_parts(): void
    {
        $prep = $this->prepare(['sheet_x' => 3000, 'sheet_y' => 1500, 'sheet_qty' => 1, 'parts' => [['reference' => 'P1', 'qty' => 2]]]);

        $this->assertSame('full_sheet', $prep['proposal']['reason']);
        $this->assertSame($this->slp->id, $prep['proposal']['stock_line_id']);
        $this->assertSame(app(SheetRemnants::class)->pieces($this->slp)[0]['key'], $prep['proposal']['piece']);
        $this->assertSame($this->task->id, $prep['parts'][0]['task_id']);
    }

    public function test_a_smaller_format_proposes_the_remnant_that_fits_with_the_least_waste(): void
    {
        $this->stockIn(1, 2000, 1600);
        $this->stockIn(1, 1300, 1300); // trop petite
        $this->stockIn(1, 1600, 1550); // la plus juste

        $prep = $this->prepare(['sheet_x' => 1500, 'sheet_y' => 1500, 'sheet_qty' => 1, 'parts' => []]);

        $this->assertSame('remnant_best_fit', $prep['proposal']['reason']);
        $piece = collect($prep['stock'][0]['pieces'])->firstWhere('key', $prep['proposal']['piece']);
        $this->assertEquals([1600, 1550], [$piece['x_size'], $piece['y_size']]);
    }

    public function test_a_part_goes_to_the_task_of_the_program_order_first(): void
    {
        $other = $this->taskFor(Orders::factory()->create(['statu' => 2]), 'P1');
        $this->assertGreaterThan($this->task->id, $other->id);

        $prep = $this->postJson(route('products.cuts.json.prepare'), [
            'product_id' => $this->sheet->id,
            'order_id'   => $other->OrderLines->orders_id,
            'nest'       => ['sheet_qty' => 1, 'parts' => [['reference' => 'p1', 'qty' => 2]]],
        ])->assertOk()->json();

        $this->assertSame($other->id, $prep['parts'][0]['task_id']);
    }

    public function test_the_cut_is_recorded_once_with_its_remnant_and_without_good_parts_by_default(): void
    {
        $key = app(SheetRemnants::class)->pieces($this->slp)[0]['key'];
        $payload = [
            'stock_line_id' => $this->slp->id,
            'piece'         => $key,
            'sheet_qty'     => 1,
            'name'          => 'JOB-01',
            'source_key'    => 'sha1-abc',
            'nest_key'      => 'JOB-01',
            'declare_good'  => false,
            'parts'         => [['task_id' => $this->task->id, 'qty' => 2]],
            'remnants'      => [['x_size' => 2700, 'y_size' => 1500, 'qty' => 1]],
        ];

        $this->postJson(route('products.cuts.json.store'), $payload)->assertCreated()->assertJsonPath('url', null);

        $nest = Nest::sole();
        $this->assertSame('cut:sha1-abc:JOB-01', $nest->external_id);
        $this->assertEquals(2, $nest->parts()->sole()->qty);
        $this->assertSame(1, StockMove::where('typ_move', 2)->where('nest_id', $nest->id)->count());
        $this->assertSame(1, StockMove::whereNotNull('remnant_source_move_id')->count());
        $this->assertSame(0, TaskActivities::where('task_id', $this->task->id)->count());

        // Même imbrication du même programme : refusée, rien de plus au stock.
        $this->postJson(route('products.cuts.json.store'), $payload)->assertStatus(422);
        $this->assertSame(1, Nest::count());
        $this->assertSame(1, StockMove::where('typ_move', 2)->count());

        // Relu, le programme signale l'imbrication déclarée.
        $this->assertNotNull(app(\App\Services\Stock\CutDeclaration::class)->alreadyDeclared('cut:sha1-abc:JOB-01'));
    }

    public function test_good_parts_are_declared_on_the_tasks_when_asked(): void
    {
        $this->postJson(route('products.cuts.json.store'), [
            'stock_line_id' => $this->slp->id,
            'piece'         => app(SheetRemnants::class)->pieces($this->slp)[0]['key'],
            'sheet_qty'     => 1,
            'name'          => 'Saisie',
            'declare_good'  => true,
            'parts'         => [['task_id' => $this->task->id, 'qty' => 3]],
        ])->assertCreated();

        $activity = TaskActivities::where('task_id', $this->task->id)->sole();
        $this->assertEquals(3, $activity->good_qt);
        $this->assertSame($this->user->id, (int) $activity->user_id);
    }

    public function test_the_drawing_of_the_declared_nest_is_shown_on_the_nest_page(): void
    {
        Storage::fake(config('files.disk'));
        Permission::firstOrCreate(['name' => 'products-menu', 'guard_name' => 'web']);
        $this->user->givePermissionTo(['stock-lot-serial-management', 'products-menu']);

        $read = $this->post(route('products.cuts.json.read'), ['file' => $this->bvcUpload()], ['Accept' => 'application/json'])->assertOk();
        $this->assertStringContainsString('<svg', $read->json('nests.0.svg'));

        $this->postJson(route('products.cuts.json.store'), [
            'stock_line_id' => $this->slp->id,
            'piece'         => app(SheetRemnants::class)->pieces($this->slp)[0]['key'],
            'sheet_qty'     => 1,
            'name'          => 'JOB-01',
            'source_key'    => $read->json('source.key'),
            'nest_key'      => 'JOB-01',
            'parts'         => [['task_id' => $this->task->id, 'reference' => 'P1', 'qty' => 2]],
        ])->assertCreated();

        $nest = Nest::sole();
        $drawing = $nest->files()->sole();
        $this->assertSame('svg', $drawing->extension);
        $this->get(route('products.nests.show', ['nest' => $nest->id]))
            ->assertOk()
            ->assertSee(route('files.raw', ['file' => $drawing->id]), false);
    }

    public function test_a_cut_without_any_task_still_takes_the_sheet_out_of_stock(): void
    {
        $key = app(SheetRemnants::class)->pieces($this->slp)[0]['key'];

        // Pièce du programme sans tâche : gardée sur l'imbrication, sans commande.
        $this->postJson(route('products.cuts.json.store'), [
            'stock_line_id' => $this->slp->id,
            'piece'         => $key,
            'sheet_qty'     => 1,
            'name'          => 'STOCK-01',
            'declare_good'  => true,
            'parts'         => [['task_id' => null, 'reference' => '7201-4A09-7015', 'qty' => 3]],
        ])->assertCreated();

        $part = Nest::sole()->parts()->sole();
        $this->assertSame('7201-4A09-7015', $part->part_ref);
        $this->assertNull($part->task_id);
        $this->assertNull($part->order_line_id);
        $this->assertSame(0, TaskActivities::count());

        // Aucune pièce : simple sortie de tôle.
        $this->postJson(route('products.cuts.json.store'), [
            'stock_line_id' => $this->slp->id,
            'piece'         => $key,
            'sheet_qty'     => 1,
            'name'          => 'ESSAI',
        ])->assertCreated();

        $this->assertSame(2, StockMove::where('typ_move', 2)->whereNotNull('nest_id')->count());
    }

    public function test_a_program_filed_on_an_open_order_is_listed_and_read_with_its_order(): void
    {
        Storage::fake(config('files.disk'));
        $files = app(FileStorageService::class);
        $file = $files->storeContents(BvcFixture::archive(), 'JOB.bvc', 'application/zip');
        $files->attach($file, $this->order);

        $this->getJson(route('products.cuts.json.programs'))
            ->assertOk()
            ->assertJsonPath('programs.0.file_id', $file->id)
            ->assertJsonPath('programs.0.order_id', $this->order->id);

        $this->postJson(route('products.cuts.json.read'), ['file_id' => $file->id])
            ->assertOk()
            ->assertJsonPath('source.key', 'file-' . $file->id)
            ->assertJsonPath('source.order_id', $this->order->id)
            ->assertJsonCount(2, 'nests');
    }

    public function test_the_screens_need_the_permission(): void
    {
        $this->get(route('products.cuts'))->assertOk();
        $this->get(route('workshop.cut', ['task' => $this->task->id]))->assertOk();

        $this->actingAs(User::factory()->create());
        $this->get(route('products.cuts'))->assertForbidden();
        $this->get(route('workshop.cut'))->assertForbidden();
        $this->postJson(route('products.cuts.json.store'), [])->assertForbidden();
    }
}

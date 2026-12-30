<?php

namespace Tests\Feature;

use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use App\Services\Integrations\NestEngine\NestEngineClient;
use App\Services\Stock\NestingRemnantStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File as Fs;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Besoin matière : chutes de tôle en stock proposées à NestEngine (API v2,
 * stock multi-formats) quand NESTENGINE_USE_REMNANTS est actif. Sinon, ou
 * sans chute, ou avec un moteur antérieur à la v2 : job v1 comme avant.
 */
class NestingRemnantsTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    private User $user;
    private MethodsFamilies $family;
    private Products $sheet;
    private StockLocationProducts $slp;
    private string $inputsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        MethodsUnits::factory()->create();

        $raw = MethodsServices::factory()->create(['type' => 3]);
        $this->family = MethodsFamilies::factory()->create(['methods_services_id' => $raw->id, 'nest_type' => 'sheet']);
        $this->sheet = Products::factory()->create([
            'methods_families_id' => $this->family->id,
            'material' => 'S235', 'thickness' => 3,
            'x_size' => 3000, 'y_size' => 1500, 'z_size' => 3,
        ]);
        $this->slp = StockLocationProducts::factory()->create(['products_id' => $this->sheet->id]);
        $this->receive(5, 3000, 1500); // tôles entières : jamais proposées comme chutes

        $this->inputsDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wem-nest-'.uniqid();
        config([
            'services.nestengine.enabled'    => true,
            'services.nestengine.url'        => 'http://nestengine.test',
            'services.nestengine.inputs_dir' => $this->inputsDir,
        ]);
    }

    protected function tearDown(): void
    {
        Fs::deleteDirectory($this->inputsDir);
        parent::tearDown();
    }

    /** Entrée en stock de $qty pièces $x × $y sur la ligne de la tôle (autre format = chute). */
    private function receive(float $qty, float $x, float $y): StockMove
    {
        return StockMove::create([
            'user_id' => $this->user->id, 'qty' => $qty, 'stock_location_products_id' => $this->slp->id,
            'typ_move' => 3, 'x_size' => $x, 'y_size' => $y, 'z_size' => 3,
        ]);
    }

    /** Ligne de commande lancée à découper en S235 ép. 3, avec un DXF dans sa GED. */
    private function lineToNest(): OrderLines
    {
        Storage::fake(config('files.disk'));
        $order = Orders::factory()->create(['statu' => 2]);
        $line = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 4, 'label' => 'Platine']);

        $laser = MethodsServices::factory()->create(['type' => 1, 'is_nesting' => true]);
        Task::factory()->create(['order_lines_id' => $line->id, 'methods_services_id' => $laser->id, 'component_id' => null]);
        Task::factory()->create(['order_lines_id' => $line->id, 'methods_services_id' => $laser->id, 'component_id' => $this->sheet->id]);

        $files = app(FileStorageService::class);
        $files->attach($files->storeContents("0\nSECTION\n0\nENDSEC\n0\nEOF\n", 'platine.dxf', 'application/dxf'), $line);

        return $line;
    }

    private function fakeEngine(string $version = '1.2.0'): void
    {
        Http::fake([
            'nestengine.test/healthz'  => Http::response(['status' => 'ok']),
            'nestengine.test/version'  => Http::response(['apiVersion' => $version, 'inputFormats' => ['dxf', 'svg']]),
            'nestengine.test/v2/jobs'  => Http::response(['jobId' => 'job-v2', 'status' => 'pending'], 202),
            'nestengine.test/jobs'     => Http::response(['jobId' => 'job-v1', 'status' => 'pending'], 202),
        ]);
    }

    private function sentJob(string $path): ?Request
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === $path)
            ->map(fn ($pair) => $pair[0])->first();
    }

    public function test_remnants_in_stock_are_offered_next_to_the_full_sheet(): void
    {
        config(['services.nestengine.use_remnants' => true]);
        $this->receive(2, 1200, 600);
        $this->receive(1, 800, 500);
        $this->lineToNest();
        $this->fakeEngine();

        $group = $this->postJson(route('nesting.compute'), [])->assertOk()->json('services.0.groups.0');

        $this->assertSame('job-v2', $group['job_id']);
        $this->assertSame('v2', $group['engine_api']);
        $this->assertEquals([['R1', 1200, 600, 2], ['R2', 800, 500, 1]],
            array_map(fn ($r) => [$r['id'], $r['w'], $r['h'], $r['qty']], $group['remnants']));

        $stock = $this->sentJob('/v2/jobs')['stock'];
        $this->assertSame(['sheet', 3000, 1500, null], [$stock[0]['id'], (int) $stock[0]['w'], (int) $stock[0]['h'], $stock[0]['qty']]);
        $this->assertSame([['R1', 2], ['R2', 1]], array_map(fn ($s) => [$s['id'], $s['qty']], array_slice($stock, 1)));
        $this->assertNull($this->sentJob('/jobs'));
    }

    public function test_remnants_first_nests_on_remnants_only_then_the_rest_on_the_standard_sheet(): void
    {
        config(['services.nestengine.use_remnants' => true]);
        $this->receive(2, 1200, 600);
        $line = $this->lineToNest();
        $this->fakeEngine();

        $group = $this->postJson(route('nesting.compute'), ['remnants_first' => true])
            ->assertOk()->json('services.0.groups.0');

        $this->assertTrue($group['remnants_first']);
        $this->assertSame(['R1'], array_column($this->sentJob('/v2/jobs')['stock'], 'id'), 'pas de tôle standard en 1re passe');

        // 1re passe terminée : 2 des 4 pièces n'ont pas trouvé de chute.
        Http::fake([
            'nestengine.test/jobs/job-v2' => Http::response(['status' => 'done', 'apiVersion' => 'v2', 'result' => [
                'unplaced' => ["line-{$line->id}#3", "line-{$line->id}#4"],
            ]]),
        ]);

        $this->postJson(route('nesting.engine.follow-up', ['jobId' => 'job-v2']))
            ->assertOk()
            ->assertJsonPath('job_id', 'job-v1')
            ->assertJsonPath('parts', 2);

        $rest = $this->sentJob('/jobs');
        $this->assertSame([3000, 1500], [(int) $rest['binW'], (int) $rest['binH']]);
        $this->assertSame([["line-{$line->id}", 2]], array_map(fn ($p) => [$p['id'], $p['qty']], $rest['parts']));

        // Un second appel (double clic, onglet rechargé) ne relance rien.
        $this->postJson(route('nesting.engine.follow-up', ['jobId' => 'job-v2']))
            ->assertOk()->assertJsonPath('job_id', 'job-v1');
        $this->assertCount(1, Http::recorded(fn (Request $r) => $r->method() === 'POST'
            && parse_url($r->url(), PHP_URL_PATH) === '/jobs'));

        // Le reliquat d'un autre utilisateur n'est pas accessible.
        $this->actingAs(User::factory()->create())
            ->postJson(route('nesting.engine.follow-up', ['jobId' => 'job-v2']))
            ->assertNotFound();
    }

    public function test_remnants_first_launches_nothing_more_when_the_remnants_took_everything(): void
    {
        config(['services.nestengine.use_remnants' => true]);
        $this->receive(4, 1200, 600);
        $this->lineToNest();
        $this->fakeEngine();
        $this->postJson(route('nesting.compute'), ['remnants_first' => true])->assertOk();

        Http::fake([
            'nestengine.test/jobs/job-v2' => Http::response(['status' => 'done', 'result' => ['unplaced' => []]]),
        ]);

        $this->postJson(route('nesting.engine.follow-up', ['jobId' => 'job-v2']))
            ->assertOk()
            ->assertJsonPath('job_id', null)
            ->assertJsonPath('parts', 0);
        $this->assertNull($this->sentJob('/jobs'));
    }

    public function test_the_rest_waits_for_the_remnant_pass_to_finish(): void
    {
        config(['services.nestengine.use_remnants' => true]);
        $this->receive(2, 1200, 600);
        $this->lineToNest();
        $this->fakeEngine();
        $this->postJson(route('nesting.compute'), ['remnants_first' => true])->assertOk();

        Http::fake(['nestengine.test/jobs/job-v2' => Http::response(['status' => 'running'])]);

        $this->postJson(route('nesting.engine.follow-up', ['jobId' => 'job-v2']))->assertStatus(409);
        $this->postJson(route('nesting.engine.follow-up', ['jobId' => 'unknown']))->assertNotFound();
    }

    public function test_without_the_option_the_single_format_job_is_unchanged(): void
    {
        $this->receive(2, 1200, 600);
        $this->lineToNest();
        $this->fakeEngine();

        $group = $this->postJson(route('nesting.compute'), [])->assertOk()->json('services.0.groups.0');

        $this->assertSame('job-v1', $group['job_id']);
        $this->assertArrayNotHasKey('remnants', $group);
        $this->assertSame(3000, (int) $this->sentJob('/jobs')['binW']);
        $this->assertNull($this->sentJob('/v2/jobs'));
    }

    public function test_the_spacing_typed_on_the_screen_replaces_the_instance_value(): void
    {
        config(['services.nestengine.spacing' => 5]);
        $this->lineToNest();
        $this->fakeEngine();

        $this->postJson(route('nesting.compute'), [])->assertOk();
        $this->assertEquals(5, $this->sentJob('/jobs')['config']['spacing']);

        $this->postJson(route('nesting.compute'), ['spacing' => 2.5])->assertOk();
        $jobs = Http::recorded(fn (Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/jobs');
        $this->assertCount(2, $jobs);
        $this->assertEquals(2.5, $jobs->last()[0]['config']['spacing']);

        $this->postJson(route('nesting.compute'), ['spacing' => -1])->assertStatus(422);
        $this->postJson(route('nesting.compute'), ['spacing' => 80])->assertStatus(422);
    }

    public function test_an_engine_older_than_v2_keeps_the_single_format_job(): void
    {
        config(['services.nestengine.use_remnants' => true]);
        $this->receive(2, 1200, 600);
        $this->lineToNest();
        $this->fakeEngine('1.0.0');

        $group = $this->postJson(route('nesting.compute'), [])->assertOk()->json('services.0.groups.0');

        $this->assertSame('job-v1', $group['job_id']);
        $this->assertTrue($group['remnants_unsupported']);
        $this->assertNull($this->sentJob('/v2/jobs'));
    }

    public function test_without_any_remnant_the_single_format_job_is_kept(): void
    {
        config(['services.nestengine.use_remnants' => true]);
        $this->lineToNest();
        $this->fakeEngine();

        $group = $this->postJson(route('nesting.compute'), [])->assertOk()->json('services.0.groups.0');

        $this->assertSame('job-v1', $group['job_id']);
        $this->assertNull($this->sentJob('/v2/jobs'));
    }

    public function test_remnants_with_a_drawing_or_another_grade_are_not_offered_and_each_remnant_once(): void
    {
        Storage::fake(config('files.disk'));
        $this->receive(1, 1000, 1000);
        $drawn = $this->receive(1, 900, 400);
        $files = app(FileStorageService::class);
        $files->attach($files->storeContents("0\nEOF\n", 'contour.dxf', 'application/dxf'), $drawn, FileRole::VECTOR, true);

        $other = Products::factory()->create([
            'methods_families_id' => $this->family->id, 'material' => 'S235', 'thickness' => 5,
            'x_size' => 3000, 'y_size' => 1500,
        ]);
        StockMove::create([
            'user_id' => $this->user->id, 'qty' => 1, 'typ_move' => 3, 'x_size' => 700, 'y_size' => 700, 'z_size' => 5,
            'stock_location_products_id' => StockLocationProducts::factory()->create(['products_id' => $other->id])->id,
        ]);

        $stock = app(NestingRemnantStock::class);
        $first = $stock->forGroup(' S235 ', 3.0);
        $this->assertSame([[1000.0, 1000.0, 1]], array_map(fn ($r) => [$r['w'], $r['h'], $r['qty']], $first['offered']));
        $this->assertSame($this->sheet->code, $first['offered'][0]['product_code']);
        $this->assertSame(1, $first['with_drawing']);

        // Deuxième moyen de débit sur la même matière et épaisseur : rien de plus.
        $again = $stock->forGroup('S235', 3);
        $this->assertSame([], $again['offered']);
        $this->assertTrue($again['already_offered']);

        $this->assertCount(1, $stock->forGroup('S235', 5)['offered']);
    }

    /** « S235 JR » sur la ligne, « S235JR » sur l'article : même rapprochement que l'écran. */
    public function test_remnants_are_found_whatever_the_case_and_spaces_of_the_grade(): void
    {
        $product = Products::factory()->create([
            'methods_families_id' => $this->family->id, 'material' => 'S235JR', 'thickness' => 1,
            'x_size' => 3000, 'y_size' => 1500,
        ]);
        StockMove::create([
            'user_id' => $this->user->id, 'qty' => 1, 'typ_move' => 3, 'x_size' => 1500, 'y_size' => 1000, 'z_size' => 1,
            'stock_location_products_id' => StockLocationProducts::factory()->create(['products_id' => $product->id])->id,
        ]);

        $offered = app(NestingRemnantStock::class)->forGroup('s235 JR', 1)['offered'];

        $this->assertCount(1, $offered);
        $this->assertSame('S235JR', Products::find($offered[0]['product_id'])->material);
    }

    public function test_the_group_says_when_no_remnant_is_in_stock(): void
    {
        config(['services.nestengine.use_remnants' => true]);
        $this->lineToNest();
        $this->fakeEngine();

        $this->postJson(route('nesting.compute'), ['remnants_first' => true])
            ->assertOk()
            ->assertJsonPath('services.0.groups.0.remnants_none', true)
            ->assertJsonPath('services.0.groups.0.job_id', 'job-v1');
    }

    public function test_the_engine_version_decides_whether_stock_jobs_are_available(): void
    {
        $client = new NestEngineClient('http://nestengine.test');
        Http::fakeSequence('nestengine.test/version')
            ->push(['apiVersion' => '1.2.0'])
            ->push(['apiVersion' => '1.1.0'])
            ->push(['apiVersion' => '1.0.3'])
            ->push(['engine' => 'NestEngine'])
            ->push('', 404);

        $this->assertTrue($client->supportsStockJobs());
        $this->assertTrue($client->supportsStockJobs());
        $this->assertFalse($client->supportsStockJobs());
        $this->assertFalse($client->supportsStockJobs(), 'no apiVersion');
        $this->assertFalse($client->supportsStockJobs(), 'no /version');
    }

    public function test_the_status_of_a_stock_job_carries_the_patterns_and_the_consumption(): void
    {
        Http::fake(['nestengine.test/jobs/job-v2' => Http::response([
            'jobId' => 'job-v2', 'status' => 'done', 'apiVersion' => 'v2',
            'files' => [
                ['patternId' => 'P1', 'stockId' => 'sheet', 'repeat' => 2, 'w' => 3000, 'h' => 1500, 'efficiency' => 81.2],
                ['patternId' => 'P2', 'stockId' => 'R1', 'repeat' => 1, 'w' => 1200, 'h' => 600, 'efficiency' => 64.0],
            ],
            'result' => [
                'patterns' => [
                    ['patternId' => 'P1', 'placedPerSheet' => 9],
                    ['patternId' => 'P2', 'placedPerSheet' => 2],
                ],
                'stockConsumption' => [
                    ['stockId' => 'sheet', 'count' => 2],
                    ['stockId' => 'R1', 'count' => 1],
                ],
                'unplaced' => [], 'totalPlaced' => 20, 'totalParts' => 20,
            ],
        ])]);

        $this->getJson(route('nesting.engine.status', ['jobId' => 'job-v2']))
            ->assertOk()
            ->assertJsonPath('apiVersion', 'v2')
            ->assertJsonPath('files.0.placed', 9)
            ->assertJsonPath('files.1.stockId', 'R1')
            ->assertJsonPath('files.1.placed', 2)
            ->assertJsonPath('stockConsumption.1.count', 1);
    }
}

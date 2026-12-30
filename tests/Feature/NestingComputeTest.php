<?php

namespace Tests\Feature;

use App\Models\Methods\MethodsServices;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Workflow\OrderLineDetails;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Integrations\NestEngine\NestEngineClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The nesting result relies entirely on NestEngine: there is no local
 * fallback any more, so without the engine the compute endpoint refuses.
 */
class NestingComputeTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
    }

    /**
     * Phase 13 : les pièces des sous-ensembles doivent être estimées par le
     * Nesting comme celles portées directement par la ligne (sinon on sous-
     * commande la matière). Un SA avec sa propre tâche nesting + matière doit
     * apparaître comme une pièce supplémentaire dans le même groupe matière.
     *
     * @test
     */
    public function pieces_from_sub_assemblies_show_up_in_the_nesting(): void
    {
        config([
            'services.nestengine.enabled' => true,
            'services.nestengine.url'     => 'http://nestengine.test',
        ]);
        Http::fake(['nestengine.test/healthz' => Http::response(['status' => 'ok'])]);

        // Service nesting + famille tôle + composant matière.
        $nestingSvc = \App\Models\Methods\MethodsServices::factory()->create([
            'is_nesting' => true, 'type' => 1,
        ]);
        $matFamily = \App\Models\Methods\MethodsFamilies::factory()->create([
            'nest_type' => 'sheet',
        ]);
        $sheet = \App\Models\Products\Products::factory()->create([
            'methods_families_id' => $matFamily->id,
            'material' => 'S235', 'thickness' => 3,
        ]);

        // OL avec un SA qui porte la découpe.
        $order = Orders::factory()->create(['statu' => 2]);
        $line  = OrderLines::factory()->create([
            'orders_id' => $order->id, 'qty' => 10, 'line_type' => 'article',
        ]);
        $sa = \App\Models\Planning\SubAssembly::create([
            'order_lines_id' => $line->id, 'ordre' => 1, 'qty' => 2,
            'unit_price' => 0,
            'code' => 'SA-TOLE', 'label' => 'Platine',
        ]);
        \App\Models\Planning\SubAssemblyDetail::create([
            'sub_assemblies_id' => $sa->id,
            'material' => 'S235', 'thickness' => 3,
            'x_size' => 200, 'y_size' => 100,
        ]);
        Task::factory()->create([
            'sub_assembly_id' => $sa->id, 'order_lines_id' => null,
            'quote_lines_id' => null, 'products_id' => null,
            'methods_services_id' => $nestingSvc->id,
            'type' => 1, 'ordre' => 10,
        ]);
        Task::factory()->create([
            'sub_assembly_id' => $sa->id, 'order_lines_id' => null,
            'quote_lines_id' => null, 'products_id' => null,
            'component_id' => $sheet->id,
            'type' => 2, 'ordre' => 5,
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('nesting.compute'), ['include_open' => false])
            ->assertOk();

        $services = $response->json('services');
        $this->assertNotEmpty($services, 'Aucun service nesting remonté pour le SA');
        $groups = $services[0]['groups'] ?? [];
        $this->assertNotEmpty($groups, 'Aucun groupe matière');
        $pieces = $groups[0]['pieces'] ?? [];
        $this->assertNotEmpty($pieces, 'Aucune pièce : la tâche nesting du SA a été ignorée');

        $saPiece = collect($pieces)->firstWhere('sub_assembly_id', $sa->id);
        $this->assertNotNull($saPiece, 'La pièce du SA doit apparaître avec sub_assembly_id');
        // Quantité = qty ligne × qty SA = 10 × 2 = 20
        $this->assertSame(20, (int) $saPiece['qty']);
        $this->assertSame('S235', $groups[0]['material']);
        $this->assertSame(3.0, (float) $groups[0]['thickness']);
    }

    /** @test */
    public function the_open_source_edition_does_not_compute_a_nesting(): void
    {
        config(['services.nestengine.enabled' => false]);
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->postJson(route('nesting.compute'), ['include_open' => true])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    /** @test */
    public function an_unreachable_engine_is_reported_instead_of_falling_back(): void
    {
        config([
            'services.nestengine.enabled' => true,
            'services.nestengine.url'     => 'http://nestengine.test',
        ]);
        Http::fake(['nestengine.test/*' => Http::response('', 500)]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('nesting.compute'), ['include_open' => true])
            ->assertStatus(503)
            ->assertJsonStructure(['message']);
    }

    /** @test */
    public function a_reachable_engine_answers_with_the_grouped_pieces(): void
    {
        config([
            'services.nestengine.enabled' => true,
            'services.nestengine.url'     => 'http://nestengine.test',
        ]);
        Http::fake(['nestengine.test/healthz' => Http::response(['status' => 'ok'])]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('nesting.compute'), ['include_open' => true])
            ->assertOk()
            ->assertJsonPath('engine', 'nestengine')
            ->assertJsonPath('services', []);
    }

    /**
     * The delivery date range keeps late lines when only the end is set, and
     * drops (and counts) the undated lines once a bound is given.
     *
     * @test
     */
    public function the_delivery_date_range_narrows_the_lines(): void
    {
        config([
            'services.nestengine.enabled' => true,
            'services.nestengine.url'     => 'http://nestengine.test',
        ]);
        Http::fake(['nestengine.test/healthz' => Http::response(['status' => 'ok'])]);

        $order = Orders::factory()->create(['statu' => 2]);
        $line = fn (?string $date) => OrderLines::factory()->create([
            'orders_id' => $order->id, 'delivery_date' => $date,
        ])->id;
        $late   = $line('2026-11-01');
        $soon   = $line('2026-12-10');
        $later  = $line('2027-06-01');
        $undated = $line(null);

        $lineIds = fn ($response) => collect($response->json('missing_service'))->pluck('line_id')->sort()->values()->all();
        $user = User::factory()->create();

        $all = $this->actingAs($user)->postJson(route('nesting.compute'), [])->assertOk();
        $this->assertSame([$late, $soon, $later, $undated], $lineIds($all));
        $all->assertJsonPath('stats.lines_without_date', 0);

        $horizon = $this->postJson(route('nesting.compute'), ['delivery_to' => '2026-12-31'])->assertOk();
        $this->assertSame([$late, $soon], $lineIds($horizon));
        $horizon->assertJsonPath('stats.lines_without_date', 1);

        $range = $this->postJson(route('nesting.compute'), [
            'delivery_from' => '2026-12-01', 'delivery_to' => '2026-12-31',
        ])->assertOk();
        $this->assertSame([$soon], $lineIds($range));

        $this->postJson(route('nesting.compute'), [
            'delivery_from' => '2026-12-31', 'delivery_to' => '2026-12-01',
        ])->assertStatus(422);
    }

    /**
     * Without a material component, a tube laser cuts lengths: the line goes
     * to the bar packing on its X length (no DXF needed), a sheet laser still
     * nests it as a sheet.
     *
     * @test
     */
    public function a_tube_laser_without_material_component_cuts_the_line_length(): void
    {
        config([
            'services.nestengine.enabled' => true,
            'services.nestengine.url'     => 'http://nestengine.test',
        ]);
        Http::fake(['nestengine.test/healthz' => Http::response(['status' => 'ok'])]);

        $order = Orders::factory()->create(['statu' => 2]);
        $line = function (string $kind, ?float $x, ?float $y) use ($order) {
            $line = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 2]);
            OrderLineDetails::updateOrCreate(['order_lines_id' => $line->id], [
                'material' => 'Inox 304L', 'thickness' => 4, 'x_size' => $x, 'y_size' => $y,
            ]);
            $service = MethodsServices::factory()->create(['type' => 1, 'is_nesting' => true, 'equipment_kind' => $kind]);
            Task::factory()->create(['order_lines_id' => $line->id, 'methods_services_id' => $service->id, 'component_id' => null]);

            return $line->id;
        };
        $tube      = $line('laser_tube', 4000, 120);
        $noProfile = $line('laser_tube', 1500, null);
        $noLength  = $line('laser_tube', null, null);
        $sheet     = $line('laser_sheet', 400, 300);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('nesting.compute'), [])
            ->assertOk();

        $groups = collect($response->json('services'))->flatMap(fn ($s) => $s['groups']);
        $bars = $groups->where('nest_type', 'bar');
        $pieces = $bars->flatMap(fn ($g) => $g['pieces'])->keyBy('line_id');

        $this->assertEquals(4000, $pieces[$tube]['length']);
        $this->assertEquals(1500, $pieces[$noProfile]['length']);
        $this->assertSame([$noLength], collect($response->json('missing_geometry'))->pluck('line_id')->all());
        $this->assertSame([], $response->json('missing_material'));
        $this->assertTrue($bars->every(fn ($g) => !isset($g['engine_skipped'])));

        $sheetGroup = $groups->firstWhere('nest_type', 'sheet');
        $this->assertSame([$sheet], collect($sheetGroup['pieces'])->pluck('line_id')->all());
    }

    /**
     * A round bar or tube (circular specifications filled) is identified by its
     * diameter: it becomes the profile Y, without Z, even when Y is empty.
     *
     * @test
     */
    public function the_diameter_is_the_profile_of_a_round_bar(): void
    {
        config([
            'services.nestengine.enabled' => true,
            'services.nestengine.url'     => 'http://nestengine.test',
        ]);
        Http::fake(['nestengine.test/healthz' => Http::response(['status' => 'ok'])]);

        $order = Orders::factory()->create(['statu' => 2]);
        $service = MethodsServices::factory()->create(['type' => 1, 'is_nesting' => true, 'equipment_kind' => 'saw']);
        $line = function (array $detail) use ($order, $service) {
            $line = OrderLines::factory()->create(['orders_id' => $order->id, 'qty' => 1]);
            OrderLineDetails::updateOrCreate(['order_lines_id' => $line->id], ['material' => 'S235', 'x_size' => 800] + $detail);
            Task::factory()->create(['order_lines_id' => $line->id, 'methods_services_id' => $service->id, 'component_id' => null]);

            return $line->id;
        };
        $round = $line(['diameter' => 50]);
        $square = $line(['y_size' => 40, 'z_size' => 40]);

        $groups = collect($this->actingAs(User::factory()->create())
            ->postJson(route('nesting.compute'), [])
            ->assertOk()
            ->json('services'))->flatMap(fn ($s) => $s['groups'])->where('nest_type', 'bar');

        $groupOf = fn (int $lineId) => $groups->first(fn ($g) => collect($g['pieces'])->contains('line_id', $lineId));
        $this->assertEquals([50, 0], [$groupOf($round)['y_size'], $groupOf($round)['z_size']]);
        $this->assertEquals([40, 40], [$groupOf($square)['y_size'], $groupOf($square)['z_size']]);
    }

    /**
     * An SVG goes to the engine only if /version lists it: an older engine
     * ignores `svgFile` and would reject the whole group's job.
     *
     * @test
     */
    public function svg_parts_are_sent_only_to_an_engine_that_reads_them(): void
    {
        $client = new NestEngineClient('http://nestengine.test');

        Http::fakeSequence('nestengine.test/version')
            ->push(['inputFormats' => ['dxf', 'svg']])
            ->push(['engine' => 'NestEngine'])
            ->push('', 404);

        $this->assertTrue($client->supportsSvg());
        $this->assertFalse($client->supportsSvg(), 'engine without inputFormats');
        $this->assertFalse($client->supportsSvg(), 'engine without /version');
    }
}

<?php

namespace Tests\Feature\Products;

use App\Exports\SheetStockExport;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Products\Products;
use App\Models\Products\StockLocation;
use App\Models\Products\StockLocationProducts;
use App\Models\Products\StockMove;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Export Excel des tôles et chutes de l'écran du stock : mêmes pièces que l'API des
 * chutes, limité aux articles imbriqués (tôle / barre) ou qui ont une chute.
 */
class SheetStockExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);

        $this->user = User::factory()->create();
        Permission::firstOrCreate(['name' => 'stock-lot-serial-management', 'guard_name' => 'web']);
        $this->user->givePermissionTo('stock-lot-serial-management');

        StockLocation::query()->exists() || StockLocation::factory()->create();
        $service = MethodsServices::factory()->create(['type' => 3]);
        $sheetFamily = MethodsFamilies::factory()->create(['methods_services_id' => $service->id, 'nest_type' => 'sheet']);
        $otherFamily = MethodsFamilies::factory()->create(['methods_services_id' => $service->id, 'nest_type' => null]);
        MethodsUnits::factory()->create(['code' => 'PC']);

        $sheet = Products::factory()->create([
            'code' => 'TOLE-S235-3', 'methods_families_id' => $sheetFamily->id,
            'material' => 'S235', 'thickness' => 3, 'x_size' => 1500, 'y_size' => 3000, 'z_size' => 3,
        ]);
        $slp = StockLocationProducts::factory()->create(['products_id' => $sheet->id]);
        $slp->update(['unit_cost' => 90]);

        // 3 tôles, 1 sortie, 1 chute 1500 × 1000 remise en stock.
        $this->move($slp, 3, 1500, 3000, 3);
        $exit = $this->move($slp, 1, 1500, 3000, 2);
        StockMove::create([
            'user_id' => $this->user->id, 'qty' => 1, 'stock_location_products_id' => $slp->id, 'typ_move' => 5,
            'x_size' => 1500, 'y_size' => 1000, 'z_size' => 3, 'component_price' => 30,
        ])->forceFill(['remnant_source_move_id' => $exit->id])->save();

        // Visserie en stock : jamais dans l'export.
        $screw = Products::factory()->create(['code' => 'VIS-M6', 'methods_families_id' => $otherFamily->id]);
        $this->move(StockLocationProducts::factory()->create(['products_id' => $screw->id]), 100, null, null, 3);
    }

    private function move(StockLocationProducts $slp, float $qty, ?float $x, ?float $y, int $type): StockMove
    {
        return StockMove::create([
            'user_id' => $this->user->id, 'qty' => $qty, 'stock_location_products_id' => $slp->id, 'typ_move' => $type,
            'x_size' => $x, 'y_size' => $y, 'z_size' => $x ? 3 : null, 'component_price' => 90,
        ]);
    }

    public function test_sheets_and_offcuts_are_exported_without_other_articles(): void
    {
        Excel::fake();

        $this->actingAs($this->user)->get(route('products.stock.sheets.export'))->assertOk();

        Excel::assertDownloaded('toles-chutes-' . now()->format('Y-m-d') . '.xlsx', function (SheetStockExport $export) {
            $rows = $export->collection();
            $this->assertSame(['TOLE-S235-3'], $rows->pluck('product.code')->unique()->values()->all());
            $this->assertSame([false, true], $rows->pluck('is_remnant')->sort()->values()->all());

            $remnant = $export->map($rows->firstWhere('is_remnant', true));
            $this->assertSame([1500.0, 1000.0, 1.0, 1.5], [$remnant[5], $remnant[6], $remnant[7], $remnant[8]]);
            $this->assertSame(30.0, (float) $remnant[14]);

            $sheet = $export->map($rows->firstWhere('is_remnant', false));
            $this->assertSame(2.0, $sheet[7]);
            $this->assertSame(180.0, (float) $sheet[14]);

            return true;
        });
    }

    public function test_offcuts_only(): void
    {
        Excel::fake();

        $this->actingAs($this->user)->get(route('products.stock.sheets.export', ['scope' => 'remnants']))->assertOk();

        Excel::assertDownloaded('chutes-' . now()->format('Y-m-d') . '.xlsx', function (SheetStockExport $export) {
            return $export->collection()->count() === 1 && $export->collection()->first()['is_remnant'];
        });
    }

    public function test_user_without_the_permission_is_refused(): void
    {
        $this->user->permissions()->detach();
        $this->user->forgetCachedPermissions();

        $this->actingAs($this->user)->get(route('products.stock.sheets.export'))->assertForbidden();
    }
}

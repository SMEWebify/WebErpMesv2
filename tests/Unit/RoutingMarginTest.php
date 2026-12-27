<?php

namespace Tests\Unit;

use App\Models\Methods\MethodsStandardNomenclature;
use App\Models\Planning\SubAssembly;
use App\Models\Products\Products;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\QuoteLines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Marge de la gamme et de la nomenclature (articles, lignes de devis / commande,
 * sous-ensembles, gammes standard) : un coût nul avec un prix positif divisait par zéro.
 */
class RoutingMarginTest extends TestCase
{
    public static function models(): array
    {
        return [
            'article'          => [Products::class],
            'ligne de devis'   => [QuoteLines::class],
            'ligne de commande'=> [OrderLines::class],
            'sous-ensemble'    => [SubAssembly::class],
            'gamme standard'   => [MethodsStandardNomenclature::class],
        ];
    }

    private function model(string $class, float $price, float $cost)
    {
        $model = $this->createPartialMock($class, [
            'getTechnicalCutTotalUnitPricettribute', 'getTechnicalCutTotalUnitCostAttribute',
            'getBOMTotalUnitPricettribute', 'getBOMTotalUnitCostAttribute',
        ]);
        $model->method('getTechnicalCutTotalUnitPricettribute')->willReturn($price);
        $model->method('getTechnicalCutTotalUnitCostAttribute')->willReturn($cost);
        $model->method('getBOMTotalUnitPricettribute')->willReturn($price);
        $model->method('getBOMTotalUnitCostAttribute')->willReturn($cost);

        return $model;
    }

    #[DataProvider('models')]
    public function test_a_zero_cost_gives_no_margin_instead_of_a_division_by_zero(string $class): void
    {
        $model = $this->model($class, 120, 0);

        $this->assertSame(0, $model->getTechnicalCutTMarginAttribute());
        $this->assertSame(0, $model->getBOMTMarginAttribute());
    }

    #[DataProvider('models')]
    public function test_the_margin_is_computed_on_the_cost(string $class): void
    {
        $model = $this->model($class, 120, 100);

        $this->assertEquals(20.0, $model->getTechnicalCutTMarginAttribute());
        $this->assertEquals(20.0, $model->getBOMTMarginAttribute());
        $this->assertSame(0, $this->model($class, 0, 100)->getBOMTMarginAttribute());
    }
}

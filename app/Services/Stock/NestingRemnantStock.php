<?php

namespace App\Services\Stock;

use App\Models\Products\Products;
use App\Models\Products\StockLocationProducts;

/**
 * Chutes de tôle en stock proposées à NestEngine (API v2) pour un groupe
 * (matière, épaisseur) du besoin matière. Lecture seule : rien n'est réservé,
 * la chute ne sort du stock qu'à la déclaration de découpe.
 *
 * - Seules les chutes **sans dessin** sont proposées : le moteur n'imbrique que
 *   sur des rectangles, et une chute dessinée (contour réel, encoche) serait
 *   prise pour son rectangle englobant. Les autres sont comptées à part.
 * - Une chute n'est proposée qu'**une fois par calcul** : deux groupes de même
 *   matière et épaisseur (deux postes de découpe) lancent deux jobs en
 *   parallèle, qui ne doivent pas compter les mêmes chutes. Le premier groupe
 *   les reçoit toutes.
 *
 * Une instance par calcul (état des chutes déjà proposées).
 */
class NestingRemnantStock
{
    private const THICKNESS_TOLERANCE = 0.001;

    /** @var array<string, true> groupes (matière|épaisseur) déjà servis */
    private array $served = [];

    private int $nextId = 1;

    public function __construct(private readonly SheetRemnants $remnants)
    {
    }

    /**
     * @return array{
     *     offered: array<int, array{id: string, w: float, h: float, qty: int, product_id: int, product_code: ?string, batch_code: ?string, heat_number: ?string, location: ?string}>,
     *     with_drawing: int,
     *     already_offered: bool
     * }
     */
    public function forGroup(string $material, float $thickness): array
    {
        // Même rapprochement que l'écran (« Besoin tôles ») : casse et espaces
        // ignorés, « S235 JR » de la ligne = « S235JR » de l'article.
        $material = self::normalizeMaterial($material);
        $key = $material.'|'.round($thickness, 3);
        if (isset($this->served[$key])) {
            return ['offered' => [], 'with_drawing' => 0, 'already_offered' => true];
        }
        $this->served[$key] = true;

        if ($material === '' || $thickness <= 0) {
            return ['offered' => [], 'with_drawing' => 0, 'already_offered' => false];
        }

        $products = Products::query()
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->where('methods_families.nest_type', 'sheet')
            ->whereRaw("LOWER(REPLACE(products.material, ' ', '')) = ?", [$material])
            ->whereBetween('products.thickness', [$thickness - self::THICKNESS_TOLERANCE, $thickness + self::THICKNESS_TOLERANCE])
            ->pluck('products.code', 'products.id');

        $pieces = collect($this->remnants->available($products->keys()->all()))
            ->filter(fn ($p) => $p['is_remnant']
                && (float) $p['x_size'] > 0 && (float) $p['y_size'] > 0
                && (int) floor($p['qty'] + 0.0001) >= 1);

        [$drawn, $plain] = $pieces->partition(fn ($p) => ! empty($p['drawings']));

        $locations = StockLocationProducts::with('StockLocation:id,code,label')
            ->whereIn('id', $plain->pluck('slp_id')->unique())
            ->get(['id', 'stock_locations_id'])
            ->mapWithKeys(fn ($slp) => [$slp->id => $slp->StockLocation?->code ?? $slp->StockLocation?->label]);

        $offered = $plain
            ->sortByDesc(fn ($p) => (float) $p['x_size'] * (float) $p['y_size'])
            ->map(fn ($p) => [
                'id'           => 'R'.$this->nextId++,
                'w'            => (float) $p['x_size'],
                'h'            => (float) $p['y_size'],
                'qty'          => (int) floor($p['qty'] + 0.0001),
                'product_id'   => (int) $p['products_id'],
                'product_code' => $products[$p['products_id']] ?? null,
                'batch_code'   => $p['batch_code'] ?? null,
                'heat_number'  => $p['heat_number'] ?? null,
                'location'     => $locations[$p['slp_id']] ?? null,
            ])
            ->values()
            ->all();

        return [
            'offered'         => $offered,
            'with_drawing'    => (int) $drawn->sum(fn ($p) => floor($p['qty'] + 0.0001)),
            'already_offered' => false,
        ];
    }

    /** Matière comparée sans casse ni espaces. */
    public static function normalizeMaterial(string $material): string
    {
        return mb_strtolower(preg_replace('/[\s\x{00A0}]+/u', '', $material) ?? '');
    }
}

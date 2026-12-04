<?php

namespace App\Services\Products;

use App\Models\Methods\MethodsFamilies;
use App\Models\Products\Products;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Articles proposés par les catalogues standard (tôles, tubes, visserie) et
 * leur création dans la base article. Le catalogue PROPOSE : rien n'existe
 * tant que l'utilisateur n'a pas validé, un code déjà présent n'est jamais
 * touché, et un article existant de même géométrie (codes du client) est
 * signalé sans être recréé par défaut.
 *
 * Mêmes codes que Nest4Quote (CatalogCodes) : un devis chiffré avec ces
 * articles retrouve les articles de l'ERP sans synchronisation.
 */
class ProductCatalogProposals
{
    public const KINDS = ['sheet', 'tube', 'article'];

    /** Famille d'imbrication exigée : sans elle, nesting et chutes ne voient pas l'article. */
    private const NEST_TYPES = ['sheet' => 'sheet', 'tube' => 'bar'];

    private const TOLERANCE_MM = 0.5;

    public function __construct(private CatalogReference $reference)
    {
    }

    /**
     * @param  array  $selection  sheet : material, thicknesses[], formats[{w,h}] ;
     *                            tube : material, refs[], bar_length ; article : refs[]
     * @return list<array{code: string, label: string, attributes: array, purchased_price: ?float, status: string, existing_code: ?string}>
     */
    public function propose(string $kind, array $selection): array
    {
        $rows = match ($kind) {
            'sheet'   => $this->sheetRows($selection),
            'tube'    => $this->tubeRows($selection),
            'article' => $this->articleRows($selection),
        };

        return $this->markExisting($kind, $rows);
    }

    /**
     * Crée les articles retenus (par code), jamais ceux dont le code existe.
     *
     * @return array{created: list<string>, skipped: list<string>}
     */
    public function store(string $kind, array $selection, array $codes, int $familyId, int $unitId, bool $withPrices): array
    {
        $family = MethodsFamilies::findOrFail($familyId);
        $nestType = self::NEST_TYPES[$kind] ?? null;
        if ($nestType !== null && $family->nest_type !== $nestType) {
            throw ValidationException::withMessages([
                'family_id' => __('product_catalog.family_nest_type', ['type' => __('product_catalog.nest_types.' . $nestType)]),
            ]);
        }

        $wanted = array_flip($codes);
        $created = [];
        $skipped = [];

        DB::transaction(function () use ($kind, $selection, $wanted, $family, $unitId, $withPrices, &$created, &$skipped) {
            foreach ($this->propose($kind, $selection) as $row) {
                if (! isset($wanted[$row['code']])) {
                    continue;
                }
                // Verrou : deux validations simultanées ne créent pas deux fois le code.
                if ($row['status'] === 'exists' || Products::where('code', $row['code'])->lockForUpdate()->exists()) {
                    $skipped[] = $row['code'];
                    continue;
                }
                Products::create($row['attributes'] + [
                    'code'                => $row['code'],
                    'label'               => $row['label'],
                    'methods_services_id' => $family->methods_services_id,
                    'methods_families_id' => $family->id,
                    'methods_units_id'    => $unitId,
                    'purchased'           => 1,
                    'sold'                => 0,
                    'purchased_price'     => $withPrices && $row['purchased_price'] !== null ? $row['purchased_price'] : 0,
                ]);
                $created[] = $row['code'];
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    private function sheetRows(array $selection): array
    {
        $material = $this->reference->material((string) ($selection['material'] ?? ''));
        if (! $material) {
            return [];
        }
        $rows = [];
        foreach (array_unique(array_map('floatval', $selection['thicknesses'] ?? [])) as $t) {
            foreach ($selection['formats'] ?? [] as $format) {
                $big = max((float) $format['w'], (float) $format['h']);
                $small = min((float) $format['w'], (float) $format['h']);
                $code = CatalogCodes::sheet($material['code'], $t, $big, $small);
                if ($code === '') {
                    continue;
                }
                $weight = round($big * $small * $t * (float) $material['density'] / 1e6, 3);
                $priceKg = $this->reference->priceKg($material, $t);
                $rows[$code] = [
                    'code'  => $code,
                    'label' => __('product_catalog.labels.sheet', [
                        'material' => $material['name'], 'thickness' => CatalogCodes::number($t),
                        'format' => CatalogCodes::number($big) . '×' . CatalogCodes::number($small),
                    ]),
                    'attributes' => [
                        'material' => $material['name'], 'thickness' => $t,
                        'x_size' => $big, 'y_size' => $small, 'weight' => $weight,
                    ],
                    'purchased_price' => $priceKg !== null ? round($weight * $priceKg, 2) : null,
                ];
            }
        }

        return array_values($rows);
    }

    private function tubeRows(array $selection): array
    {
        $material = $this->reference->material((string) ($selection['material'] ?? ''));
        if (! $material) {
            return [];
        }
        $length = (float) ($selection['bar_length'] ?? 6000) ?: 6000.0;
        $tubes = $this->reference->tubes();
        $rows = [];
        foreach (array_unique($selection['refs'] ?? []) as $ref) {
            $tube = $tubes[$ref] ?? null;
            $code = $tube ? CatalogCodes::tube($material['code'], $tube['ref']) : '';
            if ($code === '') {
                continue;
            }
            $kgPerM = self::kgPerMetre($tube, (float) $material['density']);
            $weight = round($kgPerM * $length / 1000, 3);
            $priceKg = $this->reference->priceKg($material, (float) ($tube['t'] ?? 0));
            $round = $tube['type'] === 'chs';
            $rows[$code] = [
                'code'  => $code,
                'label' => __('product_catalog.labels.tube', [
                    'name' => $tube['name'], 'material' => $material['name'], 'length' => CatalogCodes::number($length),
                ]),
                // Barre : longueur = X, profil = Y × Z ; un tube rond porte son diamètre.
                'attributes' => [
                    'material'  => $material['name'],
                    'x_size'    => $length,
                    'y_size'    => $round ? null : $tube['h'],
                    'z_size'    => $round ? null : $tube['w'],
                    'diameter'  => $round ? $tube['h'] : null,
                    'thickness' => $tube['t'],
                    'weight'    => $weight,
                ],
                'purchased_price' => $priceKg !== null ? round($weight * $priceKg, 2) : null,
            ];
        }

        return array_values($rows);
    }

    private function articleRows(array $selection): array
    {
        $articles = $this->reference->articles();
        $rows = [];
        foreach (array_unique($selection['refs'] ?? []) as $ref) {
            $article = $articles[$ref] ?? null;
            if (! $article) {
                continue;
            }
            $rows[] = [
                'code'            => $article['ref'],
                'label'           => mb_substr($article['name'], 0, 255),
                'attributes'      => [],
                'purchased_price' => $article['price'] !== null ? (float) $article['price'] : null,
            ];
        }

        return $rows;
    }

    /** Statut de chaque proposition : nouveau, code existant, ou article semblable sous un autre code. */
    private function markExisting(string $kind, array $rows): array
    {
        $existing = Products::whereIn('code', array_column($rows, 'code'))->pluck('code')->flip();
        $similar = $kind === 'article' ? collect() : $this->similarCandidates($rows);

        return array_map(function (array $row) use ($existing, $similar, $kind) {
            if (isset($existing[$row['code']])) {
                return $row + ['status' => 'exists', 'existing_code' => $row['code']];
            }
            $match = $similar->first(fn ($p) => $this->sameGeometry($kind, $row['attributes'], $p));

            return $row + ['status' => $match ? 'similar' : 'new', 'existing_code' => $match?->code];
        }, $rows);
    }

    private function similarCandidates(array $rows)
    {
        $thicknesses = array_filter(array_map(fn ($r) => $r['attributes']['thickness'] ?? null, $rows));
        if ($thicknesses === []) {
            return collect();
        }

        return Products::query()
            ->whereNotNull('material')
            ->whereBetween('thickness', [min($thicknesses) - 0.001, max($thicknesses) + 0.001])
            ->get(['code', 'material', 'thickness', 'x_size', 'y_size', 'z_size', 'diameter']);
    }

    private function sameGeometry(string $kind, array $a, Products $p): bool
    {
        $near = fn ($x, $y) => abs((float) $x - (float) $y) <= self::TOLERANCE_MM;
        $norm = fn ($m) => mb_strtolower(preg_replace('/\s+/u', '', (string) $m));
        if ($norm($p->material) !== $norm($a['material']) || abs((float) $p->thickness - (float) $a['thickness']) > 0.001) {
            return false;
        }
        if ($kind === 'sheet') {
            return ($near($p->x_size, $a['x_size']) && $near($p->y_size, $a['y_size']))
                || ($near($p->x_size, $a['y_size']) && $near($p->y_size, $a['x_size']));
        }
        if ($a['diameter'] !== null) {
            return $near($p->diameter, $a['diameter']);
        }

        // Profil Y × Z, tourné admis ; longueur de barre non comparée.
        return ($near($p->y_size, $a['y_size']) && $near($p->z_size, $a['z_size']))
            || ($near($p->y_size, $a['z_size']) && $near($p->z_size, $a['y_size']));
    }

    /** Masse linéique (kg/m), même calcul que Nest4Quote (tubeKgPerMetre). */
    public static function kgPerMetre(array $tube, float $density): float
    {
        if (($tube['kg_per_m'] ?? 0) > 0) {
            return (float) $tube['kg_per_m'] * $density / 7.85;
        }
        $h = (float) ($tube['h'] ?? 0);
        $w = (float) ($tube['w'] ?? 0);
        $t = (float) ($tube['t'] ?? 0);
        $area = match ($tube['type']) {
            'chs'   => M_PI / 4 * ($h * $h - ($h - 2 * $t) ** 2),
            'rhs'   => 2 * $t * ($h + $w - 2 * $t),
            'flat'  => $h * $w,
            'angle' => $t * ($h + $w - $t),
            'ipe'   => 2 * ($w * $t) + ($h - 2 * $t) * $t,
            default => $h * $w - ($h - 2 * $t) * ($w - 2 * $t),
        };

        return $area * $density / 1000;
    }
}

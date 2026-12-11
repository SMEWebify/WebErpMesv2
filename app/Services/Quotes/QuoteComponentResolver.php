<?php

namespace App\Services\Quotes;

use App\Models\Methods\MethodsServices;
use App\Models\Products\Products;
use App\Services\Products\MaterialKey;

/**
 * Article matière (composant) d'une ligne de nomenclature reçue par l'API des
 * devis. Le logiciel de chiffrage ne connaît pas les codes article du client :
 * l'ERP retrouve la tôle par matière, épaisseur et format, comme l'imbrication.
 *
 * Ne lève jamais : sans article certain, la ligne reste sans composant (comme
 * avant) et un avertissement est renvoyé à l'appelant.
 */
class QuoteComponentResolver
{
    /** Écart toléré sur l'épaisseur (mm) et le format (mm). */
    private const THICKNESS_TOLERANCE = 0.001;
    private const FORMAT_TOLERANCE    = 0.5;

    /**
     * @param  array  $task  données de la tâche reçues (material, thickness, component)
     * @return array{id: ?int, warning: ?string}
     */
    public function resolve(array $task, int $serviceType): array
    {
        // Recherche seulement sur demande (clé `component` envoyée) : la quantité
        // d'une ligne rattachée est en unité de l'article (fraction de tôle par
        // pièce). Un appelant qui envoie « 1 par pièce » ne doit pas réserver ni
        // acheter une tôle entière par pièce.
        if (! \is_array($task['component'] ?? null)) {
            return ['id' => null, 'warning' => null];
        }
        $component = $task['component'];
        $label     = (string) ($task['label'] ?? '');

        if (! empty($component['code'])) {
            $id = Products::where('code', $component['code'])->value('id');

            return $id
                ? ['id' => (int) $id, 'warning' => null]
                : ['id' => null, 'warning' => __('api_quotes.component_code_unknown', ['code' => $component['code'], 'label' => $label])];
        }

        // Recherche automatique : tôles seulement (familles d'imbrication « sheet »).
        if ($serviceType !== MethodsServices::TYPE_RAW_SHEET) {
            return ['id' => null, 'warning' => null];
        }

        $material  = self::normalize((string) ($task['material'] ?? ''));
        $thickness = isset($task['thickness']) ? (float) $task['thickness'] : 0.0;
        if ($material === '' || $thickness <= 0) {
            return ['id' => null, 'warning' => null];
        }

        $x = isset($component['x_size']) ? (float) $component['x_size'] : 0.0;
        $y = isset($component['y_size']) ? (float) $component['y_size'] : 0.0;

        $candidates = Products::query()
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->where('methods_families.nest_type', 'sheet')
            ->whereBetween('products.thickness', [$thickness - self::THICKNESS_TOLERANCE, $thickness + self::THICKNESS_TOLERANCE])
            ->get(['products.id', 'products.code', 'products.material', 'products.x_size', 'products.y_size'])
            ->filter(fn ($p) => self::normalize((string) $p->material) === $material)
            ->filter(fn ($p) => ($x <= 0 || $y <= 0) || self::sameFormat((float) $p->x_size, (float) $p->y_size, $x, $y))
            ->values();

        $context = [
            'label'     => $label,
            'material'  => $task['material'],
            'thickness' => $thickness,
            'format'    => ($x > 0 && $y > 0) ? $x . '×' . $y : '-',
        ];

        if ($candidates->count() === 1) {
            return ['id' => (int) $candidates->first()->id, 'warning' => null];
        }
        if ($candidates->isEmpty()) {
            return ['id' => null, 'warning' => __('api_quotes.component_not_found', $context)];
        }

        return ['id' => null, 'warning' => __('api_quotes.component_ambiguous', $context + [
            'codes' => $candidates->pluck('code')->take(5)->implode(', '),
        ])];
    }

    /** Casse et espaces ignorés, code ou nom de la matière : « 304L » = « Inox 304L ». */
    public static function normalize(string $material): string
    {
        return MaterialKey::of($material);
    }

    /** Même format, tôle tournée comprise. */
    private static function sameFormat(float $px, float $py, float $x, float $y): bool
    {
        $t = self::FORMAT_TOLERANCE;

        return (abs($px - $x) <= $t && abs($py - $y) <= $t)
            || (abs($px - $y) <= $t && abs($py - $x) <= $t);
    }
}

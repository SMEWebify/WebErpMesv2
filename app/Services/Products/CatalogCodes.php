<?php

namespace App\Services\Products;

/**
 * Règle des codes article proposés par les catalogues standard (tôles, tubes).
 *
 * Même règle dans Nest4Quote (front et Python) : tests/Fixtures/catalog-codes.json
 * fait foi pour les deux. Les deux catalogues proposent ainsi les mêmes codes
 * sans se synchroniser. La visserie garde sa référence normalisée telle quelle.
 */
class CatalogCodes
{
    /** 3 → "3", 1.50 → "1.5" (3 décimales au plus, point décimal). */
    public static function number(float $n): string
    {
        $v = round($n * 1000) / 1000;

        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    }

    /** TOL-{matière}-{épaisseur}-{grand côté}x{petit côté} ; '' sans matière. */
    public static function sheet(?string $material, float $thickness, float $x, float $y): string
    {
        $mat = self::material($material);
        if ($mat === '' || $thickness <= 0 || $x <= 0 || $y <= 0) {
            return '';
        }

        return 'TOL-' . $mat . '-' . self::number($thickness)
            . '-' . self::number(max($x, $y)) . 'x' . self::number(min($x, $y));
    }

    /** TUB-{matière}-{réf. ISO} ; '' sans matière ou réf. */
    public static function tube(?string $material, ?string $isoRef): string
    {
        $mat = self::material($material);
        $ref = trim((string) $isoRef);

        return $mat !== '' && $ref !== '' ? 'TUB-' . $mat . '-' . $ref : '';
    }

    private static function material(?string $material): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', (string) $material));
    }
}

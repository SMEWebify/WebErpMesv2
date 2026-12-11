<?php

namespace App\Services\Products;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Clé de comparaison d'une matière. Nest4Quote envoie le **code** de la matière
 * (« 304L »), le catalogue standard écrit son **nom** (« Inox 304L ») : les deux
 * désignent la même matière de la référence commune (`CatalogReference`).
 *
 * Casse et espaces ignorés ; code, nom ou identifiant d'une matière de la
 * référence ramenés à son code. Une matière hors référence (saisie du client)
 * reste comparée telle quelle, sans casse ni espaces.
 */
final class MaterialKey
{
    /** @var array<string, string>|null écriture normalisée → clé */
    private static ?array $aliases = null;

    public static function of(?string $material): string
    {
        $norm = self::normalize($material);

        return self::aliases()[$norm] ?? $norm;
    }

    /**
     * Toutes les écritures normalisées de la même matière (pour un `IN` SQL).
     *
     * @return list<string>
     */
    public static function variants(?string $material): array
    {
        $key = self::of($material);
        if ($key === '') {
            return [];
        }

        $variants = array_keys(array_filter(self::aliases(), fn ($k) => $k === $key));

        return array_values(array_unique([$key, self::normalize($material), ...$variants]));
    }

    /**
     * Restreint la requête aux lignes dont `$column` est la même matière.
     *
     * @template TBuilder of EloquentBuilder|QueryBuilder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function constrain(EloquentBuilder|QueryBuilder $query, string $column, ?string $material): EloquentBuilder|QueryBuilder
    {
        $variants = self::variants($material);
        if ($variants === []) {
            return $query->whereRaw('1 = 0');
        }

        $placeholders = implode(', ', array_fill(0, \count($variants), '?'));

        return $query->whereRaw("LOWER(REPLACE({$column}, ' ', '')) IN ({$placeholders})", $variants);
    }

    public static function normalize(?string $material): string
    {
        return mb_strtolower(preg_replace('/[\s\x{00A0}]+/u', '', (string) $material) ?? '');
    }

    /** @return array<string, string> */
    private static function aliases(): array
    {
        if (self::$aliases !== null) {
            return self::$aliases;
        }

        $aliases = [];
        foreach (app(CatalogReference::class)->all()['materials'] ?? [] as $m) {
            $key = self::normalize($m['code'] ?? '');
            if ($key === '') {
                continue;
            }
            foreach ([$m['code'] ?? '', $m['name'] ?? '', $m['id'] ?? ''] as $alias) {
                $alias = self::normalize($alias);
                if ($alias !== '') {
                    $aliases[$alias] ??= $key;
                }
            }
        }

        return self::$aliases = $aliases;
    }
}

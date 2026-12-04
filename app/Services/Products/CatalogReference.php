<?php

namespace App\Services\Products;

/**
 * Référence des catalogues standard (matières, profilés ISO, visserie), copie
 * de celle de Nest4Quote : resources/data/catalog/reference.json, régénérée par
 * `node tools/catalog/build-reference.mjs`. Lecture seule.
 */
class CatalogReference
{
    private ?array $data = null;

    public function all(): array
    {
        return $this->data ??= json_decode(
            file_get_contents(resource_path('data/catalog/reference.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );
    }

    public function version(): string
    {
        return (string) ($this->all()['version'] ?? '');
    }

    public function material(string $id): ?array
    {
        return collect($this->all()['materials'])->firstWhere('id', $id);
    }

    /** @return array<string, array> profilés par réf. ISO */
    public function tubes(): array
    {
        return collect($this->all()['tubes'])->keyBy('ref')->all();
    }

    /** @return array<string, array> articles par réf. */
    public function articles(): array
    {
        return collect($this->all()['articles'])->keyBy('ref')->all();
    }

    /** Prix indicatif €/kg de la matière à l'épaisseur la plus proche. */
    public function priceKg(array $material, float $thickness): ?float
    {
        $best = null;
        foreach ($material['thicknesses'] ?? [] as $row) {
            if ($row['price_kg'] === null) {
                continue;
            }
            if ($best === null || abs($row['t'] - $thickness) < abs($best['t'] - $thickness)) {
                $best = $row;
            }
        }

        return $best ? (float) $best['price_kg'] : null;
    }
}

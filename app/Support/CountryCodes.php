<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Pays saisi en texte libre (adresse client, écran Société) → code ISO 3166-1 alpha-2.
 *
 * Noms repris de resources/data/country-names.php (anglais, français, allemand, espagnol,
 * italien, libellés de la liste de l'écran Société). Casse, accents, ponctuation et « & »
 * ignorés. Aucune dépendance à l'extension intl.
 */
final class CountryCodes
{
    /** @var array<string, string>|null */
    private static ?array $names = null;

    /** Code ISO du pays, ou null s'il n'est pas reconnu. Vide = null. */
    public static function resolve(?string $value): ?string
    {
        $key = self::normalize((string) $value);

        if ($key === '') {
            return null;
        }

        $names = self::names();

        // Alias d'abord : « UK » est un nom courant, pas un code ISO.
        if (isset($names[$key])) {
            return $names[$key];
        }

        $code = strtoupper($key);

        return preg_match('/^[A-Z]{2}$/', $code) && in_array($code, $names, true) ? $code : null;
    }

    public static function normalize(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', str_replace('&', ' and ', strtolower(Str::ascii($value)))));
    }

    /** @return array<string, string> */
    private static function names(): array
    {
        return self::$names ??= require resource_path('data/country-names.php');
    }
}

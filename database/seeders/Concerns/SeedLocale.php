<?php

namespace Database\Seeders\Concerns;

/**
 * Langue des libellés écrits par les seeders.
 *
 * SEED_LOCALE (config `app.seed_locale`, ou variable du shell au lancement :
 * `$env:SEED_LOCALE='fr'; php artisan db:seed`), à défaut la langue de
 * l'application. `fr_FR` vaut `fr`.
 *
 * - Libellés courts : `resources/lang/{fr,en}/seeders.php`, lus par text().
 * - Contenus longs (trames de devis…) : `database/seeders/data/{nom}.{langue}.php`,
 *   lus par data().
 * Une langue sans traduction retombe sur l'anglais. Les codes (KG, CP, LAS…)
 * ne changent jamais : seul le libellé suit la langue.
 */
final class SeedLocale
{
    public const FALLBACK = 'en';

    public static function locale(): string
    {
        $locale = config('app.seed_locale') ?: env('SEED_LOCALE') ?: config('app.locale') ?: self::FALLBACK;

        return strtolower(strtok(str_replace('-', '_', (string) $locale), '_'));
    }

    public static function text(string $key, array $replace = []): string
    {
        return __('seeders.' . $key, $replace, self::locale());
    }

    public static function data(string $name): array
    {
        foreach ([self::locale(), self::FALLBACK] as $locale) {
            $path = database_path("seeders/data/{$name}.{$locale}.php");
            if (is_file($path)) {
                return require $path;
            }
        }

        throw new \RuntimeException("Données de seeder introuvables : {$name}");
    }
}

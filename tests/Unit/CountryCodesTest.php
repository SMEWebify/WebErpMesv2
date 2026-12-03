<?php

namespace Tests\Unit;

use App\Support\CountryCodes;
use Tests\TestCase;

/** Pays saisi en texte libre → code ISO 3166-1 alpha-2 (#1243). */
class CountryCodesTest extends TestCase
{
    public function test_names_are_recognised_in_several_languages_and_spellings(): void
    {
        foreach ([
            'Austria' => 'AT', 'Autriche' => 'AT', 'Österreich' => 'AT', 'at' => 'AT',
            'France' => 'FR', 'Pays-Bas' => 'NL', 'Royaume-Uni' => 'GB', 'UK' => 'GB',
            'États-Unis' => 'US', 'Suisse' => 'CH', '  BELGIQUE ' => 'BE',
            // Libellés de la liste de l'écran Société.
            'Bosnia and Herzegovina' => 'BA', 'Korea, Republic of' => 'KR', 'Czech Republic' => 'CZ',
        ] as $value => $code) {
            $this->assertSame($code, CountryCodes::resolve($value), $value);
        }
    }

    public function test_unknown_or_empty_values_are_not_guessed(): void
    {
        foreach (['', null, 'Atlantide', 'XX', 'Netherlands Antilles'] as $value) {
            $this->assertNull(CountryCodes::resolve($value), (string) $value);
        }
    }
}

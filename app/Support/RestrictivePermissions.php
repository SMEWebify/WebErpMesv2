<?php

namespace App\Support;

use App\Http\Middleware\RestrictWorkshopOnly;
use App\Services\Production\ScanStation;

/**
 * Permissions qui retirent des droits au lieu d'en donner : compte de poste
 * enfermé sur l'écran de scan, opérateur limité à l'atelier. Elles ne sont
 * jamais accordées « en bloc » (seeder Admin, rôle proposé par l'assistant),
 * sinon l'administrateur se retrouve lui-même enfermé (issue #1251).
 */
final class RestrictivePermissions
{
    public const NAMES = [
        ScanStation::KIOSK_PERMISSION,
        RestrictWorkshopOnly::PERMISSION,
    ];

    /**
     * @param  iterable<string>  $names
     * @return list<string>
     */
    public static function without(iterable $names): array
    {
        return array_values(array_diff(
            is_array($names) ? $names : iterator_to_array($names, false),
            self::NAMES,
        ));
    }
}

<?php

/*
 * Essais et contrôles non destructifs (App\Services\Quality\QualityTests).
 *
 * `types` : liste blanche ; `pressure` = le formulaire et le PV montrent la
 * pression, la durée et le fluide, sinon la technique de CND. Libellés dans
 * resources/lang/{fr,en}/quality_tests.php (types.{code}). Une valeur ajoutée
 * ici doit y être traduite.
 */
return [
    'types' => [
        'hydrostatic' => ['pressure' => true,  'standard' => 'EN 13445-5'],
        'pneumatic'   => ['pressure' => true,  'standard' => 'EN 13445-5'],
        'leak'        => ['pressure' => true,  'standard' => 'EN 1779'],
        'vt'          => ['pressure' => false, 'standard' => 'EN ISO 17637'],
        'pt'          => ['pressure' => false, 'standard' => 'EN ISO 3452-1'],
        'mt'          => ['pressure' => false, 'standard' => 'EN ISO 17638'],
        'rt'          => ['pressure' => false, 'standard' => 'EN ISO 17636-1'],
        'ut'          => ['pressure' => false, 'standard' => 'EN ISO 17640'],
    ],

    'pressure_units' => ['bar', 'MPa', 'psi'],
];

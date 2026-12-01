<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Capacités des jetons d'API (Sanctum)
    |--------------------------------------------------------------------------
    |
    | Chaque route au jeton exige une capacité (middleware `api.ability`) et, si
    | elle en déclare une, la permission métier du propriétaire du jeton. Libellés :
    | resources/lang/{fr,en}/api_tokens.php.
    |
    | `legacy` : route qui existait avant les capacités (jetons créés avec « * »).
    | Un jeton « * » y garde son comportement d'avant — permission non vérifiée —
    | pour ne casser aucune intégration en service. Sur les autres routes, et pour
    | tout jeton restreint, la permission est toujours exigée.
    |
    */

    'abilities' => [
        'clients:read'    => ['permission' => 'companies-menu', 'legacy' => true],
        'quotes:write'    => ['permission' => 'quotes-menu', 'legacy' => true],
        'products:write'  => ['permission' => 'products-edit', 'legacy' => true],
        // Fichiers : droits vérifiés entité par entité par FileApiController / FilePolicy.
        'files:read'      => ['permission' => null, 'legacy' => false],
        'files:write'     => ['permission' => null, 'legacy' => false],
        'leads:inbound'   => ['permission' => 'leads-menu', 'legacy' => true],
        'prospects:write' => ['permission' => 'companies-menu', 'legacy' => false],
        'nests:write'     => ['permission' => 'stock-lot-serial-management', 'legacy' => false],
        'remnants:read'   => ['permission' => 'stock-lot-serial-management', 'legacy' => false],
        'stock:read'      => ['permission' => 'stock-lot-serial-management', 'legacy' => true],
    ],

    /*
    | Durées proposées à la création (mois ; null = sans expiration, déconseillé,
    | jamais proposé par défaut).
    */
    'durations' => [
        'month'   => 1,
        'quarter' => 3,
        'half'    => 6,
        'year'    => 12,
        'none'    => null,
    ],

    'default_duration' => 'year',

    /*
    | Jetons expirés supprimés par `sanctum:prune-expired` (tâche planifiée) une
    | fois passé ce délai, en heures : l'écran les montre encore une semaine.
    */
    'prune_after_hours' => 168,
];

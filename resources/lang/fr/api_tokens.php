<?php

// Jetons d'API : capacités, durées, écran Votre société → Tokens API.
return [
    'errors' => [
        'ability'    => 'Ce jeton n\'a pas la capacité « :ability ».',
        'permission' => 'Le propriétaire de ce jeton n\'a pas le droit « :permission ».',
    ],

    'abilities' => [
        'clients:read'    => ['label' => 'Lire les clients', 'hint' => 'GET /clients'],
        'quotes:write'    => ['label' => 'Créer et modifier des devis', 'hint' => 'POST /quote, PUT /quote/{id}'],
        'products:write'  => ['label' => 'Créer et modifier des articles', 'hint' => 'POST /product, PUT /product/{id}'],
        'files:read'      => ['label' => 'Lire les documents (GED)', 'hint' => 'GET /files/json/list, /files/json/{id}/download'],
        'files:write'     => ['label' => 'Déposer et modifier des documents (GED)', 'hint' => 'POST /files/json/store, PATCH, DELETE'],
        'leads:inbound'   => ['label' => 'Recevoir des demandes (pistes)', 'hint' => 'POST /leads/inbound'],
        'prospects:write' => ['label' => 'Créer et compléter des prospects', 'hint' => 'POST /prospects'],
        'nests:write'     => ['label' => 'Déclarer des imbrications', 'hint' => 'POST /nests'],
        'remnants:read'   => ['label' => 'Lire les chutes en stock', 'hint' => 'GET /remnants'],
        'stock:read'      => ['label' => 'Lire le stock d\'un lot de tôle', 'hint' => 'GET /n2p/sheet-lots/{ref}/stock'],
    ],

    'durations' => [
        'month'   => '1 mois',
        'quarter' => '3 mois',
        'half'    => '6 mois',
        'year'    => '1 an',
        'none'    => 'Sans expiration (déconseillé)',
    ],

    'all_abilities'      => 'Toutes (jeton d\'avant les capacités)',
    'missing_permission' => 'Le propriétaire n\'a pas le droit « :permission » : cette capacité sera refusée tant qu\'il ne l\'a pas.',
    'created'            => 'Jeton créé',
    'revoked'            => 'Jeton révoqué',
];

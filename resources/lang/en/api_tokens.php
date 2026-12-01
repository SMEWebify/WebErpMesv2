<?php

// API tokens: abilities, durations, Your company → API tokens screen.
return [
    'errors' => [
        'ability'    => 'This token does not have the ":ability" ability.',
        'permission' => 'The owner of this token does not have the ":permission" permission.',
    ],

    'abilities' => [
        'clients:read'    => ['label' => 'Read customers', 'hint' => 'GET /clients'],
        'quotes:write'    => ['label' => 'Create and update quotes', 'hint' => 'POST /quote, PUT /quote/{id}'],
        'products:write'  => ['label' => 'Create and update items', 'hint' => 'POST /product, PUT /product/{id}'],
        'files:read'      => ['label' => 'Read documents (DMS)', 'hint' => 'GET /files/json/list, /files/json/{id}/download'],
        'files:write'     => ['label' => 'Upload and edit documents (DMS)', 'hint' => 'POST /files/json/store, PATCH, DELETE'],
        'leads:inbound'   => ['label' => 'Receive requests (leads)', 'hint' => 'POST /leads/inbound'],
        'prospects:write' => ['label' => 'Create and complete prospects', 'hint' => 'POST /prospects'],
        'nests:write'     => ['label' => 'Report nests', 'hint' => 'POST /nests'],
        'remnants:read'   => ['label' => 'Read sheet remnants in stock', 'hint' => 'GET /remnants'],
        'stock:read'      => ['label' => 'Read the stock of a sheet lot', 'hint' => 'GET /n2p/sheet-lots/{ref}/stock'],
    ],

    'durations' => [
        'month'   => '1 month',
        'quarter' => '3 months',
        'half'    => '6 months',
        'year'    => '1 year',
        'none'    => 'No expiry (not recommended)',
    ],

    'all_abilities'      => 'All (token from before abilities)',
    'missing_permission' => 'The owner does not have the ":permission" permission: this ability will be refused until they do.',
    'created'            => 'Token created',
    'revoked'            => 'Token revoked',
];

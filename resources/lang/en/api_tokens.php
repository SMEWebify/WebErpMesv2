<?php

// API tokens: abilities, durations, Your company → API tokens screen.
return [
    'errors' => [
        'ability'    => 'This token does not have the ":ability" ability.',
        'permission' => 'The owner of this token does not have the ":permission" permission.',
    ],

    'abilities' => [
        'clients:read'         => ['label' => 'Read customers and companies', 'hint' => 'GET /clients, /companies, /companies/{id}'],
        'quotes:write'         => ['label' => 'Create and update quotes', 'hint' => 'POST /quote, PUT /quote/{id}'],
        'products:write'       => ['label' => 'Create and update items', 'hint' => 'POST /product, PUT /product/{id}'],
        'files:read'           => ['label' => 'Read documents (DMS)', 'hint' => 'GET /files/json/list, /files/json/{id}/download'],
        'files:write'          => ['label' => 'Upload and edit documents (DMS)', 'hint' => 'POST /files/json/store, PATCH, DELETE'],
        'leads:inbound'        => ['label' => 'Receive requests (leads)', 'hint' => 'POST /leads/inbound'],
        'prospects:write'      => ['label' => 'Create and complete prospects', 'hint' => 'POST /prospects'],
        'nests:write'          => ['label' => 'Report nests', 'hint' => 'POST /nests'],
        'remnants:read'        => ['label' => 'Read sheet remnants in stock', 'hint' => 'GET /remnants'],
        'stock:read'           => ['label' => 'Read stock', 'hint' => 'GET /stock, /n2p/sheet-lots/{ref}/stock'],
        'products:read'        => ['label' => 'Read items', 'hint' => 'GET /product, /product/{id}'],
        'quotes:read'          => ['label' => 'Read quotes', 'hint' => 'GET /quote, /quote/{id}'],
        'orders:read'          => ['label' => 'Read orders', 'hint' => 'GET /order, /order/{id}, /exports/sales-orders'],
        'tasks:read'           => ['label' => 'Read production operations', 'hint' => 'GET /tasks, /tasks/{id}'],
        'deliveries:read'      => ['label' => 'Read delivery notes', 'hint' => 'GET /deliveries, /deliveries/{id}'],
        'invoices:read'        => ['label' => 'Read invoices', 'hint' => 'GET /invoices, /invoices/{id}'],
        'settings:read'        => ['label' => 'Read company details and payment terms', 'hint' => 'GET /settings/company, /settings/payment-conditions, /settings/payment-methods'],
        'energy:write'         => ['label' => 'Energy consumption readings', 'hint' => 'GET / POST /energy-consumptions'],
        'integrations:manage'  => ['label' => 'Qonto / e-invoicing (internal)', 'hint' => '/integrations/qonto/*, /integrations/pdp/*'],
        'mcp:read'             => ['label' => 'AI connector (MCP), read only', 'hint' => 'POST /mcp/erp — Claude Desktop, Claude Code… with the owner\'s rights'],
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

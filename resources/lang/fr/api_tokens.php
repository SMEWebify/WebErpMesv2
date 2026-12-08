<?php

// Jetons d'API : capacités, durées, écran Votre société → Tokens API.
return [
    'errors' => [
        'ability'    => 'Ce jeton n\'a pas la capacité « :ability ».',
        'permission' => 'Le propriétaire de ce jeton n\'a pas le droit « :permission ».',
    ],

    'abilities' => [
        'clients:read'         => ['label' => 'Lire les clients et sociétés', 'hint' => 'GET /clients, /companies, /companies/{id}'],
        'quotes:write'         => ['label' => 'Créer et modifier des devis', 'hint' => 'POST /quote, PUT /quote/{id}'],
        'products:write'       => ['label' => 'Créer et modifier des articles', 'hint' => 'POST /product, PUT /product/{id}'],
        'files:read'           => ['label' => 'Lire les documents (GED)', 'hint' => 'GET /files/json/list, /files/json/{id}/download'],
        'files:write'          => ['label' => 'Déposer et modifier des documents (GED)', 'hint' => 'POST /files/json/store, PATCH, DELETE'],
        'leads:inbound'        => ['label' => 'Recevoir des demandes (pistes)', 'hint' => 'POST /leads/inbound'],
        'prospects:write'      => ['label' => 'Créer et compléter des prospects', 'hint' => 'POST /prospects'],
        'nests:write'          => ['label' => 'Déclarer des imbrications', 'hint' => 'POST /nests'],
        'remnants:read'        => ['label' => 'Lire les chutes en stock', 'hint' => 'GET /remnants'],
        'stock:read'           => ['label' => 'Lire le stock', 'hint' => 'GET /stock, /n2p/sheet-lots/{ref}/stock'],
        'products:read'        => ['label' => 'Lire les articles', 'hint' => 'GET /product, /product/{id}'],
        'quotes:read'          => ['label' => 'Lire les devis', 'hint' => 'GET /quote, /quote/{id}'],
        'orders:read'          => ['label' => 'Lire les commandes', 'hint' => 'GET /order, /order/{id}, /exports/sales-orders'],
        'tasks:read'           => ['label' => 'Lire les opérations de production', 'hint' => 'GET /tasks, /tasks/{id}'],
        'deliveries:read'      => ['label' => 'Lire les bons de livraison', 'hint' => 'GET /deliveries, /deliveries/{id}'],
        'invoices:read'        => ['label' => 'Lire les factures', 'hint' => 'GET /invoices, /invoices/{id}'],
        'settings:read'        => ['label' => 'Lire l\'entreprise et les conditions de règlement', 'hint' => 'GET /settings/company, /settings/payment-conditions, /settings/payment-methods'],
        'energy:write'         => ['label' => 'Relevés de consommation d\'énergie', 'hint' => 'GET / POST /energy-consumptions'],
        'integrations:manage'  => ['label' => 'Qonto / facturation électronique (interne)', 'hint' => '/integrations/qonto/*, /integrations/pdp/*'],
        'mcp:read'             => ['label' => 'Connecteur IA (MCP), lecture seule', 'hint' => 'POST /mcp/erp — Claude Desktop, Claude Code… avec les droits du propriétaire'],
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

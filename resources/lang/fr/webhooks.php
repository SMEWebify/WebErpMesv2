<?php

// Webhooks sortants (Intégrations → Endpoints, sens sortant).
return [
    'events_title'   => 'Événements envoyés (webhooks)',
    'events_help'    => 'Cocher les événements à envoyer à cette adresse. Aucune case cochée = rien n\'est envoyé. Chaque envoi est signé avec le secret HMAC de l\'endpoint (docs/API.md § 12).',
    'reserved'       => 'Les envois vers ce système sont câblés côté code (job.pushed, sheet_lot.pushed) : il ne reçoit pas les webhooks génériques.',
    'replay'         => 'Relancer',
    'replayed'       => 'Envoi relancé : il part dans la file d\'attente.',
    'replay_refused' => 'Seul un webhook sortant non livré peut être relancé.',
];

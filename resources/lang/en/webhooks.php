<?php

// Outgoing webhooks (Integrations → Endpoints, outbound).
return [
    'events_title'   => 'Events sent (webhooks)',
    'events_help'    => 'Tick the events to send to this address. Nothing ticked = nothing is sent. Every call is signed with the endpoint HMAC secret (docs/API.md § 12).',
    'reserved'       => 'Calls to this system are wired in code (job.pushed, sheet_lot.pushed): it does not receive the generic webhooks.',
    'replay'         => 'Replay',
    'replayed'       => 'Call replayed: it is back in the queue.',
    'replay_refused' => 'Only an undelivered outgoing webhook can be replayed.',
];

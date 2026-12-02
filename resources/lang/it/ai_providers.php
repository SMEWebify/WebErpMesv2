<?php

// Destinatario dei testi inviati all'IA, secondo il fornitore scelto (Integrazioni → IA).
// Ripreso nelle frasi `privacy_text` delle dettature (:destination).
return [
    'destination' => [
        'claude' => 'inviato ad Anthropic (Claude, fuori dall\'Unione europea)',
        'ovh' => 'inviato a OVHcloud (Francia)',
        'mistral' => 'inviato a Mistral AI (Unione europea)',
        'ollama' => 'elaborato sul server Ollama dell\'azienda (non esce dalla rete)',
    ],
];

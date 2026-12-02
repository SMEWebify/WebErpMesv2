<?php

// Destinataire des textes envoyés à l'IA, selon le fournisseur choisi (Intégrations → IA).
// Repris dans les phrases `privacy_text` des dictées (:destination).
return [
    'destination' => [
        'claude' => 'envoyé à Anthropic (Claude, hors Union européenne)',
        'ovh' => 'envoyé à OVHcloud (France)',
        'mistral' => 'envoyé à Mistral AI (Union européenne)',
        'ollama' => 'traité sur le serveur Ollama de l\'entreprise (sans sortir du réseau)',
    ],
];

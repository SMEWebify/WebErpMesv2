<?php

// Empfänger der an die KI gesendeten Texte, je nach gewähltem Anbieter (Integrationen → KI).
// Repris dans les phrases `privacy_text` des dictées (:destination).
return [
    'destination' => [
        'claude' => 'an Anthropic (Claude, außerhalb der Europäischen Union) gesendet',
        'ovh' => 'an OVHcloud (Frankreich) gesendet',
        'mistral' => 'an Mistral AI (Europäische Union) gesendet',
        'ollama' => 'auf dem Ollama-Server des Unternehmens verarbeitet (er verlässt das Netzwerk nicht)',
    ],
];

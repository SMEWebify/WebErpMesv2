<?php

// Where the text sent to the AI goes, depending on the chosen provider (Integrations → AI).
// Used in the `privacy_text` sentences of the dictations (:destination).
return [
    'destination' => [
        'claude' => 'sent to Anthropic (Claude, outside the European Union)',
        'ovh' => 'sent to OVHcloud (France)',
        'mistral' => 'sent to Mistral AI (European Union)',
        'ollama' => 'processed on the company\'s Ollama server (it does not leave the network)',
    ],
];

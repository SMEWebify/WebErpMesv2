<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Event handlers map
    |--------------------------------------------------------------------------
    |
    | Chaque event_type reçu sur /api/integrations/{system}/inbound est
    | résolu ici vers une classe implémentant IntegrationEventHandler.
    | Les entrées absentes sont marquées "no_handler" dans le journal des
    | livraisons, mais ne cassent pas la réception.
    |
    */

    'handlers' => [
        // Phase 1b — retour tasks depuis Nest2Prod
        'task.started'         => \App\Services\Integrations\Handlers\HandleTaskEvent::class,
        'task.paused'          => \App\Services\Integrations\Handlers\HandleTaskEvent::class,
        'task.resumed'         => \App\Services\Integrations\Handlers\HandleTaskEvent::class,
        'task.finished'        => \App\Services\Integrations\Handlers\HandleTaskEvent::class,
        'task.declared_good'   => \App\Services\Integrations\Handlers\HandleTaskEvent::class,
        'task.declared_bad'    => \App\Services\Integrations\Handlers\HandleTaskEvent::class,
        'task.commented'       => \App\Services\Integrations\Handlers\HandleTaskEvent::class,
        'task.canceled'        => \App\Services\Integrations\Handlers\HandleTaskEvent::class,

        // Phase 2 — stock
        'stock.consumed'          => \App\Services\Integrations\Handlers\HandleStockEvent::class,
        // 'stock.produced' (V2 différé — mapping vers typ_move=12 sur produit fini)

        // Imbrication réalisée : pièces par OF, chutes (docs/n2p-integration.md)
        'nest.updated'            => \App\Services\Integrations\Handlers\HandleNestEvent::class,

        // Phase 3 — job status
        'job.status_changed'      => \App\Services\Integrations\Handlers\HandleJobStatusEvent::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Event catalog (UI)
    |--------------------------------------------------------------------------
    |
    | Métadonnées d'affichage pour la page d'édition d'un endpoint entrant.
    | Regroupe les events par domaine et donne un libellé humain. Doit rester
    | synchronisé avec le tableau 'handlers' ci-dessus (le dispatcher n'utilise
    | QUE 'handlers' — cette section est purement descriptive).
    |
    */

    'event_catalog' => [
        'Tasks (retour exécution atelier)' => [
            'task.started'       => 'Tâche démarrée',
            'task.paused'        => 'Tâche mise en pause',
            'task.resumed'       => 'Tâche reprise',
            'task.finished'      => 'Tâche terminée',
            'task.declared_good' => 'Déclaration qté bonne',
            'task.declared_bad'  => 'Déclaration qté rebut',
            'task.commented'     => 'Commentaire tâche',
            'task.canceled'      => 'Tâche annulée',
        ],
        'Stock (consommation matière)' => [
            'stock.consumed' => 'Composant consommé sur un lot',
        ],
        'Imbrications (découpe réalisée)' => [
            'nest.updated' => 'Imbrication mise à jour (pièces par OF, chutes)',
        ],
        'Jobs (statuts de commande)' => [
            'job.status_changed' => "Changement de statut d'un OF",
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks sortants (WebhookDispatcher, WebhookObserver, SendWebhook)
    |--------------------------------------------------------------------------
    |
    | Événements envoyés aux endpoints sortants qui les cochent. Les systèmes
    | réservés (Nest2Prod MES) n'en reçoivent aucun : leurs envois restent
    | ceux de N2PClient. Ajouter un événement = l'émettre dans WebhookObserver
    | et le décrire ici et dans docs/API.md § 12.
    |
    */

    'webhooks' => [
        'reserved_systems' => ['n2p'],
        'events' => [
            'Devis' => [
                'quote.created'  => 'Devis créé',
                'quote.updated'  => 'Devis modifié',
                'quote.accepted' => 'Devis gagné',
            ],
            'Commandes' => [
                'order.created' => 'Commande créée',
                'order.updated' => 'Commande modifiée',
            ],
            'Livraisons' => [
                'delivery.created' => 'Bon de livraison créé',
            ],
            'Factures' => [
                'invoice.created' => 'Facture créée',
                'invoice.paid'    => 'Facture payée',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Nombre de jours de conservation des lignes integration_deliveries avant
    | purge par la commande planifiée.
    |
    */

    'delivery_retention_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Payload log truncation
    |--------------------------------------------------------------------------
    |
    | Taille max (en octets) des colonnes payload/response_body stockées.
    | Au-delà, on tronque pour ne pas exploser la table de log.
    |
    */

    'payload_max_bytes' => 65_000,

    /*
    |--------------------------------------------------------------------------
    | Opérateur de repli des pointages reçus
    |--------------------------------------------------------------------------
    |
    | E-mail d'un utilisateur technique (ex. « Nest2Prod ») au nom duquel sont
    | enregistrés les événements task.* dont le user_email est inconnu de
    | l'ERP. Vide ou introuvable : repli historique (responsable de la tâche).
    | Chaque repli est journalisé dans le canal n2p.
    |
    */

    'fallback_user_email' => env('INTEGRATIONS_FALLBACK_USER_EMAIL'),
];

<?php

use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\PurchasesQuotation;
use App\Models\Quality\QualityNonConformity;
use App\Models\Workflow\CreditNotes;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;

return [
    'fallback_theme' => 'default',

    'documents' => [
        Quotes::class => 'print/pdf-sales',
        Orders::class => 'print/pdf-sales',
        Invoices::class => 'print/pdf-invoice',
        Deliverys::class => 'print/pdf-delivery',
        CreditNotes::class => 'print/pdf-credit-note',
        PurchasesQuotation::class => 'print/pdf-purchases-quotation',
        Purchases::class => 'print/pdf-purchases',
        PurchaseReceipt::class => 'print/pdf-purchases-receipt',
        QualityNonConformity::class => 'print/pdf-nc',
    ],

    /*
    | Modèles d'impression (App\Services\Documents\PdfLayoutRegistry).
    |
    | « short » est la vue de base (print/pdf-sales…), thème compris : c'est le
    | rendu historique, et celui des e-mails. Chaque autre modèle est un dossier
    | de print/layouts/{modèle} (versionné) ou de print/custom/layouts/{modèle}
    | (propre au client, non versionné) qui reprend les noms de fichier de
    | print/ : un modèle est proposé pour un document dès que son dossier
    | contient le fichier de la vue de base (pdf-sales.blade.php pour devis,
    | commande et AR). layout.json, facultatif, en donne le libellé, s'il porte
    | des prix et les données à préparer — voir print/layouts/long/layout.json.
    */
    'layouts_path'        => 'print/layouts',
    'custom_layouts_path' => preg_match('/^[A-Za-z0-9_-]+$/', (string) env('PDF_CUSTOM_CLIENT'))
        ? 'print/custom/' . env('PDF_CUSTOM_CLIENT') . '/layouts'
        : 'print/custom/layouts',

    /*
    | Vues personnalisées (non versionnées) d'un client : print/custom/{client}/
    | (pdf-sales.blade.php…, layouts/{modèle}). Lues avant print/custom/, qui reste
    | lu pour les déploiements d'avant. Vide = print/custom/ seulement.
    */
    'custom_client' => env('PDF_CUSTOM_CLIENT'),

    /*
    | Fiche suiveuse : DomPDF garde toute la mise en page en mémoire (≈ 2 Mo par
    | ligne article), une grosse commande dépassait le memory_limit de PHP (256 Mo).
    | Limites relevées pour cette seule impression, jamais abaissées.
    */
    'production_sheet' => [
        'memory_limit' => env('PDF_PRODUCTION_SHEET_MEMORY', '1024M'),
        'time_limit' => (int) env('PDF_PRODUCTION_SHEET_TIME_LIMIT', 300),
        // Photos de la pièce réduites à ce côté (px) avant d'être embarquées
        // (affichées en 150 × 120 px sur la fiche).
        'image_max_px' => 600,
    ],

    // Langues proposées à l'impression, indépendamment de celle de l'utilisateur.
    'languages' => [
        'fr' => 'Français',
        'en' => 'English',
        'it' => 'Italiano',
        'de' => 'Deutsch',
    ],

    'themes' => [
        'default' => [
            'print/pdf-sales' => 'print/pdf-sales',
            'print/pdf-invoice' => 'print/pdf-invoice',
            'print/pdf-delivery' => 'print/pdf-delivery',
            'print/pdf-credit-note' => 'print/pdf-credit-note',
            'print/pdf-purchases-quotation' => 'print/pdf-purchases-quotation',
            'print/pdf-purchases' => 'print/pdf-purchases',
            'print/pdf-purchases-receipt' => 'print/pdf-purchases-receipt',
            'print/pdf-nc' => 'print/pdf-nc',
        ],
    ],
];

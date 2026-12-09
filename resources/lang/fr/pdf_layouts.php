<?php

return [
    // Modèles d'impression (App\Services\Documents\PdfLayoutRegistry)
    'short'     => 'Court',
    'long'      => 'Détaillé',
    'technical' => 'Technique (sans prix)',

    // Menu d'impression
    'menu_layout'   => "Modèle d'impression",
    'menu_language' => 'Langue du document',
    'menu_print'    => 'PDF',

    // Contenu des modèles
    'technical_subtitle'          => 'Document technique',
    'designation'                 => 'Désignation',
    'requirements'                => 'Exigences',
    'line_amount'                 => 'Montant HT',
    'estimate_options'            => 'Options et variantes',
    'estimate_insurance'          => 'Assurance et responsabilité',
    'estimate_revision_clause'    => 'Clause de révision',
    'estimate_warranty_clause'    => 'Clause de garantie',
    'estimate_presentation'       => 'Présentation',
    'estimate_cost_not_included'  => 'non compris dans le total',

    // Commandes d'achat : livraison chez nous (défaut) ou directe chez le client
    'purchase_delivery_factory'  => 'Livraison chez nous',
    'purchase_direct_delivery'   => 'Livraison directe chez le client',
    'delivery_address'           => 'Adresse de livraison',
    'direct_delivery_title'      => 'Livraison directe chez notre client',
    'direct_delivery_orders'     => 'Commande client',
    'direct_delivery_ambiguous'  => 'Plusieurs adresses client sur cette commande : adresse à préciser',
    'direct_delivery_missing'    => 'Aucune commande client liée : adresse à préciser',
];

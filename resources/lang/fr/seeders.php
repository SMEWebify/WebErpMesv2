<?php

// Libellés écrits en base par les seeders (Database\Seeders\Concerns\SeedLocale).
// Clés = codes, identiques dans chaque langue. Écrits une fois : changer la langue
// de l'interface ensuite ne les traduit pas.
return [
    'units' => [
        'KG'   => 'Kilogramme',
        'MM'   => 'Millimètre',
        'UNIT' => 'Unité',
        'ML'   => 'Mètre linéaire',
    ],

    // Postes de charge (MethodsServicesTableSeeder, QuoteTemplatesSeeder).
    'services' => [
        'MAT'   => 'Matière tôle',
        'PROF'  => 'Matière profilés / tubes',
        'BLOC'  => 'Matière barre / bloc',
        'PUR'   => 'Fournitures / éléments standards',
        'COMPO' => 'Composants',
        'CAO'   => 'Bureau d\'études / CFAO',
        'LAS'   => 'Découpe laser',
        'BEND'  => 'Pliage',
        'ROUL'  => 'Roulage',
        'SCIE'  => 'Sciage / débit',
        'WELD'  => 'Soudure',
        'EBAV'  => 'Ébavurage / finition',
        'ASSY'  => 'Assemblage / ajustage',
        'TOUR'  => 'Tournage CN',
        'FRAI'  => 'Fraisage CN 3 axes',
        'FR5X'  => 'Fraisage 5 axes',
        'EDM'   => 'Électroérosion enfonçage',
        'EDMF'  => 'Électroérosion fil',
        'RECT'  => 'Rectification',
        'POLI'  => 'Polissage',
        'CTRL'  => 'Contrôle / métrologie',
        'POSE'  => 'Pose sur chantier',
        'PAINT' => 'Thermolaquage / peinture',
        'GALVA' => 'Galvanisation à chaud',
        'TTH'   => 'Traitement thermique',
        'TSURF' => 'Traitement de surface',
    ],

    'sections' => [
        'ADM'       => 'Personnel administratif',
        'WELDWORK'  => 'Atelier soudure',
        'BENDWORK'  => 'Atelier pliage',
        'LASERWORK' => 'Atelier laser',
    ],

    'families' => [
        'VIS' => 'Visserie',
        'TOL' => 'Tôle',
        'BAR' => 'Barre',
        'RAC' => 'Raccord',
        'TUB' => 'Tube',
        'PRO' => 'Profilé',
        'PLA' => 'Plaque',
        'CAB' => 'Câble',
        'ROU' => 'Roulement',
        'RES' => 'Ressort',
    ],

    // [libellé, commentaire]
    'resources' => [
        'LASER_TRUMP'     => ['Laser Trumpf', 'Machine laser'],
        'CNC_MAZAK'       => ['CN Mazak', 'Centre d\'usinage CN'],
        'IMPRESSION_3D'   => ['Impression 3D', 'Imprimante 3D'],
        'MIG_WELDING'     => ['Poste de soudure MIG', 'Poste de soudure MIG'],
        'PRESS'           => ['Presse hydraulique', 'Presse de formage'],
        'PLASMA_CUT'      => ['Découpe plasma', 'Découpe plasma'],
        'PAINT_BOOTH'     => ['Cabine de peinture', 'Cabine de peinture industrielle'],
        'SAND_BLAST'      => ['Sablage', 'Sableuse'],
        'WATER_JET'       => ['Découpe jet d\'eau', 'Découpe jet d\'eau'],
        'BENDING_MACHINE' => ['Plieuse', 'Presse plieuse'],
    ],

    'shift_patterns' => [
        'JOURNEE' => ['Journée (08h00-18h00)', 'Horaires historiques : une seule plage continue, du lundi au vendredi.'],
        '1X8'     => ['1×8', 'Une équipe : 06h00-14h00.'],
        '2X8'     => ['2×8', 'Deux équipes : 06h00-14h00 et 14h00-22h00.'],
        '3X8'     => ['3×8', 'Trois équipes, la nuit franchissant minuit : 22h00-06h00.'],
    ],
    'shift_slots' => [
        'day'       => 'Journée',
        'morning'   => 'Matin',
        'afternoon' => 'Après-midi',
        'night'     => 'Nuit',
    ],

    'leave_types' => [
        'CP'   => 'Congés payés',
        'RTT'  => 'RTT',
        'REC'  => 'Récupération',
        'MAL'  => 'Arrêt maladie',
        'FAM'  => 'Événement familial',
        'FORM' => 'Formation',
        'SS'   => 'Congé sans solde',
    ],

    'affair_categories' => [
        'DEBIT'   => 'Débitmétrie',
        'PYRO'    => 'Pyrométrie',
        'ACCESS'  => 'Accessoire',
        'MECA'    => 'Mécanique',
        'SPECIAL' => 'Affaire spéciale',
    ],

    // Imputations comptables (AllocationSeeder), par type puis taux.
    'allocations' => [
        'sale_0'      => 'Vente exonérée de TVA',
        'purchase_0'  => 'Achat exonéré de TVA',
        'sale_5'      => 'Vente à taux réduit (5 %)',
        'purchase_5'  => 'Achat à taux réduit (5 %)',
        'sale_10'     => 'Vente à taux intermédiaire (10 %)',
        'purchase_10' => 'Achat à taux intermédiaire (10 %)',
        'sale_20'     => 'Vente à taux normal (20 %)',
        'purchase_20' => 'Achat à taux normal (20 %)',
        'purchase_stock_0'  => 'Achat (stock) exonéré de TVA',
        'purchase_stock_5'  => 'Achat (stock) à taux réduit (5 %)',
        'purchase_stock_10' => 'Achat (stock) à taux intermédiaire (10 %)',
        'purchase_stock_20' => 'Achat (stock) à taux normal (20 %)',
        'sale_for'           => 'Vente — :vat',
        'purchase_for'       => 'Achat — :vat',
        'purchase_stock_for' => 'Achat (stock) — :vat',
    ],

    'vat_regimes' => [
        'FR'        => 'France (assujetti)',
        'FRANCHISE' => 'Franchise sur attestation (art. 275 CGI)',
        'UE'        => 'Union européenne (B2B)',
        'EXPORT'    => 'Export hors UE',
        'AUTOLIQ'   => 'Autoliquidation',
    ],

    'vat_natures' => [
        'fabrication'    => 'Fabrication (matière + usinage, bien)',
        'prestation'     => 'Prestation (façon sur matière client, service)',
        'port'           => 'Port / frais de transport',
        'acompte'        => 'Acompte',
        'matiere'        => 'Matière',
        'marchandise'    => 'Marchandise',
        'sous_traitance' => 'Sous-traitance',
        'frais'          => 'Frais / prestation ponctuelle',
        'immobilisation' => 'Immobilisation',
    ],

    // Codes de TVA de la matrice (VatMatrixSeeder) : [libellé, mention légale].
    'vat_codes' => [
        'TVA20'    => ['TVA 20 %', null],
        'TVA0-UE'  => ['Livraison intracommunautaire (0 %)', 'Exonération de TVA, article 262 ter I du CGI'],
        'TVA0-EXP' => ['Export hors UE (0 %)', 'Exonération de TVA, article 262 I du CGI'],
        'TVA0-AL'  => ['Autoliquidation (0 %)', 'Autoliquidation'],
        'TVA0-275' => ['Franchise sur attestation, art. 275 (0 %)', 'Achats en franchise de TVA, article 275 du CGI'],
    ],
];

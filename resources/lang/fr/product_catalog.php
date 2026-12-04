<?php

return [
    'title' => 'Catalogues standard',
    'intro' => 'Tôles, tubes et visserie des catalogues standard (les mêmes que Nest4Quote, avec les mêmes codes). Le catalogue propose : cochez ce qu\'il faut créer dans la base article. Un code déjà présent n\'est jamais modifié.',

    'tabs' => ['sheet' => 'Tôles', 'tube' => 'Tubes et profilés', 'article' => 'Visserie et fixations'],

    'material'       => 'Matière',
    'thicknesses'    => 'Épaisseurs (mm)',
    'formats'        => 'Formats (mm)',
    'custom_format'  => 'Autre format',
    'add'            => 'Ajouter',
    'category'       => 'Catégorie',
    'profiles'       => 'Profilés',
    'articles'       => 'Articles',
    'bar_length'     => 'Longueur de barre (mm)',
    'search'         => 'Rechercher…',
    'all'            => 'Tout',
    'none'           => 'Aucun',
    'preview'        => 'Voir les articles proposés',
    'loading'        => 'Chargement…',

    'columns' => [
        'code' => 'Code', 'label' => 'Désignation', 'weight' => 'Poids (kg)',
        'price' => 'Prix indicatif', 'status' => 'État',
    ],
    'status' => [
        'new'     => 'Nouveau',
        'exists'  => 'Existe déjà',
        'similar' => 'Semblable : :code',
    ],
    'similar_hint' => 'Un article de même matière et de même géométrie existe sous un autre code : décoché par défaut.',

    'family'          => 'Famille',
    'family_hint'     => 'Le poste de charge est celui de la famille.',
    'family_none'     => 'Aucune famille d\'imbrication « :type » : créez-en une dans Méthodes → Familles.',
    'unit'            => 'Unité',
    'with_prices'     => 'Reprendre le prix d\'achat indicatif du catalogue',
    'with_prices_hint'=> 'Prix de référence, à ajuster selon vos fournisseurs. Décoché : prix d\'achat à 0.',
    'create'          => 'Créer :count article(s)',
    'nothing_checked' => 'Aucun article coché.',
    'open_products'   => 'Voir la liste des articles',

    'nest_types'       => ['sheet' => 'tôle', 'bar' => 'barre'],
    'family_nest_type' => 'Choisissez une famille d\'imbrication « :type » : sans elle, le nesting, les chutes et les devis ne retrouvent pas l\'article.',

    'labels' => [
        'sheet' => 'Tôle :material ép. :thickness - :format',
        'tube'  => ':name :material - barre :length',
    ],
    'created' => ':created article(s) créé(s), :skipped déjà existant(s).',
];

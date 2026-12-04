<?php

// API des devis (POST /api/quote, PUT /api/quote/{id}).
return [
    'empty_lines'       => 'Une liste de lignes vide supprimerait toutes les lignes du devis : envoyer replace_lines: true pour le confirmer, ou ne pas envoyer lines.',
    'locked'            => 'Le devis :code est :status : il ne se modifie plus par l\'API. Le reprendre dans l\'ERP (nouvel indice ou duplication).',
    'template'          => 'Une trame de devis ne se modifie pas par l\'API.',
    'external_conflict' => 'Ce devis porte déjà la référence :system / :external_id : elle ne se change pas.',
    'external_taken'    => 'La référence :system / :external_id désigne déjà un autre devis (:code).',
    'statuses'          => [3 => 'gagné', 4 => 'perdu', 5 => 'fermé', 6 => 'obsolète'],
    'idempotency_reused' => 'Cette clé Idempotency-Key a déjà servi pour une autre requête : en choisir une nouvelle.',
    'idempotency_busy'   => 'Une requête avec cette clé Idempotency-Key est déjà en cours : réessayer dans un instant.',
    // Article matière d'une ligne de nomenclature (jamais bloquant : ligne gardée sans article).
    'component_code_unknown' => '« :label » : article :code inconnu, ligne enregistrée sans article.',
    'product_code_unknown'   => '« :label » : article :code inconnu, ligne de devis enregistrée sans article.',
    'component_not_found'    => '« :label » : aucun article tôle :material ép. :thickness au format :format, ligne enregistrée sans article.',
    'component_ambiguous'    => '« :label » : plusieurs articles tôle :material ép. :thickness au format :format (:codes), ligne enregistrée sans article.',
    // Sous-ensemble multi-niveau sans identifiant : ni article catalogue (child_id / child_code),
    // ni libellé, ni code propre. La ligne est ignorée à l'import (sans quoi elle serait vide).
    'sub_assembly_without_identity' => 'Sous-ensemble n°:ordre ignoré : ni article catalogue, ni code, ni libellé.',
];

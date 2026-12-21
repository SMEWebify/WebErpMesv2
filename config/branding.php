<?php

/**
 * Branding configuration.
 *
 * Set APP_COMMERCIAL=true in .env to activate the commercial white-label mode
 * (Nest2Prod ERP branding + company logo).
 *
 * When APP_COMMERCIAL=false (default) the open-source WEM branding is used.
 */

$commercial = (bool) env('APP_COMMERCIAL', false);

return [

    'commercial' => $commercial,

    // Self-registration: set REGISTRATION_ENABLED=true in .env to allow public sign-up.
    // Default is false — users must be created by an admin.
    'registration_enabled' => (bool) env('REGISTRATION_ENABLED', false),

    // Easter eggs (G00 dans la recherche du haut → pluie de copeaux). 100 % navigateur,
    // aucune route ni requête. EASTER_EGGS=false pour les couper sur une instance.
    'easter_eggs' => (bool) env('EASTER_EGGS', true),

    // Display names
    'app_name'      => $commercial ? 'Nest2Prod ERP' : 'WEM',
    'app_name_full' => $commercial ? 'Nest2Prod ERP' : 'WEB ERP MES',

    // Logo image path (relative to public/)
    // Commercial mode: public/img/nest2prod_logo_seul.png
    'logo_img' => $commercial
        ? 'img/nest2prod_logo_seul.png'
        : 'img/simple-logo -R.PNG',

    'logo_alt' => $commercial ? 'Nest2Prod ERP' : 'WEM',

    // Sigle court (preloader, pastilles, favicons texte)
    'logo_short' => $commercial ? 'N2P' : 'WEM',

    // Répertoire (relatif à public/) contenant les favicons servis dans <head>
    'favicon_dir' => $commercial ? 'favicons/nest2prod' : 'favicons',

    // Publisher / editor name shown in legal pages
    'publisher_name' => $commercial ? 'Nest2Prod' : 'SMEWebify',

    // Contact email shown in the RGPD policy page
    'contact_email' => $commercial ? 'contact@nest2prod.com' : 'contact@wem-project.org',
];

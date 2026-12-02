<?php

/*
|--------------------------------------------------------------------------
| OpenAPI de l'API intégrateur (dedoc/scramble, dépendance de développement)
|--------------------------------------------------------------------------
|
| Scramble lit les routes, les FormRequest / validate() et les Resources pour
| produire la spécification. Il n'est installé qu'en développement : en
| production (composer install --no-dev) ce fichier n'est lu par rien.
| Régénérer après un changement de l'API :
|   php artisan scramble:export   →  docs/openapi.json (versionné)
| Page locale : /docs/api (environnement local seulement).
|
| Exclus : les routes internes et les notifications de prestataires
| (api/integrations/* — Qonto, PDP, DocuSign, endpoint entrant signé, décrit à
| la main dans docs/API.md § 10).
|
*/

return [
    'api_path' => [
        'include' => 'api',
        'exclude' => ['api/integrations'],
    ],

    'api_domain' => null,

    'export_path' => 'docs/openapi.json',

    'info' => [
        'version' => '3.0.0',
        'description' => "API au jeton de Nest2Prod ERP pour les intégrateurs. Guide complet, capacités des jetons, "
            . "webhooks et exemples : docs/API.md. Authentification : en-tête Authorization: Bearer {jeton}, "
            . "chaque route exige une capacité du jeton et le droit métier de son utilisateur.",
    ],

    'ui' => [
        'title' => 'Nest2Prod ERP — API',
        'theme' => 'light',
        'hide_try_it' => false,
        'hide_schemas' => false,
        'logo' => '',
        'try_it_credentials_policy' => 'include',
        'layout' => 'responsive',
    ],

    'servers' => null,

    'enum_cases_description_strategy' => 'description',

    'middleware' => [
        'web',
        \Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess::class,
    ],

    'extensions' => [],
];

<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Tâches planifiées RGPD
|--------------------------------------------------------------------------
*/

// Purge hebdomadaire : tokens expirés, email_logs > 1 an, force-delete > 90j
Schedule::command('rgpd:purge')->weekly();

// Nettoyage mensuel de l'activity_log, durée par journal (config/activitylog.php,
// `retention`) : consultations `access` 365 j, modifications et visas jamais purgés.
// Ne pas replanifier `activitylog:clean` du paquet, qui purge tout sans distinction.
Schedule::command('wem:activitylog:clean')->monthly();

// Jetons d'API expirés supprimés une semaine après leur expiration (config/api_tokens.php).
Schedule::command('sanctum:prune-expired --hours=' . (int) config('api_tokens.prune_after_hours', 168))->dailyAt('03:30');

// Journal des échanges d'intégration (MES, webhooks) au-delà de integrations.delivery_retention_days.
Schedule::command('wem:integrations:prune-deliveries')->dailyAt('03:40');

/*
|--------------------------------------------------------------------------
| Sauvegardes automatiques
|--------------------------------------------------------------------------
*/

// Backup quotidien à 02h00 (DB + storage/app)
Schedule::command('backup:run')->dailyAt('02:00');

// Nettoyage des anciennes sauvegardes (rétention définie dans config/backup.php)
Schedule::command('backup:clean')->dailyAt('01:00');

// Vérification de santé des sauvegardes (alerte mail si backup > 2 jours)
Schedule::command('backup:monitor')->dailyAt('09:00');

/*
|--------------------------------------------------------------------------
| Facturation électronique (PDP)
|--------------------------------------------------------------------------
*/

// Les plateformes sans webhooks (SUPER PDP) se synchronisent par interrogation :
// cycle de vie des factures émises + réception des factures fournisseurs.
// withoutOverlapping : une synchronisation lente ne doit pas en déclencher une
// seconde qui relirait le même curseur en parallèle.
Schedule::command('wem:pdp:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| GMAO
|--------------------------------------------------------------------------
*/

// Ordres de travail préventifs des plans arrivés à échéance (moins leur délai
// d'anticipation). Seuls les plans dont la génération automatique est cochée.
Schedule::command('gmao:generate-work-orders')
    ->dailyAt('06:00')
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Signature électronique des devis (DocuSign)
|--------------------------------------------------------------------------
*/

// Filet de la notification DocuSign : une instance non publiée en HTTPS ne la
// reçoit jamais. Ne fait rien tant que la signature n'est pas configurée.
Schedule::command('wem:esign:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| NEST2BEND (simulation de pliage)
|--------------------------------------------------------------------------
*/

// État de l'abonnement (carte Intégrations, boutons « Simuler »). Aussi relu à
// l'enregistrement et au test de la carte. Ne fait rien sans clé saisie.
Schedule::command('wem:nest2bend:refresh')
    ->dailyAt('05:40')
    ->withoutOverlapping();

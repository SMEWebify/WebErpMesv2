<?php

namespace App\Console\Commands;

use App\Models\Integrations\IntegrationDelivery;
use Illuminate\Console\Command;

/**
 * Purge du journal des échanges d'intégration (`integration_deliveries`) : entrées et
 * sorties — événements du MES, webhooks sortants — plus vieilles que
 * config('integrations.delivery_retention_days') (30). Sans elle, la table grossit à
 * chaque devis, commande, BL ou facture dès qu'un webhook est abonné.
 *
 * Le dédoublonnage des événements reçus s'appuie sur ce journal : un événement
 * rejoué après la durée de conservation serait de nouveau traité.
 */
class PruneIntegrationDeliveries extends Command
{
    protected $signature = 'wem:integrations:prune-deliveries {--dry-run : Compte les lignes à purger sans rien supprimer}';

    protected $description = "Purge le journal des échanges d'intégration au-delà de la durée de conservation";

    public function handle(): int
    {
        $days = (int) config('integrations.delivery_retention_days', 30);
        if ($days <= 0) {
            $this->info('Durée de conservation nulle : rien n\'est purgé.');

            return self::SUCCESS;
        }

        $query = IntegrationDelivery::where('created_at', '<', now()->subDays($days));

        if ($this->option('dry-run')) {
            $this->info($query->count() . " ligne(s) de plus de $days jours à purger (simulation).");

            return self::SUCCESS;
        }

        $deleted = 0;
        do {
            $ids = (clone $query)->orderBy('id')->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : IntegrationDelivery::whereIn('id', $ids)->delete();
        } while ($ids->isNotEmpty());

        $this->info("$deleted ligne(s) de plus de $days jours purgée(s).");

        return self::SUCCESS;
    }
}

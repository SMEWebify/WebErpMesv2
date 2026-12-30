<?php

namespace Tests\Support;

use App\Models\User;
use Spatie\Permission\Models\Permission;

/**
 * Donne à chaque utilisateur créé dans le test les permissions de menu des modules
 * ventes, achats, CRM et comptabilité, qui protègent leurs routes depuis la correction de la même faille
 * que GHSA-rqxq-q992-xj2h. Pour les tests qui portent sur autre chose que ces droits :
 * les permissions propres (visa de revue, BPF, passe-droits…) ne sont pas données.
 * Le refus sans permission est couvert par SalesPurchasesAccessTest.
 */
trait GrantsModulePermissions
{
    protected const MODULE_PERMISSIONS = [
        'quotes-menu',
        'orders-menu',
        'order-confirmations-menu',
        'deliverys-menu',
        'returns-menu',
        'invoices-menu',
        'purchases-menu',
        // GHSA-2cj6-8m44-xw88 (CrmAccountingHrAccessTest). Le droit RH n'est pas donné :
        // les tests RH vérifient justement le refus à qui ne l'a pas.
        'companies-menu',
        'leads-menu',
        'opportunities-menu',
        'accounting-menu',
        // Signalement du 2026-12-22 (ModuleRoutesAccessTest).
        'quality-menu',
        'methods-menu',
        'osh-menu',
        'settings-time-menu',
        'scheduling-menu',
        'reports-menu',
        'documents-menu',
    ];

    protected function setUpGrantsModulePermissions(): void
    {
        foreach (self::MODULE_PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        User::created(function (User $user) {
            $user->givePermissionTo(self::MODULE_PERMISSIONS);
        });
    }
}

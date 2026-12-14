<?php

namespace Tests\Support;

use App\Models\User;
use Spatie\Permission\Models\Permission;

/**
 * Donne à chaque utilisateur créé dans le test les permissions de menu des modules
 * ventes et achats, qui protègent leurs routes depuis la correction de la même faille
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

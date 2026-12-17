<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Issue #1251 : le seeder Admin donnait toutes les permissions, dont
 * workshop-kiosk (compte de poste enfermé sur l'écran de scan) et workshop-only
 * (atelier seulement). L'administrateur d'une installation neuve ne sortait plus
 * de /workshop/Scan (redirections en boucle avant la fin de l'assistant).
 * Ces permissions restreignent : elles ne vont jamais au rôle Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::where('name', 'Admin')->where('guard_name', 'web')->first();

        if ($admin) {
            foreach (['workshop-kiosk', 'workshop-only'] as $name) {
                $permission = Permission::where('name', $name)->where('guard_name', 'web')->first();
                if ($permission && $admin->hasPermissionTo($permission)) {
                    $admin->revokePermissionTo($permission);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Rien à rendre : ces permissions n'auraient jamais dû être sur Admin.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * workshop-only : opérateur limité à l'interface atelier, quel que soit le mode
 * choisi à la connexion. Donnée à personne (pas même Admin : elle restreint) ;
 * à mettre sur un rôle « Opérateur ».
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'workshop-only', 'guard_name' => 'web']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Permission conservée : elle a pu être donnée à un rôle entre-temps.
    }
};

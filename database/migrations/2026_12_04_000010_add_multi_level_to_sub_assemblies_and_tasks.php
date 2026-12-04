<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 du chantier « nomenclature multi-niveau ».
 *
 * Migration additive, rétro-compatible :
 *  - `sub_assemblies.child_id` devient nullable → un sous-ensemble peut être « ad hoc »
 *    (importé, ou saisi à la main) et ne pointer sur aucun article du catalogue.
 *  - `sub_assemblies` porte désormais `code`, `label`, `unit_cost` et `origin` : la donnée
 *    externe reçue à l'import est conservée même quand `child_id` sera renseigné plus tard
 *    par un rattachement au catalogue, et le coût unitaire permet d'afficher la marge d'un
 *    sous-ensemble sans article (aujourd'hui seul `unit_price` existe).
 *  - Index sur `sub_assembly_id` déjà posé par `2026_11_15_000030_add_missing_relation_indexes`,
 *    donc rien à ajouter ici pour la traversée descendante.
 *  - `tasks.component_code` : équivalent côté lignes BOM (`tasks.component_id` est déjà
 *    nullable depuis la création du 2021_09_10).
 *
 * Pas de backfill : les lignes existantes gardent leurs valeurs, les nouvelles colonnes
 * restent nulles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sub_assemblies', function (Blueprint $table) {
            $table->integer('child_id')->nullable()->change();

            $table->string('code', 50)->nullable()->after('sub_assembly_id');
            $table->string('label', 255)->nullable()->after('code');
            $table->decimal('unit_cost', 10, 3)->nullable()->after('qty');
            $table->string('origin', 2)->nullable()->after('unit_price');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->string('component_code', 50)->nullable()->after('component_id');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('component_code');
        });

        Schema::table('sub_assemblies', function (Blueprint $table) {
            $table->dropColumn(['code', 'label', 'unit_cost', 'origin']);
            // child_id NOT NULL remettrait en vigueur l'ancienne contrainte, mais toute
            // ligne ad hoc créée entre-temps serait refusée : on laisse nullable.
        });
    }
};

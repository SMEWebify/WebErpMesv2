<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quantité d'une ligne de nomenclature en fraction de l'article : une pièce qui
 * consomme la moitié d'une tôle porte 0,5 (devis reçus par l'API, puis
 * réservations et achats). En entier, MySQL arrondissait sans erreur.
 *
 * Élargissement seul : les valeurs existantes restent identiques. `->change()`
 * ne reprend pas les modificateurs : nullable répété.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->decimal('qty', 14, 6)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->integer('qty')->nullable()->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origine d'une activité de tâche : null = pointage en direct (Play / Pause / Fin,
 * scan, MES), `manual_add` = temps ajouté après coup depuis l'écran tâche.
 * Additive : l'existant reste à null.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('task_activities', 'source')) {
            return;
        }

        Schema::table('task_activities', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('task_activities', 'source')) {
            return;
        }

        Schema::table('task_activities', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};

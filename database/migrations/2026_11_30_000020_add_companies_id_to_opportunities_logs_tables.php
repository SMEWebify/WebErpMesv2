<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Activités et événements commerciaux rattachés à la société, l'opportunité devenant
 * facultative : une relance se pose sur un client sans affaire en cours.
 * Additive : `companies_id` nullable, renseignée depuis l'opportunité pour l'existant ;
 * `opportunities_id` seulement relâchée en nullable (aucune ligne modifiée).
 */
return new class extends Migration
{
    private const TABLES = ['opportunities_activities_logs', 'opportunities_events_logs'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('companies_id')->nullable()->after('opportunities_id')
                    ->constrained('companies')->nullOnDelete();
            });

            Schema::table($table, function (Blueprint $t) {
                $t->integer('opportunities_id')->nullable()->change();
            });

            DB::table($table)->whereNull('companies_id')->update([
                'companies_id' => DB::raw("(SELECT opportunities.companies_id FROM opportunities WHERE opportunities.id = {$table}.opportunities_id)"),
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('companies_id');
            });
        }
    }
};

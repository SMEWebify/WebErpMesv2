<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre d'essais d'une livraison sortante (webhooks : réessais selon l'endpoint).
 * 0 pour l'existant ; les envois vers le MES ne l'utilisent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_deliveries', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts')->default(0)->after('duration_ms');
        });
    }

    public function down(): void
    {
        Schema::table('integration_deliveries', function (Blueprint $table) {
            $table->dropColumn('attempts');
        });
    }
};

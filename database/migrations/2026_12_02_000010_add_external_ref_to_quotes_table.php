<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référence d'un devis chez le logiciel qui l'a envoyé par l'API (chiffrage) :
 * un nouvel envoi du même couple met à jour ce devis au lieu d'en créer un second.
 * Nulles pour l'existant et pour tout devis saisi dans l'ERP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->string('external_system', 50)->nullable()->after('customer_reference');
            $table->string('external_id', 191)->nullable()->after('external_system');

            $table->unique(['external_system', 'external_id'], 'quotes_external_ref_unique');
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropUnique('quotes_external_ref_unique');
            $table->dropColumn(['external_system', 'external_id']);
        });
    }
};

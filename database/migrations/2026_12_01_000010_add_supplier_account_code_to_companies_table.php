<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notre numéro de compte client chez un fournisseur (celui qu'il nous a donné),
 * imprimé sur ses commandes d'achat. Additive et nullable : rien ne change pour l'existant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('supplier_account_code', 100)->nullable()->after('account_auxiliary_supplier');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('supplier_account_code');
        });
    }
};

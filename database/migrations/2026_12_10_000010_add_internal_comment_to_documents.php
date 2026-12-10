<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commentaire interne des documents (devis, commande, BL, facture, commande
 * d'achat) : jamais imprimé, à côté de `comment` qui part sur le PDF.
 * Additive : les documents existants restent sans note interne.
 */
return new class extends Migration
{
    private const TABLES = ['quotes', 'orders', 'deliverys', 'invoices', 'purchases'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'internal_comment')) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->text('internal_comment')->nullable()->after('comment');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'internal_comment')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('internal_comment');
                });
            }
        }
    }
};

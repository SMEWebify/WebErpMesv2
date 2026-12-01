<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copie du PDF du document tel qu'il est parti avec l'e-mail : jusque-là il était
 * régénéré à l'envoi et jamais gardé, donc impossible de montrer ce que le client
 * a reçu. Additive : les envois d'avant restent sans PDF archivé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->string('pdf_path')->nullable()->after('attachment_original_name');
            $table->string('pdf_name')->nullable()->after('pdf_path');
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropColumn(['pdf_path', 'pdf_name']);
        });
    }
};

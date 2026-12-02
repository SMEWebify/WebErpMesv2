<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal du connecteur MCP (/mcp/erp) : un appel d'outil, un refus ou un
 * dépassement de limite = une ligne. Pas de clé étrangère vers le jeton : son
 * historique reste lisible après sa révocation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('method', 64)->nullable();
            $table->string('tool', 64)->nullable();
            $table->text('arguments')->nullable();
            $table->unsignedInteger('rows')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            // ok | error | denied | limited
            $table->string('status', 16);
            $table->string('error', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_calls');
    }
};

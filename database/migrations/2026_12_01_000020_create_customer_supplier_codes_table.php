<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Code sous lequel un fournisseur connaît un de nos clients (client DEC chez nous,
 * DECO chez le fournisseur 1, COUPE chez le fournisseur 2), imprimé sur les
 * commandes d'achat passées pour ce client (App\Services\Purchases\PurchaseCustomerCodes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_supplier_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 100);
            $table->timestamps();

            $table->unique(['customer_id', 'supplier_id'], 'customer_supplier_codes_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_supplier_codes');
    }
};

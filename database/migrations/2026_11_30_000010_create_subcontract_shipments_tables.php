<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bon d'envoi au sous-traitant (traitement de surface, sous-traitance de
 * type 7) : pièces envoyées par tâche, poids, transporteur. Distinct des BL :
 * une ligne de BL est une ligne de commande client et décompte le reste à
 * livrer. Tables nouvelles, aucune colonne existante touchée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subcontract_shipments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('companies_id')->constrained('companies');
            $table->unsignedBigInteger('companies_addresses_id')->nullable();
            $table->unsignedBigInteger('companies_contacts_id')->nullable();
            // 1 préparation (modifiable), 2 envoyé (figé), 3 annulé
            $table->unsignedTinyInteger('statu')->default(1);
            $table->date('planned_return_date')->nullable();
            $table->string('carrier', 100)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->unsignedSmallInteger('packages_count')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('user_id')->constrained('users');
            // Écrits seulement par App\Services\Purchases\SubcontractShipments
            $table->dateTime('shipped_at')->nullable();
            $table->unsignedBigInteger('shipped_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['companies_id', 'statu']);
        });

        Schema::create('subcontract_shipment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subcontract_shipment_id')->constrained('subcontract_shipments')->cascadeOnDelete();
            // Sans contrainte, comme purchase_lines.tasks_id : un bon ne doit pas bloquer
            // la suppression d'une ligne de commande.
            $table->unsignedBigInteger('tasks_id');
            $table->unsignedBigInteger('purchase_line_id')->nullable();
            $table->unsignedInteger('ordre')->default(10);
            $table->unsignedInteger('qty');
            $table->decimal('weight_kg', 12, 3)->nullable();
            $table->string('comment')->nullable();
            // Statut de la tâche avant l'envoi, rétabli si l'envoi est annulé.
            $table->unsignedBigInteger('previous_status_id')->nullable();
            $table->timestamps();

            // Nom explicite : le nom par défaut dépasse les 64 caractères de MySQL.
            $table->unique(['subcontract_shipment_id', 'tasks_id'], 'subcontract_shipment_lines_shipment_task_unique');
            $table->index('tasks_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subcontract_shipment_lines');
        Schema::dropIfExists('subcontract_shipments');
    }
};

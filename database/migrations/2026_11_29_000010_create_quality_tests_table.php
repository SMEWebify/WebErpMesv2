<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Essais et contrôles non destructifs d'une ligne de commande : épreuves de
 * pression (DESP 2014/68/UE), étanchéité, ressuage, magnétoscopie,
 * radiographie, ultrasons, contrôle visuel. Un enregistrement = un essai sur
 * une zone (soudure, pièce) ; visé, il est figé et son PV est rangé dans la
 * GED de la ligne de commande.
 *
 * Purement additive : nouvelle table, rien d'existant n'est modifié.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quality_tests')) {
            return;
        }

        Schema::create('quality_tests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique();
            $table->string('type', 20);

            // Pas de suppression en cascade : un essai est une preuve.
            $table->foreignId('order_lines_id')->constrained('order_lines');
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->string('part_reference', 80)->nullable();
            $table->string('weld_reference', 80)->nullable();
            $table->foreignId('welder_user_id')->nullable()->constrained('users');

            $table->string('standard', 120)->nullable();
            $table->text('acceptance_criteria')->nullable();
            $table->string('extent', 80)->nullable();

            // Épreuves de pression et d'étanchéité
            $table->decimal('design_pressure', 10, 3)->nullable();
            $table->decimal('test_pressure', 10, 3)->nullable();
            $table->string('pressure_unit', 10)->nullable();
            $table->unsignedInteger('hold_minutes')->nullable();
            $table->string('test_medium', 60)->nullable();
            $table->decimal('temperature', 6, 1)->nullable();

            // CND
            $table->string('technique', 120)->nullable();

            $table->foreignId('operator_user_id')->nullable()->constrained('users');
            $table->string('operator_name', 120)->nullable();
            $table->string('operator_certification', 120)->nullable();
            $table->foreignId('quality_control_device_id')->nullable()->constrained('quality_control_devices')->nullOnDelete();
            // Échéance d'étalonnage de l'appareil au moment de l'essai (preuve figée)
            $table->date('device_calibration_due_at')->nullable();
            $table->string('witness', 160)->nullable();

            $table->dateTime('performed_at')->nullable();
            $table->string('result', 20)->default('pending');
            $table->text('findings')->nullable();
            $table->text('comment')->nullable();

            $table->foreignId('quality_non_conformity_id')->nullable()->constrained('quality_non_conformities')->nullOnDelete();
            $table->foreignId('report_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['order_lines_id', 'type']);
            $table->index(['result', 'approved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_tests');
    }
};

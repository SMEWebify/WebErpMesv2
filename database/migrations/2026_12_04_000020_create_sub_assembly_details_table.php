<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 du chantier nomenclature multi-niveau.
 *
 * Donne au sous-ensemble la même surface technique qu'une ligne de devis / commande :
 * une table de détails symétrique à `quote_line_details` (cotes, matière, plans,
 * commentaires, custom_requirements), plus `ind` et `equipment_tag` directement
 * sur `sub_assemblies` (comme c'est le cas sur les lignes).
 *
 * Migration additive, pas de backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_assembly_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sub_assemblies_id');

            $table->decimal('x_size', 10, 3)->nullable();
            $table->decimal('y_size', 10, 3)->nullable();
            $table->decimal('z_size', 10, 3)->nullable();
            $table->decimal('x_oversize', 10, 3)->nullable();
            $table->decimal('y_oversize', 10, 3)->nullable();
            $table->decimal('z_oversize', 10, 3)->nullable();
            $table->decimal('diameter', 10, 3)->nullable();
            $table->decimal('diameter_oversize', 10, 3)->nullable();

            $table->string('material', 255)->nullable();
            $table->decimal('thickness', 10, 3)->nullable();
            $table->string('finishing', 255)->nullable();
            $table->decimal('weight', 10, 3)->nullable();
            $table->integer('bend_count')->nullable();
            $table->decimal('material_loss_rate', 10, 3)->nullable();

            // Références CAO / CAM locales (hors GED) — même sémantique que sur
            // QuoteLineDetails : chemins réseau atelier, dossier CAM partagé.
            // La GED unifiée passe par l'alias sub-assembly du FileableRegistry.
            $table->string('cad_file', 255)->nullable();
            $table->string('cam_file', 255)->nullable();
            $table->string('cad_file_path', 255)->nullable();
            $table->string('cam_file_path', 255)->nullable();
            $table->string('picture', 255)->nullable();

            $table->text('internal_comment')->nullable();
            $table->text('external_comment')->nullable();
            $table->json('custom_requirements')->nullable();

            $table->timestamps();

            $table->index('sub_assemblies_id', 'sub_assembly_details_sub_id_index');
        });

        Schema::table('sub_assemblies', function (Blueprint $table) {
            // Indice de plan (comme quote_lines.ind / order_lines.ind).
            $table->string('ind', 50)->nullable()->after('label');
            // Repères d'équipement (JSON, cast par HasEquipmentTags) — nucléaire.
            $table->text('equipment_tag')->nullable()->after('ind');
        });
    }

    public function down(): void
    {
        Schema::table('sub_assemblies', function (Blueprint $table) {
            $table->dropColumn(['ind', 'equipment_tag']);
        });

        Schema::dropIfExists('sub_assembly_details');
    }
};

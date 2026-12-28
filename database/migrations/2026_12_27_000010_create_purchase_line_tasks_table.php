<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opérations couvertes par une ligne d'achat (ou de demande de prix) regroupée :
 * des fractions d'un même article (0,0019 tôle par pièce, Nest4Quote) achetées
 * ensemble, arrondies une seule fois au-dessus au lieu d'une tôle par opération.
 *
 * La ligne garde `tasks_id` = première opération du groupe : tout ce qui lit
 * `tasks_id` continue de marcher. Une ligne sans groupe n'a aucune ligne ici.
 * Additive seulement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_line_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_line_id')->nullable()
                ->constrained('purchase_lines', 'id', 'plt_purchase_line_fk')->cascadeOnDelete();
            $table->foreignId('purchase_quotation_line_id')->nullable()
                ->constrained('purchase_quotation_lines', 'id', 'plt_quotation_line_fk')->cascadeOnDelete();
            $table->foreignId('task_id')
                ->constrained('tasks', 'id', 'plt_task_fk')->cascadeOnDelete();
            // Quantité de l'article attendue par l'opération (fraction, avant arrondi)
            $table->decimal('qty', 14, 6)->default(0);
            $table->timestamps();

            $table->index('task_id', 'plt_task_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_line_tasks');
    }
};

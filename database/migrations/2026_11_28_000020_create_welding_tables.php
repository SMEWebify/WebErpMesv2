<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soudage : modes opératoires (DMOS, appuyés sur un QMOS) et qualifications
 * des soudeurs (EN ISO 9606) avec leurs confirmations semestrielles.
 *
 * Purement additive : nouvelles tables, et colonnes nullables sur `tasks`
 * (mode opératoire de l'opération), `task_activities` (mode opératoire figé
 * au pointage) et `users` (poinçon du soudeur). Null partout = rien ne change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('welding_procedures')) {
            Schema::create('welding_procedures', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('revision', 10)->nullable();
                $table->string('label');
                $table->string('standard', 40)->nullable();
                $table->string('wpqr_reference', 80)->nullable();
                $table->string('process', 20)->nullable();
                $table->string('joint_type', 10)->nullable();
                $table->string('material_group', 40)->nullable();
                $table->string('filler_material', 80)->nullable();
                $table->decimal('thickness_min', 8, 2)->nullable();
                $table->decimal('thickness_max', 8, 2)->nullable();
                $table->decimal('diameter_min', 8, 2)->nullable();
                $table->string('positions', 80)->nullable();
                $table->text('comment')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('welder_qualifications')) {
            Schema::create('welder_qualifications', function (Blueprint $table) {
                $table->id();
                // Pas de suppression en cascade : la qualification est une preuve.
                $table->foreignId('user_id')->constrained('users');
                $table->string('standard', 40)->default('ISO 9606-1');
                $table->string('designation')->nullable();
                $table->string('process', 20);
                $table->string('product_form', 10)->nullable();
                $table->string('joint_type', 10)->nullable();
                $table->string('material_group', 40)->nullable();
                $table->string('filler_material', 80)->nullable();
                $table->decimal('thickness_min', 8, 2)->nullable();
                $table->decimal('thickness_max', 8, 2)->nullable();
                $table->decimal('diameter_min', 8, 2)->nullable();
                $table->string('positions', 80)->nullable();
                $table->string('certificate_number', 80)->nullable();
                $table->string('examiner', 120)->nullable();
                $table->date('qualified_at');
                $table->date('expires_at')->nullable();
                $table->text('comment')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->index(['user_id', 'active']);
            });
        }

        if (! Schema::hasTable('welder_qualification_confirmations')) {
            Schema::create('welder_qualification_confirmations', function (Blueprint $table) {
                $table->id();
                // Nom explicite : le nom par défaut dépasse les 64 caractères de MySQL.
                $table->foreignId('welder_qualification_id')
                    ->constrained('welder_qualifications', 'id', 'welder_qual_confirmations_qualification_fk');
                $table->date('confirmed_on');
                $table->foreignId('confirmed_by')->nullable()->constrained('users');
                $table->string('comment')->nullable();
                $table->timestamps();

                $table->index(['welder_qualification_id', 'confirmed_on'], 'welder_qual_conf_idx');
            });
        }

        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('tasks', 'welding_procedure_id')) {
                $table->foreignId('welding_procedure_id')->nullable()->constrained('welding_procedures')->nullOnDelete();
            }
        });

        Schema::table('task_activities', function (Blueprint $table) {
            if (! Schema::hasColumn('task_activities', 'welding_procedure_id')) {
                $table->foreignId('welding_procedure_id')->nullable()->constrained('welding_procedures')->nullOnDelete();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'welder_stamp')) {
                $table->string('welder_stamp', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('welder_stamp');
        });

        Schema::table('task_activities', function (Blueprint $table) {
            $table->dropForeign(['welding_procedure_id']);
            $table->dropColumn('welding_procedure_id');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['welding_procedure_id']);
            $table->dropColumn('welding_procedure_id');
        });

        Schema::dropIfExists('welder_qualification_confirmations');
        Schema::dropIfExists('welder_qualifications');
        Schema::dropIfExists('welding_procedures');
    }
};

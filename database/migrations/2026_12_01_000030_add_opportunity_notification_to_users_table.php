<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Préférences de la notification « opportunité qui vous est affectée » :
     * cloche active par défaut, e-mail inactif, comme les autres types.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'opportunity_notification')) {
                $table->boolean('opportunity_notification')->default(1)->after('pre_order_email_notification');
            }
            if (! Schema::hasColumn('users', 'opportunity_email_notification')) {
                $table->boolean('opportunity_email_notification')->default(false)->after('opportunity_notification');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['opportunity_email_notification', 'opportunity_notification'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

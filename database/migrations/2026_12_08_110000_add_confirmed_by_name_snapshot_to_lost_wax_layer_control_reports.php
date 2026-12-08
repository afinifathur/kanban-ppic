<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lost_wax_layer_control_reports') && ! Schema::hasColumn('lost_wax_layer_control_reports', 'confirmed_by_name_snapshot')) {
            Schema::table('lost_wax_layer_control_reports', function (Blueprint $table) {
                $table->string('confirmed_by_name_snapshot', 150)->nullable()->after('confirmed_by');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lost_wax_layer_control_reports') && Schema::hasColumn('lost_wax_layer_control_reports', 'confirmed_by_name_snapshot')) {
            Schema::table('lost_wax_layer_control_reports', function (Blueprint $table) {
                $table->dropColumn('confirmed_by_name_snapshot');
            });
        }
    }
};

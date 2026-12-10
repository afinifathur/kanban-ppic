<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lost_wax_layer_control_reports') && ! Schema::hasColumn('lost_wax_layer_control_reports', 'sand_formula_option')) {
            Schema::table('lost_wax_layer_control_reports', function (Blueprint $table) {
                $table->string('sand_formula_option', 30)
                    ->nullable()
                    ->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lost_wax_layer_control_reports') && Schema::hasColumn('lost_wax_layer_control_reports', 'sand_formula_option')) {
            Schema::table('lost_wax_layer_control_reports', function (Blueprint $table) {
                $table->dropColumn('sand_formula_option');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('production_plan_groups', 'origin_type')) {
            Schema::table('production_plan_groups', function (Blueprint $table) {
                $table->string('origin_type', 32)->default('NORMAL')->after('product_scope');
                $table->index('origin_type', 'idx_ppg_origin_type');
            });

            DB::table('production_plan_groups')
                ->whereNull('origin_type')
                ->orWhere('origin_type', '')
                ->update(['origin_type' => 'NORMAL']);
        }

        if (! Schema::hasColumn('production_plans', 'origin_type')) {
            Schema::table('production_plans', function (Blueprint $table) {
                $table->string('origin_type', 32)->default('NORMAL')->after('production_domain');
                $table->index('origin_type', 'idx_pp_origin_type');
            });

            DB::table('production_plans')
                ->whereNull('origin_type')
                ->orWhere('origin_type', '')
                ->update(['origin_type' => 'NORMAL']);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('production_plans', 'origin_type')) {
            Schema::table('production_plans', function (Blueprint $table) {
                $table->dropIndex('idx_pp_origin_type');
                $table->dropColumn('origin_type');
            });
        }

        if (Schema::hasColumn('production_plan_groups', 'origin_type')) {
            Schema::table('production_plan_groups', function (Blueprint $table) {
                $table->dropIndex('idx_ppg_origin_type');
                $table->dropColumn('origin_type');
            });
        }
    }
};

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
        if (! Schema::hasTable('lost_wax_casting_result_trees')) {
            return;
        }

        Schema::table('lost_wax_casting_result_trees', function (Blueprint $table) {
            if (! Schema::hasColumn('lost_wax_casting_result_trees', 'status')) {
                $table->string('status', 20)
                    ->default('ACTIVE')
                    ->after('defect_pcs');
            }

            if (! Schema::hasColumn('lost_wax_casting_result_trees', 'removed_at')) {
                $table->timestamp('removed_at')
                    ->nullable()
                    ->after('status');
            }

            if (! Schema::hasColumn('lost_wax_casting_result_trees', 'removed_by')) {
                $table->foreignId('removed_by')
                    ->nullable()
                    ->after('removed_at')
                    ->constrained('users', 'id', 'fk_lw_crt_removed_by')
                    ->nullOnDelete();
            }
        });

        // Backfill any existing rows to ACTIVE
        if (Schema::hasColumn('lost_wax_casting_result_trees', 'status')) {
            DB::table('lost_wax_casting_result_trees')
                ->whereNull('status')
                ->orWhere('status', '')
                ->update(['status' => 'ACTIVE']);
        }

        // Add composite index if missing
        $indexes = collect(Schema::getIndexes('lost_wax_casting_result_trees'))->pluck('name')->all();
        if (! in_array('idx_lw_crt_result_status', $indexes, true)) {
            Schema::table('lost_wax_casting_result_trees', function (Blueprint $table) {
                $table->index(['lost_wax_casting_result_id', 'status'], 'idx_lw_crt_result_status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('lost_wax_casting_result_trees')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('lost_wax_casting_result_trees'))->pluck('name')->all();
        if (in_array('idx_lw_crt_result_status', $indexes, true)) {
            Schema::table('lost_wax_casting_result_trees', function (Blueprint $table) {
                $table->dropIndex('idx_lw_crt_result_status');
            });
        }

        Schema::table('lost_wax_casting_result_trees', function (Blueprint $table) {
            if (Schema::hasColumn('lost_wax_casting_result_trees', 'removed_by')) {
                $table->dropForeign('fk_lw_crt_removed_by');
                $table->dropColumn('removed_by');
            }
            if (Schema::hasColumn('lost_wax_casting_result_trees', 'removed_at')) {
                $table->dropColumn('removed_at');
            }
            if (Schema::hasColumn('lost_wax_casting_result_trees', 'status')) {
                $table->dropColumn('status');
            }
        });
    }
};

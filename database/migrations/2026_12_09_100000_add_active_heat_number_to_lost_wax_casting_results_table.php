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
        if (! Schema::hasTable('lost_wax_casting_results') || Schema::hasColumn('lost_wax_casting_results', 'active_heat_number')) {
            return;
        }

        $mappedSecondaryIds = Schema::hasTable('lost_wax_casting_result_legacy_mappings')
            ? DB::table('lost_wax_casting_result_legacy_mappings')->pluck('secondary_casting_result_id')->all()
            : [];

        // Pre-flight check: fail clearly if unmapped COMPLETED rows have duplicate normalized heat_number
        $duplicateQuery = DB::table('lost_wax_casting_results')
            ->where('status', 'COMPLETED');

        if (! empty($mappedSecondaryIds)) {
            $duplicateQuery->whereNotIn('id', $mappedSecondaryIds);
        }

        $duplicates = $duplicateQuery
            ->selectRaw('UPPER(TRIM(heat_number)) as normalized_heat, COUNT(*) as cnt')
            ->groupByRaw('UPPER(TRIM(heat_number))')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('normalized_heat')
            ->all();

        if (! empty($duplicates)) {
            $list = implode(', ', $duplicates);
            throw new \RuntimeException(
                "Pre-flight check gagal: ditemukan duplikasi Heat Number aktif (status COMPLETED) yang belum termapping untuk [{$list}]. Selesaikan duplikasi historis terlebih dahulu sebelum membuat unique index active_heat_number."
            );
        }

        Schema::table('lost_wax_casting_results', function (Blueprint $table) {
            $table->string('active_heat_number', 100)
                ->nullable()
                ->after('heat_number');
        });

        // Backfill active_heat_number ONLY for COMPLETED primary/non-mapped rows;
        // CANCELLED rows and mapped secondary/unresolved rows remain NULL
        $backfillQuery = DB::table('lost_wax_casting_results')
            ->where('status', 'COMPLETED');

        if (! empty($mappedSecondaryIds)) {
            $backfillQuery->whereNotIn('id', $mappedSecondaryIds);
        }

        $backfillQuery->update([
            'active_heat_number' => DB::raw('UPPER(TRIM(heat_number))'),
        ]);

        Schema::table('lost_wax_casting_results', function (Blueprint $table) {
            $table->unique('active_heat_number', 'uk_lw_cr_active_heat');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('lost_wax_casting_results') && Schema::hasColumn('lost_wax_casting_results', 'active_heat_number')) {
            Schema::table('lost_wax_casting_results', function (Blueprint $table) {
                $table->dropUnique('uk_lw_cr_active_heat');
                $table->dropColumn('active_heat_number');
            });
        }
    }
};

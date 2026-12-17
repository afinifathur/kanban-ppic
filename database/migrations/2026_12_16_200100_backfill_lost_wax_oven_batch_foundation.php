<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $batches = DB::table('lost_wax_oven_batches')->orderBy('id')->get();

            foreach ($batches as $batch) {
                $existingRev = DB::table('lost_wax_oven_batch_revisions')
                    ->where('batch_id', $batch->id)
                    ->where('revision_number', 0)
                    ->first();

                if (! $existingRev) {
                    $totalLcr = DB::table('lost_wax_oven_batch_reports')
                        ->where('batch_id', $batch->id)
                        ->count();

                    $revId = DB::table('lost_wax_oven_batch_revisions')->insertGetId([
                        'batch_id' => $batch->id,
                        'revision_number' => 0,
                        'status' => $batch->status,
                        'notes' => $batch->notes,
                        'total_lcr' => $totalLcr,
                        'total_tanjek' => $batch->total_tanjek,
                        'total_pcs' => $batch->total_pcs,
                        'fitting_tanjek' => $batch->fitting_tanjek,
                        'fitting_pcs' => $batch->fitting_pcs,
                        'flange_ss_tanjek' => $batch->flange_ss_tanjek,
                        'flange_ss_pcs' => $batch->flange_ss_pcs,
                        'flange_besi_tanjek' => $batch->flange_besi_tanjek,
                        'flange_besi_pcs' => $batch->flange_besi_pcs,
                        'process_date' => $batch->process_date,
                        'created_by' => $batch->created_by,
                        'confirmed_by' => $batch->confirmed_by,
                        'confirmed_by_name_snapshot' => $batch->confirmed_by_name_snapshot,
                        'confirmed_at' => $batch->confirmed_at,
                        'cancelled_by' => $batch->cancelled_by,
                        'cancelled_at' => $batch->cancelled_at,
                        'cancel_reason' => $batch->cancel_reason,
                        'created_at' => $batch->created_at ?? now(),
                        'updated_at' => $batch->updated_at ?? now(),
                    ]);
                } else {
                    $revId = $existingRev->id;
                }

                DB::table('lost_wax_oven_batches')
                    ->where('id', $batch->id)
                    ->whereNull('current_revision_id')
                    ->update([
                        'current_revision_id' => $revId,
                        'current_revision_number' => 0,
                    ]);

                DB::table('lost_wax_oven_batch_items')
                    ->where('batch_id', $batch->id)
                    ->whereNull('revision_id')
                    ->update(['revision_id' => $revId]);

                DB::table('lost_wax_oven_batch_reports')
                    ->where('batch_id', $batch->id)
                    ->whereNull('revision_id')
                    ->update(['revision_id' => $revId]);
            }

            // Backfill ACTIVE claims for CONFIRMED batches (1 claim per physical lost_wax_tree_id)
            $confirmedItems = DB::table('lost_wax_oven_batch_items as obi')
                ->join('lost_wax_oven_batches as ob', 'ob.id', '=', 'obi.batch_id')
                ->where('ob.status', 'CONFIRMED')
                ->select([
                    'obi.lost_wax_tree_id',
                    'obi.batch_id',
                    'obi.lcr_report_id',
                    'obi.revision_id',
                    'ob.confirmed_by',
                    'ob.confirmed_at',
                ])
                ->orderBy('obi.batch_id')
                ->orderBy('obi.lost_wax_tree_id')
                ->get()
                ->groupBy('lost_wax_tree_id');

            foreach ($confirmedItems as $treeId => $rows) {
                $distinctBatches = $rows->pluck('batch_id')->unique()->values();
                $distinctLcrs = $rows->pluck('lcr_report_id')->unique()->values();

                if ($distinctBatches->count() > 1 || $distinctLcrs->count() > 1) {
                    Log::warning('[OvenBatchBackfill] Ambiguous ownership skipped for tree', [
                        'lost_wax_tree_id' => $treeId,
                        'batch_ids' => $distinctBatches->all(),
                        'lcr_report_ids' => $distinctLcrs->all(),
                    ]);

                    continue;
                }

                $alreadyActive = DB::table('lost_wax_oven_batch_tree_claims')
                    ->where('lost_wax_tree_id', $treeId)
                    ->where('claim_status', 'ACTIVE')
                    ->exists();

                if ($alreadyActive) {
                    continue;
                }

                $first = $rows->first();
                DB::table('lost_wax_oven_batch_tree_claims')->insert([
                    'lost_wax_tree_id' => $treeId,
                    'batch_id' => $first->batch_id,
                    'lcr_report_id' => $first->lcr_report_id,
                    'initial_revision_id' => $first->revision_id,
                    'claim_status' => 'ACTIVE',
                    'claimed_by' => $first->confirmed_by,
                    'claimed_at' => $first->confirmed_at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        // Drop unique constraint uk_lw_obr_active_lcr to allow 1 LCR -> multiple RFOs
        $driver = DB::getDriverName();
        $hasUniqueActiveLcr = false;

        if ($driver === 'mysql') {
            $hasUniqueActiveLcr = DB::table('information_schema.statistics')
                ->whereRaw('table_schema = DATABASE()')
                ->where('table_name', 'lost_wax_oven_batch_reports')
                ->where('index_name', 'uk_lw_obr_active_lcr')
                ->exists();
        } elseif ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('lost_wax_oven_batch_reports')");
            foreach ($indexes as $idx) {
                if (($idx->name ?? null) === 'uk_lw_obr_active_lcr') {
                    $hasUniqueActiveLcr = true;
                    break;
                }
            }
        }

        if ($hasUniqueActiveLcr) {
            Schema::table('lost_wax_oven_batch_reports', function (Blueprint $table) {
                $table->dropUnique('uk_lw_obr_active_lcr');
                $table->index('active_lcr_report_id', 'idx_lw_obr_active_lcr');
            });
        }
    }

    public function down(): void
    {
        // Non-destructive: keep backfilled foundation records
    }
};

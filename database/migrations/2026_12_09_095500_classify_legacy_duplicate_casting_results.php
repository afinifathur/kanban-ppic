<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Known historical duplicate normalized Heat Numbers identified during Phase 1.7A audit.
     *
     * @var array<int, string>
     */
    private array $operationalHeats = [
        'A401122606',
        'A402122603',
        'A402122606',
        'A402122608',
        'A404122602',
        'A405122601',
        'A420112605',
        'P421112613',
        'P427112604',
        'P430112610',
        'P403122607',
    ];

    /**
     * @var array<int, string>
     */
    private array $historicalDiffDateHeats = [
        'A408082608',
        'A408082612',
        'A408082618',
        'A408082619',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('lost_wax_casting_result_legacy_mappings') || ! Schema::hasTable('lost_wax_casting_results')) {
            return;
        }

        $now = Carbon::now();

        // 1. Evaluate the 11 operational groups (approve primary ONLY when cast_date, furnace, shift match and no tree overlap)
        foreach ($this->operationalHeats as $heat) {
            $headers = DB::table('lost_wax_casting_results')
                ->where('status', 'COMPLETED')
                ->whereRaw('UPPER(TRIM(heat_number)) = ?', [$heat])
                ->orderBy('id')
                ->get();

            if ($headers->count() <= 1) {
                continue;
            }

            $headerIds = $headers->pluck('id')->all();
            $treeIds = DB::table('lost_wax_casting_result_trees')
                ->whereIn('lost_wax_casting_result_id', $headerIds)
                ->pluck('lost_wax_tree_id')
                ->all();

            $hasTreeOverlap = count($treeIds) !== count(array_unique($treeIds));
            $distinctDates = $headers->pluck('cast_date')->unique()->count();
            $distinctFurnaces = $headers->pluck('furnace')->map(fn ($v) => trim((string) $v))->unique()->count();
            $distinctShifts = $headers->pluck('shift')->map(fn ($v) => trim((string) $v))->unique()->count();

            if (! $hasTreeOverlap && $distinctDates === 1 && $distinctFurnaces === 1 && $distinctShifts === 1) {
                $primary = $headers->first();
                foreach ($headers->slice(1) as $secondary) {
                    if ((int) $secondary->id === (int) $primary->id) {
                        continue;
                    }
                    $this->insertMappingIfMissing([
                        'secondary_casting_result_id' => $secondary->id,
                        'primary_casting_result_id' => $primary->id,
                        'normalized_heat_number' => $heat,
                        'classification' => 'OPERATIONAL_SAME_DATE_SPLIT',
                        'reason' => "Legacy same-date split with identical cast_date ({$primary->cast_date}), furnace ({$primary->furnace}), shift ({$primary->shift}), and non-overlapping trees. Primary CR#{$primary->id}.",
                        'resolution_status' => 'APPROVED',
                        'approved_by' => null,
                        'approved_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            } else {
                // Contradictory evidence (e.g., P427112604 furnace '4' vs '200'): leave primary NULL and mark PENDING_REVIEW
                $classification = $distinctDates > 1
                    ? 'HISTORICAL_DIFF_DATE_DUPLICATE'
                    : 'OPERATIONAL_FURNACE_MISMATCH';
                $reason = "Requires manual review: distinct_dates={$distinctDates}, distinct_furnaces={$distinctFurnaces}, distinct_shifts={$distinctShifts}, tree_overlap=" . ($hasTreeOverlap ? 'yes' : 'no') . '.';

                foreach ($headers as $row) {
                    $this->insertMappingIfMissing([
                        'secondary_casting_result_id' => $row->id,
                        'primary_casting_result_id' => null,
                        'normalized_heat_number' => $heat,
                        'classification' => $classification,
                        'reason' => $reason,
                        'resolution_status' => 'PENDING_REVIEW',
                        'approved_by' => null,
                        'approved_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // 2. Record the 4 historical different-date groups as PENDING_REVIEW without selecting any primary
        foreach ($this->historicalDiffDateHeats as $heat) {
            $headers = DB::table('lost_wax_casting_results')
                ->where('status', 'COMPLETED')
                ->whereRaw('UPPER(TRIM(heat_number)) = ?', [$heat])
                ->orderBy('id')
                ->get();

            if ($headers->count() <= 1) {
                continue;
            }

            $datesList = $headers->pluck('cast_date')->unique()->implode(', ');
            foreach ($headers as $row) {
                $this->insertMappingIfMissing([
                    'secondary_casting_result_id' => $row->id,
                    'primary_casting_result_id' => null,
                    'normalized_heat_number' => $heat,
                    'classification' => 'HISTORICAL_DIFF_DATE_DUPLICATE',
                    'reason' => "Historical duplicate with multiple cast_date values ({$datesList}); requires business review before primary assignment.",
                    'resolution_status' => 'PENDING_REVIEW',
                    'approved_by' => null,
                    'approved_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('lost_wax_casting_result_legacy_mappings')) {
            return;
        }

        $allKnown = array_merge($this->operationalHeats, $this->historicalDiffDateHeats);
        DB::table('lost_wax_casting_result_legacy_mappings')
            ->whereIn('normalized_heat_number', $allKnown)
            ->delete();
    }

    private function insertMappingIfMissing(array $payload): void
    {
        $exists = DB::table('lost_wax_casting_result_legacy_mappings')
            ->where('secondary_casting_result_id', $payload['secondary_casting_result_id'])
            ->exists();

        if (! $exists) {
            DB::table('lost_wax_casting_result_legacy_mappings')->insert($payload);
        }
    }
};

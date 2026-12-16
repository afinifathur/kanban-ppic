<?php

use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('production_plan_groups')
            || ! Schema::hasTable('production_plans')
            || ! Schema::hasColumn('production_plans', 'plan_group_id')
        ) {
            return;
        }

        DB::transaction(function () {
            $unassigned = DB::table('production_plans')
                ->whereNull('plan_group_id')
                ->orderBy('id')
                ->get(['id', 'title', 'production_domain', 'product_scope', 'created_at']);

            if ($unassigned->isEmpty()) {
                return;
            }

            $grouped = [];
            foreach ($unassigned as $row) {
                $planDate = $row->created_at
                    ? substr((string) $row->created_at, 0, 10)
                    : now()->format('Y-m-d');
                $title = (string) ($row->title ?? '');
                $domain = (string) ($row->production_domain ?: ProductionPlan::DOMAIN_LOST_WAX);
                $scope = $row->product_scope !== null && $row->product_scope !== ''
                    ? (string) $row->product_scope
                    : null;

                $key = ProductionPlanGroup::computeActiveGroupKey($planDate, $title, $domain, $scope);

                if (! isset($grouped[$key])) {
                    $grouped[$key] = [
                        'plan_date' => $planDate,
                        'title' => $title,
                        'production_domain' => $domain,
                        'product_scope' => $scope,
                        'earliest_created_at' => $row->created_at,
                        'ids' => [],
                    ];
                }

                $grouped[$key]['ids'][] = (int) $row->id;
                if (
                    $row->created_at !== null
                    && ($grouped[$key]['earliest_created_at'] === null || $row->created_at < $grouped[$key]['earliest_created_at'])
                ) {
                    $grouped[$key]['earliest_created_at'] = $row->created_at;
                }
            }

            foreach ($grouped as $key => $bucket) {
                $existingGroupId = DB::table('production_plan_groups')
                    ->where('active_group_key', $key)
                    ->whereNull('deleted_at')
                    ->value('id');

                if (! $existingGroupId) {
                    $ts = $bucket['earliest_created_at'] ?: now();
                    $existingGroupId = DB::table('production_plan_groups')->insertGetId([
                        'title' => $bucket['title'],
                        'plan_date' => $bucket['plan_date'],
                        'production_domain' => $bucket['production_domain'],
                        'product_scope' => $bucket['product_scope'],
                        'active_group_key' => $key,
                        'created_at' => $ts,
                        'updated_at' => $ts,
                    ]);
                }

                foreach (array_chunk($bucket['ids'], 500) as $chunk) {
                    DB::table('production_plans')
                        ->whereIn('id', $chunk)
                        ->whereNull('plan_group_id')
                        ->update(['plan_group_id' => $existingGroupId]);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('production_plans') && Schema::hasColumn('production_plans', 'plan_group_id')) {
            DB::table('production_plans')->update(['plan_group_id' => null]);
        }

        if (Schema::hasTable('production_plan_groups')) {
            DB::table('production_plan_groups')->delete();
        }
    }
};

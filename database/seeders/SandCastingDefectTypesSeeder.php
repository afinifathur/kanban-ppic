<?php

namespace Database\Seeders;

use App\Models\DefectType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SandCastingDefectTypesSeeder extends Seeder
{
    /**
     * Complete the 16 canonical Sand Casting defect categories across all 6 departments
     * without deleting, renaming, moving, or changing IDs of existing DefectType records.
     */
    public function run(): void
    {
        DB::transaction(function () {
            foreach (DefectType::SAND_CASTING_CANONICAL_DEPARTMENTS as $department) {
                $existingRows = DefectType::query()
                    ->where('department', $department)
                    ->orderBy('id', 'asc')
                    ->get();

                $byUpperName = [];
                foreach ($existingRows as $row) {
                    $key = strtoupper(trim((string) $row->name));
                    if (! isset($byUpperName[$key])) {
                        $byUpperName[$key] = $row;
                    }
                }

                foreach (DefectType::SAND_CASTING_STANDARD_CATEGORIES as $standardName) {
                    $matched = null;
                    foreach (DefectType::aliasesForStandardCategory($standardName) as $alias) {
                        $aliasKey = strtoupper(trim($alias));
                        if (isset($byUpperName[$aliasKey])) {
                            $matched = $byUpperName[$aliasKey];
                            break;
                        }
                    }

                    if ($matched !== null) {
                        if (! $matched->is_active) {
                            $matched->update(['is_active' => true]);
                        }

                        continue;
                    }

                    $created = DefectType::create([
                        'department' => $department,
                        'name' => $standardName,
                        'is_active' => true,
                    ]);

                    $byUpperName[strtoupper($standardName)] = $created;
                }
            }
        });
    }
}

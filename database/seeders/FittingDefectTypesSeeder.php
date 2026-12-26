<?php

namespace Database\Seeders;

use App\Models\DefectType;
use Illuminate\Database\Seeder;

class FittingDefectTypesSeeder extends Seeder
{
    /**
     * Canonical 17 universal defect types for Fitting Production.
     * Applicable across all 6 operational stages (netto_pf, kimia, marking, bubut_cnc_pf, qc_pf, gudang_jadi_pf).
     *
     * @var list<string>
     */
    public const UNIVERSAL_DEFECT_NAMES = DefectType::FITTING_STANDARD_CATEGORIES;

    public const CANONICAL_DEPARTMENT = DefectType::FITTING_CANONICAL_DEPARTMENT;

    /**
     * Run the database seeds.
     * Strictly idempotent: preserves existing IDs, sets is_active = true for canonical categories,
     * retires legacy RUSAK VIEW (is_active = false), and never deletes or renames historical records.
     */
    public function run(): void
    {
        foreach (DefectType::FITTING_STANDARD_CATEGORIES as $name) {
            DefectType::updateOrCreate(
                [
                    'department' => self::CANONICAL_DEPARTMENT,
                    'name' => $name,
                ],
                [
                    'is_active' => true,
                ]
            );
        }

        // Retire legacy RUSAK VIEW without deleting or changing its primary key
        DefectType::where('department', self::CANONICAL_DEPARTMENT)
            ->whereIn('name', DefectType::FITTING_LEGACY_RETIRED_CATEGORIES)
            ->update(['is_active' => false]);
    }
}

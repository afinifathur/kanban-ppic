<?php

use Database\Seeders\SandCastingDefectTypesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Idempotently standardizes the 16 canonical Sand Casting defect categories across all 6 departments
     * while preserving every existing DefectType ID, name, department, and historical reference.
     */
    public function up(): void
    {
        if (! Schema::hasTable('defect_types')) {
            return;
        }

        (new SandCastingDefectTypesSeeder)->run();
    }

    /**
     * Reverse the migrations.
     * Intentionally a no-op to protect existing DefectType IDs and historical restrictOnDelete references.
     */
    public function down(): void
    {
        // Never delete defect_types records in rollback to preserve historical FK integrity.
    }
};

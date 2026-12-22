<?php

use Database\Seeders\SandCastingDefectTypesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Idempotently adds RUSAK BOR across all 6 Sand Casting departments
     * without modifying, renaming, or deleting any existing DefectType records.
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
     * Intentionally a no-op to preserve historical DefectType IDs and FK integrity.
     */
    public function down(): void
    {
        // Never delete defect_types records in rollback.
    }
};

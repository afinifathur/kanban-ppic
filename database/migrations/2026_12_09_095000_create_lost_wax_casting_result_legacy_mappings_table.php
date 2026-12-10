<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('lost_wax_casting_result_legacy_mappings')) {
            return;
        }

        Schema::create('lost_wax_casting_result_legacy_mappings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('secondary_casting_result_id')
                ->unique('uk_lw_crlm_secondary')
                ->constrained('lost_wax_casting_results', 'id', 'fk_lw_crlm_secondary')
                ->restrictOnDelete();

            $table->foreignId('primary_casting_result_id')
                ->nullable()
                ->constrained('lost_wax_casting_results', 'id', 'fk_lw_crlm_primary')
                ->restrictOnDelete();

            $table->string('normalized_heat_number', 100)->index('idx_lw_crlm_heat');
            $table->string('classification', 64);
            $table->text('reason');
            $table->string('resolution_status', 32)->default('PENDING_REVIEW')->index('idx_lw_crlm_status');

            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users', 'id', 'fk_lw_crlm_approved_by')
                ->nullOnDelete();
            $table->timestamp('approved_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lost_wax_casting_result_legacy_mappings');
    }
};

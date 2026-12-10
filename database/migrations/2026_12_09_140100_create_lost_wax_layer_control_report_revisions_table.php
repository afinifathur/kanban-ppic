<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lost_wax_layer_control_report_revisions')) {
            return;
        }

        Schema::create('lost_wax_layer_control_report_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')
                ->constrained('lost_wax_layer_control_reports', 'id', 'fk_lw_lcr_rev_report')
                ->restrictOnDelete();
            $table->unsignedSmallInteger('revision_number');
            $table->string('previous_sand_option', 30)->nullable();
            $table->string('new_sand_option', 30);
            $table->text('revision_reason');
            $table->foreignId('revised_by')
                ->constrained('users', 'id', 'fk_lw_lcr_rev_user')
                ->restrictOnDelete();
            $table->string('revised_by_name_snapshot', 150);
            $table->dateTime('revised_at');
            $table->json('snapshot_payload');
            $table->string('idempotency_key', 64)
                ->nullable()
                ->unique('uk_lw_lcr_rev_idempotency');
            $table->timestamps();

            $table->unique(['report_id', 'revision_number'], 'uk_lw_lcr_rev_report_num');
            $table->index(['report_id', 'revision_number'], 'idx_lw_lcr_rev_report_num');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_wax_layer_control_report_revisions');
    }
};

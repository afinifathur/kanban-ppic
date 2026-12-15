<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lost_wax_oven_batches')) {
            Schema::create('lost_wax_oven_batches', function (Blueprint $table) {
                $table->id();
                $table->string('batch_number', 60)->unique('uk_lw_ob_batch_number');
                $table->string('status', 30)->default('CONFIRMED');
                $table->text('notes')->nullable();
                $table->unsignedInteger('total_tanjek')->default(0);
                $table->unsignedInteger('total_pcs')->default(0);
                $table->unsignedInteger('fitting_tanjek')->default(0);
                $table->unsignedInteger('fitting_pcs')->default(0);
                $table->unsignedInteger('flange_ss_tanjek')->default(0);
                $table->unsignedInteger('flange_ss_pcs')->default(0);
                $table->unsignedInteger('flange_besi_tanjek')->default(0);
                $table->unsignedInteger('flange_besi_pcs')->default(0);
                $table->date('process_date')->nullable();
                $table->string('idempotency_key', 64)->nullable()->unique('uk_lw_ob_idempotency');
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
                $table->string('confirmed_by_name_snapshot', 150);
                $table->dateTime('confirmed_at');
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('cancelled_at')->nullable();
                $table->text('cancel_reason')->nullable();
                $table->timestamps();

                $table->index(['status', 'confirmed_at'], 'idx_lw_ob_status_confirmed');
            });
        }

        if (! Schema::hasTable('lost_wax_oven_batch_reports')) {
            Schema::create('lost_wax_oven_batch_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('batch_id')->constrained('lost_wax_oven_batches')->restrictOnDelete();
                $table->foreignId('lcr_report_id')->constrained('lost_wax_layer_control_reports')->restrictOnDelete();
                $table->unsignedBigInteger('active_lcr_report_id')->nullable()->unique('uk_lw_obr_active_lcr');
                $table->string('lcr_report_number_snapshot', 60);
                $table->string('rack_label_snapshot', 50);
                $table->date('process_date_snapshot')->nullable();
                $table->unsignedInteger('tanjek_count')->default(0);
                $table->unsignedInteger('pcs_count')->default(0);
                $table->timestamps();

                $table->index(['batch_id', 'lcr_report_id'], 'idx_lw_obr_batch_lcr');
            });
        }

        if (! Schema::hasTable('lost_wax_oven_batch_items')) {
            Schema::create('lost_wax_oven_batch_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('batch_id')->constrained('lost_wax_oven_batches')->restrictOnDelete();
                $table->string('category', 30);
                $table->foreignId('lcr_report_id')->constrained('lost_wax_layer_control_reports')->restrictOnDelete();
                $table->string('lcr_report_number_snapshot', 60);
                $table->foreignId('lost_wax_tree_id')->constrained('lost_wax_trees')->restrictOnDelete();
                $table->string('barcode', 100);
                $table->unsignedBigInteger('production_plan_id')->nullable();
                $table->unsignedBigInteger('print_order_line_id')->nullable();
                $table->string('production_code_snapshot', 255);
                $table->string('item_name_snapshot', 255);
                $table->string('aisi_snapshot', 100)->nullable();
                $table->string('size_snapshot', 100)->nullable();
                $table->unsignedTinyInteger('tanjek_count')->default(1);
                $table->unsignedInteger('pcs_per_tanjek')->default(0);
                $table->unsignedInteger('total_pcs')->default(0);
                $table->boolean('is_category_anomaly')->default(false);
                $table->string('anomaly_note', 255)->nullable();
                $table->date('process_date_snapshot')->nullable();
                $table->dateTime('final_scan_at')->nullable();
                $table->timestamps();

                $table->index(['batch_id', 'category'], 'idx_lw_obi_batch_cat');
                $table->index(['batch_id', 'lost_wax_tree_id'], 'idx_lw_obi_batch_tree');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_wax_oven_batch_items');
        Schema::dropIfExists('lost_wax_oven_batch_reports');
        Schema::dropIfExists('lost_wax_oven_batches');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lost_wax_layer_control_reports')) {
            Schema::create('lost_wax_layer_control_reports', function (Blueprint $table) {
                $table->id();
                $table->string('report_number', 60)->unique();
                $table->foreignId('rack_id')->constrained('lost_wax_coating_racks')->restrictOnDelete();
                $table->string('rack_label_snapshot', 50);
                $table->date('entry_date');
                $table->string('status', 30)->default('CONFIRMED');
                $table->unsignedInteger('total_tanjek')->default(0);
                $table->unsignedInteger('total_pcs')->default(0);
                $table->unsignedInteger('fitting_tanjek')->default(0);
                $table->unsignedInteger('fitting_pcs')->default(0);
                $table->unsignedInteger('flange_tanjek')->default(0);
                $table->unsignedInteger('flange_pcs')->default(0);
                $table->string('idempotency_key', 64)->nullable()->unique();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
                $table->dateTime('confirmed_at');
                $table->timestamps();

                $table->index(['rack_id', 'entry_date'], 'idx_lw_lcr_rack_date');
            });
        }

        if (! Schema::hasTable('lost_wax_layer_control_report_items')) {
            Schema::create('lost_wax_layer_control_report_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('report_id')->constrained('lost_wax_layer_control_reports')->cascadeOnDelete();
                $table->foreignId('lost_wax_tree_id')->unique('uniq_lw_lcr_item_tree')->constrained('lost_wax_trees')->restrictOnDelete();
                $table->string('barcode', 100);
                $table->string('production_code_snapshot', 255);
                $table->json('allocations_snapshot')->nullable();
                $table->string('item_name_snapshot', 255);
                $table->string('aisi_snapshot', 100)->nullable();
                $table->string('size_snapshot', 100)->nullable();
                $table->string('product_category', 30)->default('OTHER');
                $table->unsignedInteger('original_qty')->default(0);
                $table->unsignedInteger('total_defect_qty')->default(0);
                $table->unsignedInteger('isi_qty')->default(0);
                $table->unsignedInteger('layer_1_qty')->default(0);
                $table->unsignedInteger('layer_2_qty')->default(0);
                $table->unsignedInteger('layer_3_qty')->default(0);
                $table->unsignedInteger('layer_4_qty')->default(0);
                $table->unsignedInteger('layer_5_qty')->default(0);
                $table->unsignedInteger('layer_6_qty')->default(0);
                $table->unsignedInteger('layer_7_qty')->default(0);
                $table->dateTime('layer_1_at');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lost_wax_layer_control_report_layers')) {
            Schema::create('lost_wax_layer_control_report_layers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('report_id')->constrained('lost_wax_layer_control_reports')->cascadeOnDelete();
                $table->unsignedTinyInteger('layer_number');
                $table->string('layer_stage', 20);
                $table->date('scan_date')->nullable();
                $table->dateTime('scan_started_at')->nullable();
                $table->string('operator_name_snapshot', 150)->nullable();
                $table->timestamps();

                $table->unique(['report_id', 'layer_number'], 'uniq_lw_lcr_layer_num');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_wax_layer_control_report_layers');
        Schema::dropIfExists('lost_wax_layer_control_report_items');
        Schema::dropIfExists('lost_wax_layer_control_reports');
    }
};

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
        if (! Schema::hasTable('packing_crate_assignments')) {
            Schema::create('packing_crate_assignments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('plan_group_id');
                $table->unsignedBigInteger('production_plan_id')->nullable();
                $table->unsignedBigInteger('casting_result_id')->nullable();
                $table->string('production_code', 100);
                $table->string('heat_number', 60);
                $table->string('crate_number', 50);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('plan_group_id', 'fk_pca_plan_group_id')
                    ->references('id')
                    ->on('production_plan_groups')
                    ->restrictOnDelete();

                $table->foreign('production_plan_id', 'fk_pca_production_plan_id')
                    ->references('id')
                    ->on('production_plans')
                    ->nullOnDelete();

                $table->foreign('casting_result_id', 'fk_pca_casting_result_id')
                    ->references('id')
                    ->on('sand_casting_casting_results')
                    ->nullOnDelete();

                $table->foreign('created_by', 'fk_pca_created_by')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();

                $table->foreign('updated_by', 'fk_pca_updated_by')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();

                $table->unique(
                    ['plan_group_id', 'production_code', 'heat_number'],
                    'uk_pca_group_code_heat'
                );

                $table->index(['plan_group_id', 'crate_number'], 'idx_pca_group_crate');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packing_crate_assignments');
    }
};

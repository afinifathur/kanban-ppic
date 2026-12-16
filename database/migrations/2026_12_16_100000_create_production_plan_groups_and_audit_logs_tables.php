<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('production_plan_groups')) {
            Schema::create('production_plan_groups', function (Blueprint $table) {
                $table->id();
                $table->string('title', 255);
                $table->date('plan_date');
                $table->string('production_domain', 50);
                $table->string('product_scope', 100)->nullable();
                $table->date('target_delivery_date')->nullable();
                $table->text('notes')->nullable();
                $table->string('active_group_key', 64)->nullable()->unique('uk_ppg_active_group_key');
                $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->foreignId('archived_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('archived_reason', 500)->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->index(['plan_date', 'production_domain', 'product_scope'], 'idx_ppg_lookup');
                $table->index('deleted_at', 'idx_ppg_deleted');
            });
        }

        if (Schema::hasTable('production_plans') && ! Schema::hasColumn('production_plans', 'plan_group_id')) {
            Schema::table('production_plans', function (Blueprint $table) {
                $table->unsignedBigInteger('plan_group_id')->nullable()->after('title');
                $table->index('plan_group_id', 'idx_pp_plan_group_id');
                $table->foreign('plan_group_id', 'fk_pp_plan_group')
                    ->references('id')
                    ->on('production_plan_groups')
                    ->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('production_plan_audit_logs')) {
            Schema::create('production_plan_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->char('batch_uuid', 36)->nullable();
                $table->string('action', 40);
                $table->unsignedBigInteger('production_plan_id')->nullable();
                $table->string('code_snapshot', 255)->nullable();
                $table->integer('qty_planned_snapshot')->nullable();
                $table->unsignedBigInteger('from_group_id')->nullable();
                $table->string('from_title_snapshot', 255)->nullable();
                $table->unsignedBigInteger('to_group_id')->nullable();
                $table->string('to_title_snapshot', 255)->nullable();
                $table->string('reason', 500)->nullable();
                $table->json('metadata')->nullable();
                $table->unsignedBigInteger('acted_by')->nullable();
                $table->string('acted_by_name_snapshot', 255)->nullable();
                $table->timestamp('acted_at');
                $table->timestamps();

                $table->index(['production_plan_id', 'acted_at'], 'idx_ppal_plan');
                $table->index(['from_group_id', 'to_group_id', 'acted_at'], 'idx_ppal_groups');
                $table->index('batch_uuid', 'idx_ppal_batch');
                $table->index('action', 'idx_ppal_action');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('production_plans') && Schema::hasColumn('production_plans', 'plan_group_id')) {
            Schema::table('production_plans', function (Blueprint $table) {
                $table->dropForeign('fk_pp_plan_group');
                $table->dropIndex('idx_pp_plan_group_id');
                $table->dropColumn('plan_group_id');
            });
        }

        Schema::dropIfExists('production_plan_audit_logs');
        Schema::dropIfExists('production_plan_groups');
    }
};

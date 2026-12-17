<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lost_wax_oven_batch_revisions')) {
            Schema::create('lost_wax_oven_batch_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('batch_id')->constrained('lost_wax_oven_batches')->restrictOnDelete();
                $table->unsignedInteger('revision_number');
                $table->string('status', 30)->default('DRAFT');
                $table->text('notes')->nullable();
                $table->unsignedInteger('total_lcr')->default(0);
                $table->unsignedInteger('total_tanjek')->default(0);
                $table->unsignedInteger('total_pcs')->default(0);
                $table->unsignedInteger('fitting_tanjek')->default(0);
                $table->unsignedInteger('fitting_pcs')->default(0);
                $table->unsignedInteger('flange_ss_tanjek')->default(0);
                $table->unsignedInteger('flange_ss_pcs')->default(0);
                $table->unsignedInteger('flange_besi_tanjek')->default(0);
                $table->unsignedInteger('flange_besi_pcs')->default(0);
                $table->date('process_date')->nullable();
                $table->string('idempotency_key', 64)->nullable()->unique('uk_lw_obrev_idempotency');
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('confirmed_by_name_snapshot', 150)->nullable();
                $table->dateTime('confirmed_at')->nullable();
                $table->foreignId('reopened_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('reopened_at')->nullable();
                $table->text('reopen_reason')->nullable();
                $table->dateTime('superseded_at')->nullable();
                $table->unsignedBigInteger('superseded_by_revision_id')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('cancelled_at')->nullable();
                $table->text('cancel_reason')->nullable();
                $table->timestamps();

                $table->unique(['batch_id', 'revision_number'], 'uk_lw_obrev_batch_rev');
                $table->index(['batch_id', 'status'], 'idx_lw_obrev_batch_status');
            });
        }

        if (! Schema::hasTable('lost_wax_oven_batch_tree_claims')) {
            Schema::create('lost_wax_oven_batch_tree_claims', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lost_wax_tree_id')->constrained('lost_wax_trees')->restrictOnDelete();
                $table->foreignId('batch_id')->constrained('lost_wax_oven_batches')->restrictOnDelete();
                $table->foreignId('lcr_report_id')->constrained('lost_wax_layer_control_reports')->restrictOnDelete();
                $table->foreignId('initial_revision_id')->nullable()->constrained('lost_wax_oven_batch_revisions')->restrictOnDelete();
                $table->foreignId('released_in_revision_id')->nullable()->constrained('lost_wax_oven_batch_revisions')->restrictOnDelete();
                $table->string('claim_status', 30)->default('ACTIVE');
                $table->unsignedBigInteger('active_tree_key')
                    ->storedAs("CASE WHEN claim_status = 'ACTIVE' THEN lost_wax_tree_id ELSE NULL END")
                    ->nullable()
                    ->unique('uk_lw_obtc_active_tree');
                $table->foreignId('claimed_by')->constrained('users')->restrictOnDelete();
                $table->dateTime('claimed_at');
                $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('released_at')->nullable();
                $table->text('release_reason')->nullable();
                $table->timestamps();

                $table->index(['batch_id', 'claim_status', 'lost_wax_tree_id'], 'idx_lw_obtc_batch_status_tree');
                $table->index(['lost_wax_tree_id', 'claim_status'], 'idx_lw_obtc_tree_status');
            });
        }

        if (! Schema::hasTable('lost_wax_oven_batch_item_transfers')) {
            Schema::create('lost_wax_oven_batch_item_transfers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lost_wax_tree_id');
                $table->string('barcode', 100);
                $table->unsignedBigInteger('source_batch_id');
                $table->unsignedBigInteger('destination_batch_id');
                $table->unsignedBigInteger('source_revision_id');
                $table->unsignedBigInteger('destination_revision_id')->nullable();
                $table->unsignedBigInteger('source_lcr_report_id');
                $table->unsignedBigInteger('destination_lcr_report_id')->nullable();
                $table->text('transfer_reason');
                $table->unsignedBigInteger('transferred_by');
                $table->dateTime('transferred_at');
                $table->string('transfer_status', 30)->default('COMPLETED');
                $table->string('idempotency_key', 64)->nullable()->unique('uk_lw_obit_idempotency');
                $table->timestamps();

                $table->foreign('lost_wax_tree_id', 'fk_lw_obit_tree')->references('id')->on('lost_wax_trees')->restrictOnDelete();
                $table->foreign('source_batch_id', 'fk_lw_obit_src_batch')->references('id')->on('lost_wax_oven_batches')->restrictOnDelete();
                $table->foreign('destination_batch_id', 'fk_lw_obit_dst_batch')->references('id')->on('lost_wax_oven_batches')->restrictOnDelete();
                $table->foreign('source_revision_id', 'fk_lw_obit_src_rev')->references('id')->on('lost_wax_oven_batch_revisions')->restrictOnDelete();
                $table->foreign('destination_revision_id', 'fk_lw_obit_dst_rev')->references('id')->on('lost_wax_oven_batch_revisions')->restrictOnDelete();
                $table->foreign('source_lcr_report_id', 'fk_lw_obit_src_lcr')->references('id')->on('lost_wax_layer_control_reports')->restrictOnDelete();
                $table->foreign('destination_lcr_report_id', 'fk_lw_obit_dst_lcr')->references('id')->on('lost_wax_layer_control_reports')->restrictOnDelete();
                $table->foreign('transferred_by', 'fk_lw_obit_user')->references('id')->on('users')->restrictOnDelete();

                $table->index(['source_batch_id', 'source_revision_id'], 'idx_lw_obit_src');
                $table->index(['destination_batch_id', 'destination_revision_id'], 'idx_lw_obit_dst');
                $table->index(['lost_wax_tree_id', 'transferred_at'], 'idx_lw_obit_tree_time');
            });
        }

        Schema::table('lost_wax_oven_batches', function (Blueprint $table) {
            if (! Schema::hasColumn('lost_wax_oven_batches', 'current_revision_id')) {
                $table->foreignId('current_revision_id')
                    ->nullable()
                    ->after('status')
                    ->constrained('lost_wax_oven_batch_revisions')
                    ->restrictOnDelete();
            }
            if (! Schema::hasColumn('lost_wax_oven_batches', 'current_revision_number')) {
                $table->unsignedInteger('current_revision_number')
                    ->default(0)
                    ->after('current_revision_id');
            }
            if (! Schema::hasColumn('lost_wax_oven_batches', 'draft_revision_id')) {
                $table->foreignId('draft_revision_id')
                    ->nullable()
                    ->after('current_revision_number')
                    ->constrained('lost_wax_oven_batch_revisions')
                    ->restrictOnDelete();
            }
        });

        Schema::table('lost_wax_oven_batch_items', function (Blueprint $table) {
            if (! Schema::hasColumn('lost_wax_oven_batch_items', 'revision_id')) {
                $table->foreignId('revision_id')
                    ->nullable()
                    ->after('batch_id')
                    ->constrained('lost_wax_oven_batch_revisions')
                    ->restrictOnDelete();
                $table->index(['batch_id', 'revision_id', 'category'], 'idx_lw_obi_batch_rev_cat');
            }
        });

        Schema::table('lost_wax_oven_batch_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('lost_wax_oven_batch_reports', 'revision_id')) {
                $table->foreignId('revision_id')
                    ->nullable()
                    ->after('batch_id')
                    ->constrained('lost_wax_oven_batch_revisions')
                    ->restrictOnDelete();
                $table->index(['lcr_report_id'], 'idx_lw_obr_lcr');
            }
        });
    }

    public function down(): void
    {
        Schema::table('lost_wax_oven_batch_reports', function (Blueprint $table) {
            if (Schema::hasColumn('lost_wax_oven_batch_reports', 'revision_id')) {
                $table->dropForeign(['revision_id']);
                $table->dropIndex('idx_lw_obr_lcr');
                $table->dropColumn('revision_id');
            }
        });

        Schema::table('lost_wax_oven_batch_items', function (Blueprint $table) {
            if (Schema::hasColumn('lost_wax_oven_batch_items', 'revision_id')) {
                $table->dropForeign(['revision_id']);
                $table->dropIndex('idx_lw_obi_batch_rev_cat');
                $table->dropColumn('revision_id');
            }
        });

        Schema::table('lost_wax_oven_batches', function (Blueprint $table) {
            if (Schema::hasColumn('lost_wax_oven_batches', 'draft_revision_id')) {
                $table->dropForeign(['draft_revision_id']);
                $table->dropColumn('draft_revision_id');
            }
            if (Schema::hasColumn('lost_wax_oven_batches', 'current_revision_number')) {
                $table->dropColumn('current_revision_number');
            }
            if (Schema::hasColumn('lost_wax_oven_batches', 'current_revision_id')) {
                $table->dropForeign(['current_revision_id']);
                $table->dropColumn('current_revision_id');
            }
        });

        Schema::dropIfExists('lost_wax_oven_batch_item_transfers');
        Schema::dropIfExists('lost_wax_oven_batch_tree_claims');
        Schema::dropIfExists('lost_wax_oven_batch_revisions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('fitting_legacy_stocks')) {
            Schema::create('fitting_legacy_stocks', function (Blueprint $table) {
                $table->id();
                $table->string('stock_number', 64)->unique('uk_fit_leg_stock_number');
                $table->string('basket_code', 64)->index('idx_fit_leg_basket_code');
                $table->string('active_basket_code', 64)->nullable()->unique('uk_fit_leg_active_basket');

                $table->foreignId('production_plan_id')
                    ->constrained('production_plans', 'id', 'fk_fit_leg_plan')
                    ->restrictOnDelete();
                $table->string('production_code', 255)->index('idx_fit_leg_prod_code');

                $table->string('item_code', 100)->nullable()->index('idx_fit_leg_item_code');
                $table->string('item_name', 255);
                $table->string('aisi', 64)->nullable();
                $table->string('size', 64)->nullable();
                $table->string('heat_number', 64)->index('idx_fit_leg_heat');

                $table->unsignedInteger('qty');
                $table->unsignedTinyInteger('line_number');
                $table->decimal('unit_weight', 10, 4)->nullable();

                $table->date('opname_date')->index('idx_fit_leg_opname_date');
                $table->date('actual_cast_date')->nullable();
                $table->text('notes')->nullable();

                $table->string('idempotency_key', 64)->nullable()->unique('uk_fit_leg_idempotency');
                $table->foreignId('created_by')
                    ->constrained('users', 'id', 'fk_fit_leg_creator')
                    ->restrictOnDelete();

                $table->string('status', 32)->default('ACTIVE')->index('idx_fit_leg_status');
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')
                    ->nullable()
                    ->constrained('users', 'id', 'fk_fit_leg_canceller')
                    ->nullOnDelete();
                $table->string('cancellation_reason', 255)->nullable();

                $table->timestamps();
            });
        }

        if (Schema::hasTable('fitting_items')) {
            Schema::table('fitting_items', function (Blueprint $table) {
                $table->unsignedBigInteger('fitting_transfer_id')->nullable()->change();
                $table->unsignedBigInteger('lost_wax_kitir_id')->nullable()->change();
                $table->unsignedBigInteger('lost_wax_casting_result_id')->nullable()->change();
            });

            if (! Schema::hasColumn('fitting_items', 'origin_type')) {
                Schema::table('fitting_items', function (Blueprint $table) {
                    $table->string('origin_type', 32)->default('LOST_WAX_TRANSFER')->after('id');
                    $table->index('origin_type', 'idx_fit_items_origin_type');
                });

                DB::table('fitting_items')
                    ->whereNull('origin_type')
                    ->orWhere('origin_type', '')
                    ->update(['origin_type' => 'LOST_WAX_TRANSFER']);
            }

            if (! Schema::hasColumn('fitting_items', 'legacy_stock_id')) {
                Schema::table('fitting_items', function (Blueprint $table) {
                    $table->foreignId('legacy_stock_id')
                        ->nullable()
                        ->after('lost_wax_casting_result_id')
                        ->constrained('fitting_legacy_stocks', 'id', 'fk_fit_items_legacy_stock')
                        ->restrictOnDelete();
                });
            }

            if (! Schema::hasColumn('fitting_items', 'active_legacy_stock_id')) {
                Schema::table('fitting_items', function (Blueprint $table) {
                    $table->unsignedBigInteger('active_legacy_stock_id')
                        ->nullable()
                        ->after('active_kitir_id')
                        ->unique('uk_fit_items_active_legacy_stock');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('fitting_items')) {
            if (Schema::hasColumn('fitting_items', 'active_legacy_stock_id')) {
                Schema::table('fitting_items', function (Blueprint $table) {
                    $table->dropUnique('uk_fit_items_active_legacy_stock');
                    $table->dropColumn('active_legacy_stock_id');
                });
            }

            if (Schema::hasColumn('fitting_items', 'legacy_stock_id')) {
                Schema::table('fitting_items', function (Blueprint $table) {
                    $table->dropForeign('fk_fit_items_legacy_stock');
                    $table->dropColumn('legacy_stock_id');
                });
            }

            if (Schema::hasColumn('fitting_items', 'origin_type')) {
                Schema::table('fitting_items', function (Blueprint $table) {
                    $table->dropIndex('idx_fit_items_origin_type');
                    $table->dropColumn('origin_type');
                });
            }
        }

        Schema::dropIfExists('fitting_legacy_stocks');
    }
};

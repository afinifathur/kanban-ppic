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
        if (Schema::hasTable('lost_wax_casting_result_corrections') && ! Schema::hasColumn('lost_wax_casting_result_corrections', 'batch_id')) {
            Schema::table('lost_wax_casting_result_corrections', function (Blueprint $table) {
                $table->uuid('batch_id')
                    ->nullable()
                    ->after('action')
                    ->index('idx_lw_crc_batch_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('lost_wax_casting_result_corrections') && Schema::hasColumn('lost_wax_casting_result_corrections', 'batch_id')) {
            Schema::table('lost_wax_casting_result_corrections', function (Blueprint $table) {
                $table->dropIndex('idx_lw_crc_batch_id');
                $table->dropColumn('batch_id');
            });
        }
    }
};

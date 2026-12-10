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
        if (Schema::hasTable('lost_wax_casting_results') && ! Schema::hasColumn('lost_wax_casting_results', 'idempotency_key')) {
            Schema::table('lost_wax_casting_results', function (Blueprint $table) {
                $table->string('idempotency_key', 64)
                    ->nullable()
                    ->unique('uk_lw_cr_idempotency_key')
                    ->after('status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('lost_wax_casting_results') && Schema::hasColumn('lost_wax_casting_results', 'idempotency_key')) {
            Schema::table('lost_wax_casting_results', function (Blueprint $table) {
                $table->dropUnique('uk_lw_cr_idempotency_key');
                $table->dropColumn('idempotency_key');
            });
        }
    }
};

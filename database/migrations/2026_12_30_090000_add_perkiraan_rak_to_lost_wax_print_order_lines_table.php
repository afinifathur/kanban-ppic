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
        if (! Schema::hasColumn('lost_wax_print_order_lines', 'perkiraan_rak')) {
            Schema::table('lost_wax_print_order_lines', function (Blueprint $table) {
                $table->string('perkiraan_rak', 50)->nullable()->after('isi_per_tanjek');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('lost_wax_print_order_lines', 'perkiraan_rak')) {
            Schema::table('lost_wax_print_order_lines', function (Blueprint $table) {
                $table->dropColumn('perkiraan_rak');
            });
        }
    }
};

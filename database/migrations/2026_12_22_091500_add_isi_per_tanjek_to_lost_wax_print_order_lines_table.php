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
        if (! Schema::hasColumn('lost_wax_print_order_lines', 'isi_per_tanjek')) {
            Schema::table('lost_wax_print_order_lines', function (Blueprint $table) {
                $table->unsignedInteger('isi_per_tanjek')->nullable()->after('qty_ordered');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('lost_wax_print_order_lines', 'isi_per_tanjek')) {
            Schema::table('lost_wax_print_order_lines', function (Blueprint $table) {
                $table->dropColumn('isi_per_tanjek');
            });
        }
    }
};

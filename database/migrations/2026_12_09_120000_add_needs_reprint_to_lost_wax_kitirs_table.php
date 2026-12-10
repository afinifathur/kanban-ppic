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
        if (Schema::hasTable('lost_wax_kitirs') && ! Schema::hasColumn('lost_wax_kitirs', 'needs_reprint')) {
            Schema::table('lost_wax_kitirs', function (Blueprint $table) {
                $table->boolean('needs_reprint')
                    ->default(false)
                    ->after('print_count');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('lost_wax_kitirs') && Schema::hasColumn('lost_wax_kitirs', 'needs_reprint')) {
            Schema::table('lost_wax_kitirs', function (Blueprint $table) {
                $table->dropColumn('needs_reprint');
            });
        }
    }
};

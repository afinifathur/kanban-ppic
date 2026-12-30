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
        if (! Schema::hasTable('lost_wax_print_order_line_rack_allocations')) {
            Schema::create('lost_wax_print_order_line_rack_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lost_wax_print_order_line_id')
                    ->constrained('lost_wax_print_order_lines', 'id', 'fk_lw_po_line_rack_alloc_line')
                    ->cascadeOnDelete();
                $table->string('perkiraan_rak', 50)->nullable();
                $table->unsignedInteger('qty_allocated');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lost_wax_print_order_line_rack_allocations');
    }
};

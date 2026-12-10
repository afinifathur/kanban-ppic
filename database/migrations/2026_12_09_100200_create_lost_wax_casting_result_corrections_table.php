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
        if (Schema::hasTable('lost_wax_casting_result_corrections')) {
            return;
        }

        Schema::create('lost_wax_casting_result_corrections', function (Blueprint $table) {
            $table->id();
            $table->string('action', 20)->index('idx_lw_crc_action'); // APPEND | REMOVE | TRANSFER

            $table->foreignId('lost_wax_tree_id')
                ->constrained('lost_wax_trees', 'id', 'fk_lw_crc_tree')
                ->restrictOnDelete();
            $table->string('barcode', 100)->index('idx_lw_crc_barcode');

            $table->foreignId('from_casting_result_id')
                ->nullable()
                ->constrained('lost_wax_casting_results', 'id', 'fk_lw_crc_from_result')
                ->restrictOnDelete();
            $table->foreignId('to_casting_result_id')
                ->nullable()
                ->constrained('lost_wax_casting_results', 'id', 'fk_lw_crc_to_result')
                ->restrictOnDelete();

            $table->string('production_code', 255);
            $table->unsignedInteger('quantity_pcs');
            $table->text('reason');

            $table->foreignId('corrected_by')
                ->constrained('users', 'id', 'fk_lw_crc_corrected_by')
                ->restrictOnDelete();
            $table->timestamp('corrected_at')->index('idx_lw_crc_corrected_at');

            $table->string('idempotency_key', 64)
                ->nullable()
                ->unique('uk_lw_crc_idempotency');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lost_wax_casting_result_corrections');
    }
};

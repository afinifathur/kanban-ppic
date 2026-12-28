<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add MasterDataKPI publication observability / outbox status columns to lost_wax_kitirs.
     */
    public function up(): void
    {
        if (! Schema::hasTable('lost_wax_kitirs')) {
            return;
        }

        Schema::table('lost_wax_kitirs', function (Blueprint $table) {
            if (! Schema::hasColumn('lost_wax_kitirs', 'masterdata_sync_status')) {
                $table->string('masterdata_sync_status', 20)->default('PENDING')->after('notes')->index();
            }

            if (! Schema::hasColumn('lost_wax_kitirs', 'masterdata_synced_at')) {
                $table->timestamp('masterdata_synced_at')->nullable()->after('masterdata_sync_status');
            }

            if (! Schema::hasColumn('lost_wax_kitirs', 'masterdata_last_attempt_at')) {
                $table->timestamp('masterdata_last_attempt_at')->nullable()->after('masterdata_synced_at');
            }

            if (! Schema::hasColumn('lost_wax_kitirs', 'masterdata_sync_attempts')) {
                $table->unsignedInteger('masterdata_sync_attempts')->default(0)->after('masterdata_last_attempt_at');
            }

            if (! Schema::hasColumn('lost_wax_kitirs', 'masterdata_sync_error')) {
                $table->text('masterdata_sync_error')->nullable()->after('masterdata_sync_attempts');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lost_wax_kitirs')) {
            return;
        }

        Schema::table('lost_wax_kitirs', function (Blueprint $table) {
            $columns = [
                'masterdata_sync_error',
                'masterdata_sync_attempts',
                'masterdata_last_attempt_at',
                'masterdata_synced_at',
                'masterdata_sync_status',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('lost_wax_kitirs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

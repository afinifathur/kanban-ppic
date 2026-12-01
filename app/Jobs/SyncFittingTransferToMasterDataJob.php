<?php

namespace App\Jobs;

use App\Services\Integration\MasterDataHeatNumberPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncFittingTransferToMasterDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $fittingTransferId;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     * Attempt 1 -> 60s (1 min), Attempt 2 -> 300s (5 mins), Attempt 3 -> 900s (15 mins)
     */
    public array $backoff = [60, 300, 900];

    /**
     * Create a new job instance.
     */
    public function __construct(int $fittingTransferId)
    {
        $this->fittingTransferId = $fittingTransferId;
    }

    /**
     * Execute the job.
     */
    public function handle(MasterDataHeatNumberPublisher $publisher): void
    {
        Log::info('[SyncFittingHeatNumber:JOB_START] Starting sync for Fitting Transfer ID: '.$this->fittingTransferId, [
            'fitting_transfer_id' => $this->fittingTransferId,
            'attempt' => $this->attempts(),
        ]);

        try {
            $publisher->publishFittingTransferById($this->fittingTransferId);
        } catch (Throwable $e) {
            Log::warning('[SyncFittingHeatNumber:JOB_RETRY] Sync job encountered error, will retry if attempts remain', [
                'fitting_transfer_id' => $this->fittingTransferId,
                'attempt' => $this->attempts(),
                'max_tries' => $this->tries,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure after all retries are exhausted.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('[SyncFittingHeatNumber:JOB_FAILED_FINAL] Sync job permanently failed after max retries. Manual reconciliation required via php artisan kanban:sync-fitting-heat-numbers', [
            'fitting_transfer_id' => $this->fittingTransferId,
            'error' => $exception?->getMessage(),
        ]);
    }
}

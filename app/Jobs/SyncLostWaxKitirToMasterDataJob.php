<?php

namespace App\Jobs;

use App\Services\Integration\MasterDataHeatNumberPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncLostWaxKitirToMasterDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $lostWaxKitirId;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     * Attempt 1 -> 60s (1 min), Attempt 2 -> 300s (5 mins), Attempt 3 -> 900s (15 mins)
     */
    public array $backoff = [60, 300, 900];

    public function __construct(int $lostWaxKitirId)
    {
        $this->lostWaxKitirId = $lostWaxKitirId;
    }

    /**
     * Prevent concurrent execution for the same LostWaxKitir ID while preserving queue retries.
     * Lock is automatically released after handle() completes or throws.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping((string) $this->lostWaxKitirId))
                ->releaseAfter(15)
                ->expireAfter(120),
        ];
    }

    public function handle(MasterDataHeatNumberPublisher $publisher): void
    {
        Log::info('[SyncLostWaxKitir:JOB_START] Starting sync for LostWaxKitir ID: '.$this->lostWaxKitirId, [
            'lost_wax_kitir_id' => $this->lostWaxKitirId,
            'attempt' => $this->attempts(),
        ]);

        try {
            $publisher->publishLostWaxKitirById($this->lostWaxKitirId);
        } catch (Throwable $e) {
            Log::warning('[SyncLostWaxKitir:JOB_RETRY] Sync job encountered error, will retry if attempts remain', [
                'lost_wax_kitir_id' => $this->lostWaxKitirId,
                'attempt' => $this->attempts(),
                'max_tries' => $this->tries,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('[SyncLostWaxKitir:JOB_FAILED_FINAL] Sync job permanently failed after max retries. Manual reconciliation required via php artisan kanban:sync-lost-wax-kitirs', [
            'lost_wax_kitir_id' => $this->lostWaxKitirId,
            'error' => $exception?->getMessage(),
        ]);
    }
}

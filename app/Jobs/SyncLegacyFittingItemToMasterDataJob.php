<?php

namespace App\Jobs;

use App\Models\FittingItem;
use App\Services\Integration\MasterDataHeatNumberPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncLegacyFittingItemToMasterDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $fittingItemId;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(int $fittingItemId)
    {
        $this->fittingItemId = $fittingItemId;
    }

    public function handle(MasterDataHeatNumberPublisher $publisher): void
    {
        $item = FittingItem::with(['allocations.productionPlan', 'productionPlan', 'lostWaxKitir', 'transfer'])
            ->find($this->fittingItemId);

        if (! $item) {
            return;
        }

        try {
            $publisher->publishFittingItem($item);
        } catch (Throwable $e) {
            Log::warning('[SyncLegacyFittingItem:FAILED] Failed to publish legacy FittingItem to MasterData KPI; local registration unaffected.', [
                'fitting_item_id' => $this->fittingItemId,
                'traveler_number' => $item->traveler_number,
                'error' => $e->getMessage(),
            ]);

            if (! app()->runningUnitTests() && config('queue.default') !== 'sync') {
                throw $e;
            }
        }
    }
}

<?php

namespace App\Services\Integration;

use App\Helpers\FormatHelper;
use App\Models\FittingItem;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\SandCastingCastingResult;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MasterDataHeatNumberPublisher
{
    protected string $connectionName;

    protected string $tableName;

    public function __construct(?string $connectionName = null, string $tableName = 'md_heat_numbers')
    {
        $this->connectionName = $connectionName ?? 'masterdata_kpi';
        $this->tableName = $tableName;
    }

    /**
     * Publish a single SandCastingCastingResult (Heat) to Master Data KPI.
     *
     * @return array{'success': bool, 'synced_count': int, 'skipped_count': int, 'errors': array, 'payloads': array}
     *
     * @throws Throwable
     */
    public function publishCastingResult(SandCastingCastingResult $result): array
    {
        $payloads = $this->buildPayloadsFromCastingResult($result);

        if (empty($payloads)) {
            Log::info('[SyncHeatNumber:SKIPPED] No valid items to sync for Heat: '.$result->heat_number, [
                'casting_result_id' => $result->id,
                'heat_number' => $result->heat_number,
            ]);

            return [
                'success' => true,
                'synced_count' => 0,
                'skipped_count' => 0,
                'errors' => [],
                'payloads' => [],
            ];
        }

        return $this->publishPayloads($payloads);
    }

    /**
     * Publish by Casting Result ID.
     *
     * @return array{'success': bool, 'synced_count': int, 'skipped_count': int, 'errors': array, 'payloads': array}
     *
     * @throws Throwable
     */
    public function publishCastingResultById(int $resultId): array
    {
        $result = SandCastingCastingResult::with([
            'lines.productionPlan',
            'lines.castingOrderLine.productionPlan',
        ])->find($resultId);

        if (! $result) {
            Log::warning('[SyncHeatNumber:NOT_FOUND] Casting result not found for ID: '.$resultId);

            return [
                'success' => false,
                'synced_count' => 0,
                'skipped_count' => 0,
                'errors' => ["Casting result ID {$resultId} not found"],
                'payloads' => [],
            ];
        }

        return $this->publishCastingResult($result);
    }

    /**
     * Build target payload rows per Casting Result Line (Traveler).
     *
     * Each CastingResultLine represents a physical Traveler (Kitir) with a unique traveler_number.
     * Multiple lines within the same Heat may share the same item_code (e.g. split Kitirs),
     * and each line is published as a distinct physical record.
     */
    public function buildPayloadsFromCastingResult(SandCastingCastingResult $result): array
    {
        if (! $result->relationLoaded('lines')) {
            $result->load([
                'lines.productionPlan',
                'lines.castingOrderLine.productionPlan',
            ]);
        }

        $heatNumber = trim((string) $result->heat_number);
        $castDate = $result->cast_date ? Carbon::parse($result->cast_date)->format('Y-m-d') : null;

        $payloads = [];

        foreach ($result->lines as $line) {
            $plan = $line->productionPlan ?? $line->castingOrderLine?->productionPlan;
            $orderLine = $line->castingOrderLine;

            $itemCode = trim((string) ($plan?->item_code ?? ''));
            if ($itemCode === '') {
                Log::warning('[SyncHeatNumber:MISSING_ITEM_CODE] Line has no item_code, skipping line', [
                    'casting_result_line_id' => $line->id,
                    'heat_number' => $heatNumber,
                ]);

                continue;
            }

            $lineVal = $plan?->line_number;
            $formattedLine = null;
            if ($lineVal !== null && $lineVal !== '') {
                $strLine = (string) $lineVal;
                $formattedLine = str_starts_with(strtoupper($strLine), 'LINE') ? $strLine : 'LINE '.$strLine;
            }

            $travelerNumber = trim((string) ($line->traveler_number ?? ''));

            $payloads[] = [
                'traveler_number' => $travelerNumber !== '' ? $travelerNumber : null,
                'heat_number' => $heatNumber,
                'item_code' => $itemCode,
                'kode_produksi' => $plan?->code ?? $orderLine?->code ?? null,
                'heat_date' => $castDate,
                'item_name' => $plan?->item_name ?? $orderLine?->item_name ?? null,
                'size' => $plan?->size ?? $orderLine?->size ?? null,
                'customer' => $plan?->customer ?? $orderLine?->customer ?? null,
                'line' => $formattedLine,
                'cor_qty' => (int) $line->qty_good,
                'status' => 'active',
            ];
        }

        return $payloads;
    }

    /**
     * Publish all ACTIVE PFKTR items from a FittingTransfer batch to Master Data KPI.
     *
     * @return array{'success': bool, 'synced_count': int, 'skipped_count': int, 'errors': array, 'payloads': array}
     *
     * @throws Throwable
     */
    public function publishFittingTransfer(FittingTransfer $transfer): array
    {
        $payloads = $this->buildPayloadsFromFittingTransfer($transfer);

        if (empty($payloads)) {
            Log::info('[SyncFittingHeatNumber:SKIPPED] No active PFKTR items to sync for Transfer: '.$transfer->transfer_number, [
                'fitting_transfer_id' => $transfer->id,
                'transfer_number' => $transfer->transfer_number,
            ]);

            return [
                'success' => true,
                'synced_count' => 0,
                'skipped_count' => 0,
                'errors' => [],
                'payloads' => [],
            ];
        }

        return $this->publishPayloads($payloads);
    }

    /**
     * Publish by FittingTransfer ID.
     *
     * @return array{'success': bool, 'synced_count': int, 'skipped_count': int, 'errors': array, 'payloads': array}
     *
     * @throws Throwable
     */
    public function publishFittingTransferById(int $transferId): array
    {
        $transfer = FittingTransfer::with([
            'items.allocations.productionPlan',
            'items.productionPlan',
            'items.lostWaxKitir',
        ])->find($transferId);

        if (! $transfer) {
            Log::warning('[SyncFittingHeatNumber:NOT_FOUND] Fitting transfer not found for ID: '.$transferId);

            return [
                'success' => false,
                'synced_count' => 0,
                'skipped_count' => 0,
                'errors' => ["Fitting transfer ID {$transferId} not found"],
                'payloads' => [],
            ];
        }

        return $this->publishFittingTransfer($transfer);
    }

    /**
     * Publish a single ACTIVE FittingItem (PFKTR) to Master Data KPI.
     *
     * @return array{'success': bool, 'synced_count': int, 'skipped_count': int, 'errors': array, 'payloads': array}
     *
     * @throws Throwable
     */
    public function publishFittingItem(FittingItem $item): array
    {
        if (! $item->relationLoaded('allocations')) {
            $item->load(['allocations.productionPlan', 'productionPlan', 'lostWaxKitir', 'transfer']);
        }

        $payload = $this->buildPayloadFromFittingItem($item);

        if ($payload === null) {
            return [
                'success' => true,
                'synced_count' => 0,
                'skipped_count' => 1,
                'errors' => [],
                'payloads' => [],
            ];
        }

        return $this->publishPayloads([$payload]);
    }

    /**
     * Publish a single LostWaxKitir (PFKTR) by ID to Master Data KPI.
     *
     * @throws Throwable
     */
    public function publishLostWaxKitirById(int $kitirId): array
    {
        $kitir = LostWaxKitir::with([
            'castingResult.activeTrees.tree.allocations.printOrderLine.productionPlan',
            'castingResult.activeTrees.tree.printOrderLine.productionPlan',
            'activeFittingItem',
        ])->find($kitirId);

        if (! $kitir) {
            Log::warning('[SyncLostWaxKitir:NOT_FOUND] LostWaxKitir not found for ID: '.$kitirId);

            return [
                'success' => false,
                'synced_count' => 0,
                'skipped_count' => 0,
                'deferred' => false,
                'errors' => ["LostWaxKitir ID {$kitirId} not found"],
                'payloads' => [],
            ];
        }

        return $this->publishLostWaxKitir($kitir);
    }

    /**
     * Publish a single LostWaxKitir (PFKTR) to Master Data KPI with DEFERRED/SYNCED/FAILED tracking.
     *
     * @throws Throwable
     */
    public function publishLostWaxKitir(LostWaxKitir $kitir): array
    {
        $attemptStartedAt = now();
        $built = $this->buildPayloadFromLostWaxKitir($kitir);

        if ($built['deferred_reason'] !== null) {
            DB::transaction(function () use ($kitir, $built, $attemptStartedAt): void {
                $fresh = LostWaxKitir::where('id', $kitir->id)->lockForUpdate()->first();
                if (! $fresh) {
                    return;
                }

                // Never overwrite SYNCED achieved by a newer/concurrent job
                if (
                    $fresh->masterdata_sync_status === LostWaxKitir::SYNC_STATUS_SYNCED
                    && $fresh->masterdata_synced_at
                    && $fresh->masterdata_synced_at->greaterThanOrEqualTo($attemptStartedAt)
                ) {
                    return;
                }

                LostWaxKitir::where('id', $kitir->id)->update([
                    'masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_DEFERRED,
                    'masterdata_last_attempt_at' => $attemptStartedAt,
                    'masterdata_sync_attempts' => DB::raw('COALESCE(masterdata_sync_attempts, 0) + 1'),
                    'masterdata_sync_error' => $built['deferred_reason'],
                ]);
            });

            $kitir->refresh();

            Log::warning('[SyncLostWaxKitir:DEFERRED] Publication deferred due to incomplete data', [
                'lost_wax_kitir_id' => $kitir->id,
                'traveler_number' => $kitir->traveler_number,
                'reason' => $built['deferred_reason'],
            ]);

            return [
                'success' => true,
                'synced_count' => 0,
                'skipped_count' => 1,
                'deferred' => true,
                'errors' => [],
                'payloads' => [],
            ];
        }

        try {
            $result = $this->publishPayloads([$built['payload']]);
            $syncedAt = now();

            DB::transaction(function () use ($kitir, $syncedAt): void {
                LostWaxKitir::where('id', $kitir->id)->lockForUpdate()->first();

                LostWaxKitir::where('id', $kitir->id)->update([
                    'masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_SYNCED,
                    'masterdata_synced_at' => $syncedAt,
                    'masterdata_last_attempt_at' => $syncedAt,
                    'masterdata_sync_attempts' => DB::raw('COALESCE(masterdata_sync_attempts, 0) + 1'),
                    'masterdata_sync_error' => null,
                ]);
            });

            $kitir->refresh();
            $result['deferred'] = false;

            return $result;
        } catch (Throwable $e) {
            $failedAt = now();

            DB::transaction(function () use ($kitir, $e, $failedAt): void {
                $fresh = LostWaxKitir::where('id', $kitir->id)->lockForUpdate()->first();
                if (! $fresh) {
                    return;
                }

                // Protect SYNCED status achieved by another concurrent/newer job from being overwritten
                if ($fresh->masterdata_sync_status === LostWaxKitir::SYNC_STATUS_SYNCED) {
                    LostWaxKitir::where('id', $kitir->id)->update([
                        'masterdata_last_attempt_at' => $failedAt,
                        'masterdata_sync_attempts' => DB::raw('COALESCE(masterdata_sync_attempts, 0) + 1'),
                    ]);

                    return;
                }

                LostWaxKitir::where('id', $kitir->id)->update([
                    'masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_FAILED,
                    'masterdata_last_attempt_at' => $failedAt,
                    'masterdata_sync_attempts' => DB::raw('COALESCE(masterdata_sync_attempts, 0) + 1'),
                    'masterdata_sync_error' => mb_substr($e->getMessage(), 0, 1000),
                ]);
            });

            $kitir->refresh();

            throw $e;
        }
    }

    /**
     * Build md_heat_numbers payload from LostWaxKitir + LostWaxCastingResult.
     *
     * @return array{payload: array<string, mixed>|null, deferred_reason: string|null}
     */
    public function buildPayloadFromLostWaxKitir(LostWaxKitir $kitir): array
    {
        $kitir->loadMissing([
            'castingResult.activeTrees.tree.allocations.printOrderLine.productionPlan',
            'castingResult.activeTrees.tree.printOrderLine.productionPlan',
            'activeFittingItem',
        ]);

        $travelerNumber = strtoupper(trim((string) ($kitir->traveler_number ?? '')));
        if ($travelerNumber === '' || ! str_starts_with($travelerNumber, 'PFKTR') || mb_strlen($travelerNumber) > 60) {
            return [
                'payload' => null,
                'deferred_reason' => 'traveler_number PFKTR tidak valid atau kosong',
            ];
        }

        $header = $kitir->castingResult;
        if (! $header) {
            return [
                'payload' => null,
                'deferred_reason' => 'LostWaxCastingResult tidak ditemukan',
            ];
        }

        $rawHeatNumber = trim((string) ($header->heat_number ?? ''));
        if ($rawHeatNumber === '') {
            return [
                'payload' => null,
                'deferred_reason' => 'heat_number belum tersedia pada hasil cor Lost Wax',
            ];
        }
        $heatNumber = mb_substr($rawHeatNumber, 0, 50);

        $targetCode = trim((string) $kitir->production_code);
        $matchingTrees = $header->activeTrees->filter(
            fn (LostWaxCastingResultTree $t) => trim((string) $t->production_code) === $targetCode
        );

        $itemName = $this->normalizeText($kitir->getRawOriginal('item_name') ?? $kitir->item_name);
        if ($itemName === null && $matchingTrees->isNotEmpty()) {
            $names = FormatHelper::deduplicateList($matchingTrees->pluck('item_name'));
            if (! empty($names)) {
                $itemName = implode(', ', $names);
            }
        }
        if ($itemName === null) {
            return [
                'payload' => null,
                'deferred_reason' => 'item_name belum tersedia pada kitir Lost Wax',
            ];
        }
        $itemName = $this->truncateDescriptive($itemName, 200);

        $customer = $this->normalizeText($kitir->getRawOriginal('customer') ?? $kitir->customer);
        if ($customer === null && $matchingTrees->isNotEmpty()) {
            $customers = FormatHelper::deduplicateList($matchingTrees->pluck('customer'));
            if (! empty($customers)) {
                $customer = implode(', ', $customers);
            }
        }
        $customer = $customer !== null ? $this->truncateDescriptive($customer, 50) : null;

        $kodeProduksi = null;
        if ($targetCode !== '' && $targetCode !== '-') {
            $codes = FormatHelper::deduplicateList(explode(',', $targetCode));
            if (count($codes) === 1) {
                $kodeProduksi = mb_substr($codes[0], 0, 50);
            } elseif (count($codes) > 1) {
                $joined = implode(', ', $codes);
                if (mb_strlen($joined) <= 50) {
                    $kodeProduksi = $joined;
                } else {
                    $suffix = ' (+'.(count($codes) - 1).' SPK)';
                    $maxPrimary = max(1, 50 - mb_strlen($suffix));
                    $kodeProduksi = rtrim(mb_substr($codes[0], 0, $maxPrimary)).$suffix;
                }
            }
        }

        // Resolve optional item_code & size from linked tree -> allocations/printOrderLine -> productionPlan
        $uniqueItemCodes = [];
        $uniqueSizes = [];
        foreach ($matchingTrees as $resTree) {
            $plans = collect();
            $treeModel = $resTree->tree;
            if ($treeModel) {
                if ($treeModel->allocations->isNotEmpty()) {
                    foreach ($treeModel->allocations as $alloc) {
                        if ($alloc->printOrderLine?->productionPlan) {
                            $plans->push($alloc->printOrderLine->productionPlan);
                        }
                    }
                } elseif ($treeModel->printOrderLine?->productionPlan) {
                    $plans->push($treeModel->printOrderLine->productionPlan);
                }
            }

            foreach ($plans as $plan) {
                $c = $this->normalizeItemCode($plan->item_code);
                if ($c !== null) {
                    $uniqueItemCodes[strtolower($c)] = $c;
                }
                $s = $this->normalizeText($plan->size);
                if ($s !== null) {
                    $uniqueSizes[strtolower($s)] = $s;
                }
            }
        }
        $itemCode = (count($uniqueItemCodes) === 1 && mb_strlen(array_values($uniqueItemCodes)[0]) <= 50)
            ? array_values($uniqueItemCodes)[0]
            : null;
        $size = (count($uniqueSizes) === 1 && mb_strlen(array_values($uniqueSizes)[0]) <= 20)
            ? array_values($uniqueSizes)[0]
            : null;

        $heatDate = $header->cast_date ? Carbon::parse($header->cast_date)->format('Y-m-d') : null;
        $status = strtoupper(trim((string) $header->status)) === 'CANCELLED' ? 'inactive' : 'active';

        // Preserve Fitting operational line if already transferred
        $activeFitting = $kitir->activeFittingItem;
        $line = ($activeFitting && $activeFitting->line_number !== null && $activeFitting->line_number !== '')
            ? 'LINE '.trim((string) $activeFitting->line_number)
            : null;

        return [
            'payload' => [
                'traveler_number' => $travelerNumber,
                'heat_number' => $heatNumber,
                'item_code' => $itemCode,
                'kode_produksi' => $kodeProduksi,
                'heat_date' => $heatDate,
                'item_name' => $itemName,
                'size' => $size,
                'customer' => $customer,
                'line' => $line,
                'cor_qty' => (int) $kitir->quantity_pcs,
                'status' => $status,
            ],
            'deferred_reason' => null,
        ];
    }

    /**
     * Build target payload rows for all ACTIVE FittingItem records in a FittingTransfer.
     * Cancelled items are ignored (never published as CANCELLED/inactive and never delete existing rows).
     */
    public function buildPayloadsFromFittingTransfer(FittingTransfer $transfer): array
    {
        if (! $transfer->relationLoaded('items')) {
            $transfer->load([
                'items.allocations.productionPlan',
                'items.productionPlan',
                'items.lostWaxKitir',
            ]);
        }

        $payloads = [];
        $sortedItems = $transfer->items->sortBy('id')->values();

        foreach ($sortedItems as $item) {
            $payload = $this->buildPayloadFromFittingItem($item, $transfer);
            if ($payload !== null) {
                $payloads[] = $payload;
            }
        }

        return $payloads;
    }

    /**
     * Build a single md_heat_numbers payload from an ACTIVE FittingItem (1 PFKTR = 1 Master Data row).
     *
     * @return array<string, mixed>|null
     */
    public function buildPayloadFromFittingItem(FittingItem $item, ?FittingTransfer $transfer = null): ?array
    {
        // Ignore non-active (e.g. CANCELLED) items completely per synchronization contract
        if ($item->status !== FittingItem::STATUS_ACTIVE) {
            return null;
        }

        if (! $item->relationLoaded('allocations')) {
            $item->load(['allocations.productionPlan', 'productionPlan', 'lostWaxKitir', 'transfer']);
        } else {
            $item->allocations->loadMissing('productionPlan');
        }

        $travelerNumber = strtoupper(trim((string) ($item->traveler_number ?? '')));
        if ($travelerNumber === '' || ! str_starts_with($travelerNumber, 'PFKTR') || mb_strlen($travelerNumber) > 60) {
            Log::warning('[SyncFittingHeatNumber:INVALID_TRAVELER] Skipping FittingItem with invalid PFKTR traveler_number', [
                'fitting_item_id' => $item->id,
                'traveler_number' => $item->traveler_number,
            ]);

            return null;
        }

        $rawHeatNumber = trim((string) ($item->heat_number ?? ''));
        if ($rawHeatNumber === '') {
            Log::warning('[SyncFittingHeatNumber:MISSING_HEAT_NUMBER] Skipping FittingItem with empty heat_number', [
                'fitting_item_id' => $item->id,
                'traveler_number' => $travelerNumber,
            ]);

            return null;
        }
        $heatNumber = mb_substr($rawHeatNumber, 0, 50);

        $itemName = $this->resolveFittingItemName($item);
        if ($itemName === null) {
            Log::warning('[SyncFittingHeatNumber:MISSING_ITEM_NAME] Skipping FittingItem with empty item_name', [
                'fitting_item_id' => $item->id,
                'traveler_number' => $travelerNumber,
            ]);

            return null;
        }

        $castSource = $item->cast_date
            ?? ($transfer?->transfer_date ?? ($item->relationLoaded('transfer') ? $item->transfer?->transfer_date : null));
        $heatDate = $castSource ? Carbon::parse($castSource)->format('Y-m-d') : null;

        return [
            'traveler_number' => $travelerNumber,
            'heat_number' => $heatNumber,
            'item_code' => $this->resolveFittingItemCode($item),
            'kode_produksi' => $this->resolveFittingKodeProduksi($item),
            'heat_date' => $heatDate,
            'item_name' => $itemName,
            'size' => $this->resolveFittingSize($item),
            'customer' => $this->resolveFittingCustomer($item),
            'line' => null,
            'cor_qty' => (int) $item->qty_transferred,
            'status' => 'active',
        ];
    }

    /**
     * Resolve Fitting item_name (VARCHAR(200)), preserving full product nomenclature without category filtering.
     */
    protected function resolveFittingItemName(FittingItem $item): ?string
    {
        $candidates = [
            $item->item_name,
            $item->relationLoaded('lostWaxKitir') ? $item->lostWaxKitir?->item_name : null,
            $item->relationLoaded('productionPlan') ? $item->productionPlan?->item_name : null,
        ];

        foreach ($candidates as $candidate) {
            $clean = $this->normalizeText($candidate);
            if ($clean !== null) {
                return $this->truncateDescriptive($clean, 200);
            }
        }

        if ($item->allocations->isNotEmpty()) {
            $allocNames = FormatHelper::deduplicateList($item->allocations->pluck('item_name'));
            if (! empty($allocNames)) {
                return $this->truncateDescriptive(implode(', ', $allocNames), 200);
            }
        }

        return null;
    }

    /**
     * Resolve Fitting item_code (VARCHAR(50) NULL).
     * Returns exact code if a single valid non-conflicting code exists (<= 50 chars); otherwise NULL.
     * Never invents or truncates an item_code.
     */
    protected function resolveFittingItemCode(FittingItem $item): ?string
    {
        if ($item->allocations->isNotEmpty()) {
            $uniqueCodes = [];
            $uniqueNames = [];
            $hasNullCode = false;

            foreach ($item->allocations as $alloc) {
                $rawCode = $alloc->item_code ?? $alloc->productionPlan?->item_code;
                $cleanCode = $this->normalizeItemCode($rawCode);

                if ($cleanCode === null) {
                    $hasNullCode = true;
                } else {
                    $key = strtolower($cleanCode);
                    if (! isset($uniqueCodes[$key])) {
                        $uniqueCodes[$key] = $cleanCode;
                    }
                }

                $cleanAllocName = $this->normalizeText($alloc->item_name ?? $alloc->productionPlan?->item_name);
                if ($cleanAllocName !== null) {
                    $uniqueNames[strtolower($cleanAllocName)] = true;
                }
            }

            if (count($uniqueCodes) !== 1) {
                return null;
            }

            // If some allocation lacks an item_code and allocations represent distinct item names, treat as conflict
            if ($hasNullCode && count($uniqueNames) > 1) {
                return null;
            }

            $singleCode = array_values($uniqueCodes)[0];

            return mb_strlen($singleCode) <= 50 ? $singleCode : null;
        }

        // Fallback when no allocation rows exist: inspect item_code / productionPlan->item_code
        $rawFallback = $item->item_code ?? ($item->relationLoaded('productionPlan') ? $item->productionPlan?->item_code : null);
        $cleanFallback = $this->normalizeText($rawFallback);
        if ($cleanFallback === null) {
            return null;
        }

        $parts = FormatHelper::deduplicateList(explode(',', $cleanFallback));
        $uniqueParts = [];
        foreach ($parts as $part) {
            $normalizedPart = $this->normalizeItemCode($part);
            if ($normalizedPart !== null) {
                $uniqueParts[strtolower($normalizedPart)] = $normalizedPart;
            }
        }

        if (count($uniqueParts) !== 1) {
            return null;
        }

        $resolved = array_values($uniqueParts)[0];

        return mb_strlen($resolved) <= 50 ? $resolved : null;
    }

    /**
     * Normalize Fitting item_code, converting empty strings and operational placeholders ('-', 'X', 'XX') to null.
     */
    protected function normalizeItemCode(?string $value): ?string
    {
        $clean = $this->normalizeText($value);
        if ($clean === null) {
            return null;
        }

        $upper = strtoupper($clean);
        if (in_array($upper, ['-', 'X', 'XX'], true)) {
            return null;
        }

        return $clean;
    }

    /**
     * Resolve Fitting size (VARCHAR(20) NULL) from ProductionPlan allocations.
     * Returns single consistent size (<= 20 chars); if empty, conflicting across SPKs, or > 20 chars, returns NULL.
     */
    protected function resolveFittingSize(FittingItem $item): ?string
    {
        if ($item->allocations->isNotEmpty()) {
            $uniqueSizes = [];
            $uniqueNames = [];
            $hasNullSize = false;

            foreach ($item->allocations as $alloc) {
                $cleanSize = $this->normalizeText($alloc->productionPlan?->size);
                if ($cleanSize === null) {
                    $hasNullSize = true;
                } else {
                    $key = strtolower($cleanSize);
                    if (! isset($uniqueSizes[$key])) {
                        $uniqueSizes[$key] = $cleanSize;
                    }
                }

                $cleanAllocName = $this->normalizeText($alloc->item_name ?? $alloc->productionPlan?->item_name);
                if ($cleanAllocName !== null) {
                    $uniqueNames[strtolower($cleanAllocName)] = true;
                }
            }

            if (count($uniqueSizes) !== 1) {
                return null;
            }

            if ($hasNullSize && count($uniqueNames) > 1) {
                return null;
            }

            $singleSize = array_values($uniqueSizes)[0];

            return mb_strlen($singleSize) <= 20 ? $singleSize : null;
        }

        $fallbackSize = $this->normalizeText($item->productionPlan?->size);
        if ($fallbackSize === null || mb_strlen($fallbackSize) > 20) {
            return null;
        }

        return $fallbackSize;
    }

    /**
     * Resolve Fitting customer (VARCHAR(50) NULL) deterministically.
     */
    protected function resolveFittingCustomer(FittingItem $item): ?string
    {
        if ($item->allocations->isNotEmpty()) {
            $orderedAllocs = $this->sortFittingAllocationsDeterministically($item);
            $customers = FormatHelper::deduplicateList($orderedAllocs->pluck('customer'));
            if (! empty($customers)) {
                $joined = implode(', ', $customers);
                if (mb_strlen($joined) <= 50) {
                    return $joined;
                }

                if (count($customers) > 1) {
                    $extra = count($customers) - 1;
                    $suffix = " (+{$extra})";
                    $maxFirst = max(1, 50 - mb_strlen($suffix));

                    return rtrim(mb_substr($customers[0], 0, $maxFirst)).$suffix;
                }

                return $this->truncateDescriptive($customers[0], 50);
            }
        }

        $fallbackCustomer = $this->normalizeText(
            $item->customer ?? ($item->relationLoaded('lostWaxKitir') ? $item->lostWaxKitir?->customer : null)
        );

        return $fallbackCustomer !== null ? $this->truncateDescriptive($fallbackCustomer, 50) : null;
    }

    /**
     * Resolve Fitting kode_produksi (VARCHAR(50) NULL) deterministically across single/multi-SPK allocations.
     */
    protected function resolveFittingKodeProduksi(FittingItem $item): ?string
    {
        $codes = [];

        if ($item->allocations->isNotEmpty()) {
            $orderedAllocs = $this->sortFittingAllocationsDeterministically($item);
            $codes = FormatHelper::deduplicateList($orderedAllocs->pluck('production_code'));
        }

        if (empty($codes)) {
            $rawProdCode = $this->normalizeText($item->production_code);
            if ($rawProdCode !== null) {
                $codes = FormatHelper::deduplicateList(explode(',', $rawProdCode));
            }
        }

        if (empty($codes)) {
            return null;
        }

        if (count($codes) === 1) {
            return mb_substr($codes[0], 0, 50);
        }

        $joined = implode(', ', $codes);
        if (mb_strlen($joined) <= 50) {
            return $joined;
        }

        $extra = count($codes) - 1;
        $suffix = " (+{$extra} SPK)";
        $maxPrimary = max(1, 50 - mb_strlen($suffix));

        return rtrim(mb_substr($codes[0], 0, $maxPrimary)).$suffix;
    }

    /**
     * Deterministically sort FittingItem allocations by qty DESC, production_code ASC, id ASC.
     */
    protected function sortFittingAllocationsDeterministically(FittingItem $item)
    {
        return $item->allocations->sort(function ($a, $b) {
            $qtyCmp = ((int) $b->allocated_qty_transferred) <=> ((int) $a->allocated_qty_transferred);
            if ($qtyCmp !== 0) {
                return $qtyCmp;
            }

            $codeCmp = strcmp(trim((string) $a->production_code), trim((string) $b->production_code));
            if ($codeCmp !== 0) {
                return $codeCmp;
            }

            return ((int) $a->id) <=> ((int) $b->id);
        })->values();
    }

    /**
     * Normalize a string field: trim, collapse internal whitespace, and convert empty / '-' to null.
     */
    protected function normalizeText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        return preg_replace('/\s+/', ' ', $trimmed);
    }

    /**
     * Safely truncate descriptive strings (item_name, customer) to exact column bounds.
     */
    protected function truncateDescriptive(string $value, int $maxLength): string
    {
        if (mb_strlen($value) <= $maxLength) {
            return $value;
        }

        if ($maxLength <= 3) {
            return mb_substr($value, 0, $maxLength);
        }

        return rtrim(mb_substr($value, 0, $maxLength - 3)).'...';
    }

    /**
     * Idempotently publish an array of payloads into masterdata_kpi.md_heat_numbers.
     *
     * @return array{'success': bool, 'synced_count': int, 'skipped_count': int, 'errors': array, 'payloads': array}
     *
     * @throws Throwable
     */
    public function publishPayloads(array $payloads): array
    {
        $syncedCount = 0;
        $errors = [];

        foreach ($payloads as $payload) {
            $startTime = microtime(true);
            $heatNumber = trim((string) ($payload['heat_number'] ?? ''));
            $rawItemCode = $payload['item_code'] ?? null;
            $itemCode = ($rawItemCode !== null && trim((string) $rawItemCode) !== '')
                ? trim((string) $rawItemCode)
                : null;
            $rawTraveler = $payload['traveler_number'] ?? null;
            $travelerNumber = ($rawTraveler !== null && trim((string) $rawTraveler) !== '')
                ? trim((string) $rawTraveler)
                : null;

            $isPfktr = $travelerNumber !== null && str_starts_with(strtoupper($travelerNumber), 'PFKTR');

            if ($isPfktr) {
                $rawItemName = $payload['item_name'] ?? null;
                $itemNameCheck = ($rawItemName !== null && trim((string) $rawItemName) !== '')
                    ? trim((string) $rawItemName)
                    : null;

                if ($heatNumber === '' || $itemNameCheck === null || mb_strlen($travelerNumber) > 60) {
                    $errors[] = 'Invalid PFKTR payload: traveler_number (<=60), heat_number, and item_name are required.';

                    continue;
                }
            } elseif ($heatNumber === '' || $itemCode === null) {
                $errors[] = 'Invalid payload: heat_number and item_code are required.';

                continue;
            }

            // Primary match by traveler_number if available; fallback to (heat_number, item_code, traveler_number=null) for historical rows
            if (! empty($travelerNumber)) {
                $match = [
                    'traveler_number' => $travelerNumber,
                ];
            } else {
                $match = [
                    'heat_number' => $heatNumber,
                    'item_code' => $itemCode,
                    'traveler_number' => null,
                ];
            }

            $now = now();
            $values = [
                'traveler_number' => $travelerNumber,
                'heat_number' => $heatNumber,
                'item_code' => $itemCode,
                'kode_produksi' => $payload['kode_produksi'] ?? null,
                'heat_date' => $payload['heat_date'] ?? null,
                'item_name' => $payload['item_name'] ?? null,
                'size' => $payload['size'] ?? null,
                'customer' => $payload['customer'] ?? null,
                'line' => $payload['line'] ?? null,
                'cor_qty' => (int) ($payload['cor_qty'] ?? 0),
                'status' => $payload['status'] ?? 'active',
                'updated_at' => $now,
            ];

            try {
                DB::connection($this->connectionName)
                    ->table($this->tableName)
                    ->updateOrInsert(
                        $match,
                        fn (bool $exists) => $exists ? $values : array_merge($values, ['created_at' => $now])
                    );

                $elapsedMs = round((microtime(true) - $startTime) * 1000, 2);
                $syncedCount++;

                Log::info('[SyncHeatNumber:SUCCESS]', [
                    'traveler_number' => $travelerNumber,
                    'heat_number' => $heatNumber,
                    'item_code' => $itemCode,
                    'cor_qty' => $values['cor_qty'],
                    'elapsed_ms' => $elapsedMs,
                ]);
            } catch (Throwable $e) {
                $isConnectionError = $this->isConnectionException($e);

                if ($isConnectionError) {
                    Log::warning('[SyncHeatNumber:OFFLINE] Master Data KPI connection failed: '.$e->getMessage(), [
                        'traveler_number' => $travelerNumber,
                        'heat_number' => $heatNumber,
                        'item_code' => $itemCode,
                        'connection' => $this->connectionName,
                    ]);
                } else {
                    Log::error('[SyncHeatNumber:FAILED] Failed to sync heat number: '.$e->getMessage(), [
                        'traveler_number' => $travelerNumber,
                        'heat_number' => $heatNumber,
                        'item_code' => $itemCode,
                        'exception' => get_class($e),
                    ]);
                }

                $errors[] = "Failed ({$travelerNumber} / {$heatNumber}, {$itemCode}): ".$e->getMessage();
                throw $e;
            }
        }

        return [
            'success' => count($errors) === 0,
            'synced_count' => $syncedCount,
            'skipped_count' => count($payloads) - $syncedCount - count($errors),
            'errors' => $errors,
            'payloads' => $payloads,
        ];
    }

    /**
     * Check if exception is related to database connection failure.
     */
    protected function isConnectionException(Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'connection')
            || str_contains($msg, 'could not connect')
            || str_contains($msg, 'refused')
            || str_contains($msg, 'host')
            || str_contains($msg, 'timeout')
            || str_contains($msg, 'access denied');
    }
}

<?php

namespace App\Services\LostWax;

use App\Jobs\SyncLostWaxKitirToMasterDataJob;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultCorrection;
use App\Models\LostWaxCastingResultLegacyMapping;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\LostWaxTree;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LostWaxCastingResultService
{
    public const PERMISSION_CORRECT_CASTING_RESULT = 'correct_lost_wax_casting_results';

    public function __construct(
        private readonly ReadyForCastingService $readyForCastingService
    ) {}

    /**
     * Get the queue of Traveler Cards eligible for casting input.
     * Delegates to ReadyForCastingService to ensure 100% domain consistency.
     *
     * @return array{items: \Illuminate\Support\Collection, raw_items: \Illuminate\Support\Collection, summary: array, all_codes: array, all_customers: array}
     */
    public function getAvailableQueue(
        ?string $search = null,
        ?string $scope = null,
        array $codes = [],
        array $customers = [],
        array $scanDates = [],
        ?string $scanDateFrom = null,
        ?string $scanDateTo = null
    ): array {
        return $this->readyForCastingService->getQueueData(
            $search,
            $scope,
            $codes,
            $customers,
            $scanDates,
            $scanDateFrom,
            $scanDateTo
        );
    }

    /**
     * Read-only barcode lookup for scan-to-cart using the exact same eligibility rules
     * as ReadyForCastingService and storeCastingResult().
     *
     * @return array{
     *     found: bool,
     *     eligible: bool,
     *     reason_code: ?string,
     *     message: ?string,
     *     data?: array<string, mixed>
     * }
     */
    public function lookupEligibleTreeByBarcode(string $rawBarcode, User $user): array
    {
        $barcode = trim($rawBarcode);
        if ($barcode === '') {
            return [
                'found' => false,
                'eligible' => false,
                'reason_code' => 'MISSING_BARCODE',
                'message' => 'Parameter barcode wajib diisi.',
            ];
        }

        $tree = LostWaxTree::query()
            ->with([
                'defects',
                'printOrderLine.productionPlan',
                'printOrderLine.printOrder',
                'rangkaiExecution.workOrder',
                'workOrder.itemReference',
                'allocations.printOrderLine.productionPlan',
            ])
            ->where('barcode', $barcode)
            ->first();

        if (! $tree) {
            return [
                'found' => false,
                'eligible' => false,
                'reason_code' => 'NOT_FOUND',
                'message' => "Barcode [{$barcode}] tidak ditemukan.",
            ];
        }

        $scope = $user->hasRole('ppic') ? $user->product_scope : null;
        $eligibility = $this->readyForCastingService->evaluateTreeEligibility($tree, $scope);

        if (! $eligibility['eligible']) {
            return [
                'found' => true,
                'eligible' => false,
                'reason_code' => $eligibility['reason_code'],
                'message' => $eligibility['message'],
            ];
        }

        $meta = $this->readyForCastingService->resolveTreeSnapshotMetadata($tree);

        return [
            'found' => true,
            'eligible' => true,
            'reason_code' => null,
            'message' => null,
            'data' => [
                'tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'human_barcode' => $tree->human_barcode,
                'production_code' => $meta['production_code'],
                'customer' => $meta['customer'],
                'item_name' => $meta['item_name'],
                'aisi' => $meta['material'] !== '-' ? $meta['material'] : null,
                'size' => $meta['size'],
                'usable_quantity' => $meta['usable_quantity'],
                'gross_quantity' => $meta['gross_pcs'],
                'defect_quantity' => $meta['defect_pcs'],
                'is_multi_allocated' => $meta['is_multi_allocated'],
                'allocations' => $meta['allocations'],
            ],
        ];
    }

    /**
     * Atomically store a new Lost Wax casting result (Heat) and consume selected Traveler Cards.
     *
     * @param  array{
     *     heat_number: string,
     *     cast_date?: string,
     *     furnace?: string|null,
     *     shift?: string|null,
     *     operator_name?: string|null,
     *     notes?: string|null,
     *     idempotency_key?: string|null,
     *     allow_duplicate_heat?: bool|int|string|null,
     *     tree_ids: array<int>
     * }  $data
     *
     * @throws InvalidArgumentException
     */
    public function storeCastingResult(array $data, User $user): LostWaxCastingResult
    {
        $heatNumber = strtoupper(trim((string) ($data['heat_number'] ?? '')));
        if ($heatNumber === '') {
            throw new InvalidArgumentException('Heat Number wajib diisi.');
        }

        $castDate = ! empty($data['cast_date'])
            ? Carbon::parse($data['cast_date'])->format('Y-m-d')
            : Carbon::today()->format('Y-m-d');

        $cleanIdempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? substr(trim((string) $data['idempotency_key']), 0, 64)
            : null;

        $rawTreeIds = (array) ($data['tree_ids'] ?? []);
        $treeIds = array_values(array_unique(array_filter(array_map('intval', $rawTreeIds), fn (int $id) => $id > 0)));
        sort($treeIds);

        if (empty($treeIds)) {
            throw new InvalidArgumentException('Minimal satu Traveler Card harus dipilih untuk dicor.');
        }

        if ($cleanIdempotencyKey !== null) {
            $existingByKey = LostWaxCastingResult::with(['trees', 'recorder'])
                ->where('idempotency_key', $cleanIdempotencyKey)
                ->first();
            if ($existingByKey) {
                return $this->validateIdempotencyPayload($existingByKey, $heatNumber, $castDate, $treeIds);
            }
        }

        $scope = $user->hasRole('ppic') ? $user->product_scope : null;
        $allowDuplicateHeat = ! empty($data['allow_duplicate_heat']);

        try {
            return DB::transaction(function () use ($data, $heatNumber, $castDate, $cleanIdempotencyKey, $treeIds, $user, $scope, $allowDuplicateHeat) {
                if ($cleanIdempotencyKey !== null) {
                    $existingLocked = LostWaxCastingResult::with(['trees', 'recorder'])
                        ->where('idempotency_key', $cleanIdempotencyKey)
                        ->lockForUpdate()
                        ->first();
                    if ($existingLocked) {
                        return $this->validateIdempotencyPayload($existingLocked, $heatNumber, $castDate, $treeIds);
                    }
                }

                // 1. Pessimistic lock on all candidate trees in consistent ascending ID order
                $trees = LostWaxTree::whereIn('id', $treeIds)
                    ->with([
                        'defects',
                        'allocations.printOrderLine.productionPlan',
                        'printOrderLine.productionPlan',
                        'printOrderLine.printOrder',
                        'rangkaiExecution.workOrder',
                        'workOrder.itemReference',
                    ])
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($trees->count() !== count($treeIds)) {
                    throw new InvalidArgumentException('Sebagian Traveler Card yang dipilih tidak ditemukan dalam sistem.');
                }

                // 1B. Block new Casting Result creation for unresolved legacy duplicate Heat Numbers
                $unresolvedLegacy = LostWaxCastingResultLegacyMapping::where('normalized_heat_number', $heatNumber)
                    ->where('resolution_status', LostWaxCastingResultLegacyMapping::STATUS_PENDING_REVIEW)
                    ->lockForUpdate()
                    ->exists();

                if ($unresolvedLegacy) {
                    throw new InvalidArgumentException(
                        "Heat Number [{$heatNumber}] memiliki duplikasi historis yang belum diselesaikan (PENDING_REVIEW). Selesaikan review legacy mapping terlebih dahulu sebelum membuat transaksi baru."
                    );
                }

                // 1C. Server-side Heat Number duplication check against active COMPLETED transactions
                $duplicateHeat = LostWaxCastingResult::where('heat_number', $heatNumber)
                    ->where('status', 'COMPLETED')
                    ->lockForUpdate()
                    ->first();

                if ($duplicateHeat && ! $allowDuplicateHeat) {
                    $existingDate = $duplicateHeat->cast_date ? $duplicateHeat->cast_date->format('d/m/Y') : '-';
                    throw new InvalidArgumentException(
                        "Heat Number [{$heatNumber}] sudah pernah digunakan pada transaksi Hasil Cor aktif (Tanggal Cor: {$existingDate}). Gunakan Heat Number lain atau konfirmasi ulang jika memang penginputan bertahap untuk Heat yang sama."
                    );
                }

                $totalPcs = 0;
                $preparedDetails = [];

                // 2. Strict server-side verification of each tree using shared eligibility rules
                foreach ($treeIds as $id) {
                    /** @var LostWaxTree|null $tree */
                    $tree = $trees->get($id);

                    if (! $tree) {
                        throw new InvalidArgumentException("Traveler Card ID [{$id}] tidak valid.");
                    }

                    $eligibility = $this->readyForCastingService->evaluateTreeEligibility($tree, $scope);
                    if (! $eligibility['eligible']) {
                        throw new InvalidArgumentException((string) $eligibility['message']);
                    }

                    $meta = $this->readyForCastingService->resolveTreeSnapshotMetadata($tree);
                    $usableQty = $meta['usable_quantity'];
                    $totalPcs += $usableQty;

                    $preparedDetails[] = [
                        'tree' => $tree,
                        'barcode' => $tree->barcode,
                        'production_code' => $meta['production_code'],
                        'customer' => $meta['customer'] !== '-' ? $meta['customer'] : null,
                        'item_name' => $meta['item_name'] !== '-' ? $meta['item_name'] : null,
                        'quantity_pcs' => $usableQty,
                        'gross_pcs' => $meta['gross_pcs'],
                        'defect_pcs' => $meta['defect_pcs'],
                    ];
                }

                // 3. Create Casting Result Header
                $castingResult = LostWaxCastingResult::create([
                    'heat_number' => $heatNumber,
                    'active_heat_number' => $heatNumber,
                    'cast_date' => $castDate,
                    'furnace' => ! empty($data['furnace']) ? trim($data['furnace']) : null,
                    'shift' => ! empty($data['shift']) ? trim($data['shift']) : null,
                    'operator_name' => ! empty($data['operator_name']) ? trim($data['operator_name']) : null,
                    'total_trees' => count($preparedDetails),
                    'total_pcs' => $totalPcs,
                    'notes' => ! empty($data['notes']) ? trim($data['notes']) : null,
                    'status' => 'COMPLETED',
                    'idempotency_key' => $cleanIdempotencyKey,
                    'recorded_by' => $user->id,
                ]);

                // 4. Create Detail Records and Transition Tree Stages
                foreach ($preparedDetails as $detail) {
                    /** @var LostWaxTree $tree */
                    $tree = $detail['tree'];

                    LostWaxCastingResultTree::create([
                        'lost_wax_casting_result_id' => $castingResult->id,
                        'lost_wax_tree_id' => $tree->id,
                        'active_tree_id' => $tree->id, // Database UNIQUE enforced
                        'barcode' => $detail['barcode'],
                        'production_code' => $detail['production_code'],
                        'customer' => $detail['customer'],
                        'item_name' => $detail['item_name'],
                        'quantity_pcs' => $detail['quantity_pcs'],
                        'gross_pcs' => $detail['gross_pcs'],
                        'defect_pcs' => $detail['defect_pcs'],
                        'status' => LostWaxCastingResultTree::STATUS_ACTIVE,
                    ]);

                    // Transition tree to 'cor'
                    $tree->update([
                        'current_stage' => 'cor',
                    ]);
                }

                return $castingResult->load(['trees', 'recorder']);
            });
        } catch (QueryException $e) {
            if ($cleanIdempotencyKey !== null && self::isIdempotencyCollision($e)) {
                $existing = LostWaxCastingResult::with(['trees', 'recorder'])
                    ->where('idempotency_key', $cleanIdempotencyKey)
                    ->first();
                if ($existing) {
                    return $this->validateIdempotencyPayload($existing, $heatNumber, $castDate, $treeIds);
                }
            }

            if (self::isActiveHeatCollision($e)) {
                throw new InvalidArgumentException(
                    "Heat Number [{$heatNumber}] sudah digunakan pada transaksi Hasil Cor aktif lainnya secara bersamaan.",
                    0,
                    $e
                );
            }

            if (self::isActiveTreeCollision($e)) {
                throw new InvalidArgumentException(
                    'Sebagian Traveler Card baru saja dikonsumsi oleh transaksi hasil cor lain secara bersamaan. Silakan periksa kembali antrean.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Validate that a retried idempotency key carries the exact same core payload
     * (normalized heat_number, cast_date, and sorted tree_ids).
     *
     * @param  array<int>  $sortedTreeIds
     *
     * @throws InvalidArgumentException
     */
    protected function validateIdempotencyPayload(
        LostWaxCastingResult $existing,
        string $heatNumber,
        string $castDate,
        array $sortedTreeIds
    ): LostWaxCastingResult {
        $existing->loadMissing(['trees', 'recorder']);

        $existingHeat = strtoupper(trim((string) $existing->heat_number));
        $existingDate = $existing->cast_date ? $existing->cast_date->format('Y-m-d') : null;
        $existingTreeIds = $existing->trees
            ->pluck('lost_wax_tree_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        if ($existingHeat !== $heatNumber || $existingDate !== $castDate || $existingTreeIds !== $sortedTreeIds) {
            throw new InvalidArgumentException(
                "Idempotency key sudah digunakan untuk transaksi Hasil Cor berbeda (Heat: {$existing->heat_number})."
            );
        }

        return $existing;
    }

    protected static function isIdempotencyCollision(QueryException $e): bool
    {
        if (! self::isUniqueConstraintQueryException($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'idempotency_key') || str_contains($message, 'uk_lw_cr_idempotency_key');
    }

    protected static function isActiveHeatCollision(QueryException $e): bool
    {
        if (! self::isUniqueConstraintQueryException($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'active_heat_number') || str_contains($message, 'uk_lw_cr_active_heat');
    }

    protected static function isActiveTreeCollision(QueryException $e): bool
    {
        if (! self::isUniqueConstraintQueryException($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'active_tree_id') || str_contains($message, 'uk_lw_crt_active_tree');
    }

    protected static function isUniqueConstraintQueryException(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry');
    }

    /**
     * Atomically cancel / void a casting result transaction.
     * Releases active tree constraints and returns trees to 'siap_cor' WIP queue.
     * Detail history and snapshots remain preserved.
     *
     *
     * @throws InvalidArgumentException
     */
    public function cancelCastingResult(LostWaxCastingResult $castingResult, User $user, string $reason): LostWaxCastingResult
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan pembatalan transaksi wajib diisi.');
        }

        return DB::transaction(function () use ($castingResult, $user, $reason) {
            // 1. Lock header
            $header = LostWaxCastingResult::where('id', $castingResult->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($header->status === 'CANCELLED') {
                throw new InvalidArgumentException('Transaksi ini sudah berstatus DIBATALKAN sebelumnya.');
            }

            // 1B. Phase 2 Guard: Protect active/completed Fitting Production travelers linked to this Casting Result
            \App\Models\LostWaxKitir::where('lost_wax_casting_result_id', $header->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $activeFittingItems = \App\Models\FittingItem::where('lost_wax_casting_result_id', $header->id)
                ->where(function ($q) {
                    $q->where('status', \App\Models\FittingItem::STATUS_ACTIVE)
                        ->orWhereNotNull('active_kitir_id');
                })
                ->lockForUpdate()
                ->get(['id', 'traveler_number', 'current_stage']);

            if ($activeFittingItems->isNotEmpty()) {
                $travelerList = $activeFittingItems->pluck('traveler_number')->implode(', ');
                throw new InvalidArgumentException(
                    "Transaksi Hasil Cor Heat [{$header->heat_number}] tidak dapat dibatalkan karena masih memiliki Kitir aktif di Fitting Production ({$travelerList}). Batalkan transfer di Fitting terlebih dahulu (jika belum di-scan) sebelum membatalkan Hasil Cor."
                );
            }

            // 2. Fetch linked tree IDs and lock physical trees
            $detailRows = LostWaxCastingResultTree::where('lost_wax_casting_result_id', $header->id)->get();
            $treeIds = $detailRows->pluck('lost_wax_tree_id')->all();

            $trees = LostWaxTree::whereIn('id', $treeIds)
                ->lockForUpdate()
                ->get();

            // 3. Mark header as CANCELLED with audit trail (release active_heat_number for reuse)
            $header->update([
                'status' => 'CANCELLED',
                'active_heat_number' => null,
                'voided_by' => $user->id,
                'voided_at' => Carbon::now(),
                'void_reason' => $reason,
            ]);

            // 4. Release active_tree_id on detail rows to allow trees to be reused
            LostWaxCastingResultTree::where('lost_wax_casting_result_id', $header->id)
                ->update(['active_tree_id' => null]);

            // 5. Return trees back to 'siap_cor' stage
            foreach ($trees as $tree) {
                if ($tree->current_stage === 'cor') {
                    $tree->update([
                        'current_stage' => 'siap_cor',
                    ]);
                }
            }

            // 6. Mark only this header's issued Kitirs as PENDING so MasterDataKPI sets them inactive
            $headerKitirs = \App\Models\LostWaxKitir::where('lost_wax_casting_result_id', $header->id)->get(['id']);
            if ($headerKitirs->isNotEmpty()) {
                \App\Models\LostWaxKitir::where('lost_wax_casting_result_id', $header->id)
                    ->update(['masterdata_sync_status' => \App\Models\LostWaxKitir::SYNC_STATUS_PENDING]);

                foreach ($headerKitirs as $k) {
                    SyncLostWaxKitirToMasterDataJob::dispatch($k->id)->afterCommit();
                }
            }

            return $header->fresh(['trees', 'recorder', 'voider']);
        });
    }

    /**
     * Build query for casting results history listing.
     */
    public function getHistoryQuery(
        ?string $search = null,
        ?string $status = null,
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): Builder {
        $query = LostWaxCastingResult::query()
            ->with([
                'recorder',
                'voider',
                'activeTrees',
                'trees',
                'kitirs',
                'legacyMapping.primaryCastingResult',
                'legacySecondaryMappings',
            ])
            ->orderByDesc('cast_date')
            ->orderByDesc('id');

        if ($search !== null && trim($search) !== '') {
            $term = trim($search);
            $query->where(function ($q) use ($term) {
                $q->where('heat_number', 'like', "%{$term}%")
                    ->orWhere('furnace', 'like', "%{$term}%")
                    ->orWhere('operator_name', 'like', "%{$term}%")
                    ->orWhereHas('trees', function ($tq) use ($term) {
                        $tq->where('barcode', 'like', "%{$term}%")
                            ->orWhere('production_code', 'like', "%{$term}%")
                            ->orWhere('customer', 'like', "%{$term}%")
                            ->orWhere('item_name', 'like', "%{$term}%");
                    });
            });
        }

        if ($status !== null && $status !== '' && in_array(strtoupper($status), ['COMPLETED', 'CANCELLED'])) {
            $query->where('status', strtoupper($status));
        }

        if ($dateFrom !== null && $dateFrom !== '') {
            $query->whereDate('cast_date', '>=', $dateFrom);
        }

        if ($dateTo !== null && $dateTo !== '') {
            $query->whereDate('cast_date', '<=', $dateTo);
        }

        return $query;
    }

    /**
     * Get aggregate daily casting report data for a specific date (valid COMPLETED transactions only).
     *
     * @return array{date: string, cast_date: Carbon, results: \Illuminate\Database\Eloquent\Collection, summary: array{total_heats: int, total_trees: int, total_pcs: int}}
     */
    public function getDailyReportData(string $date): array
    {
        $parsedDate = Carbon::parse($date);

        $results = LostWaxCastingResult::query()
            ->with(['activeTrees.tree', 'recorder'])
            ->whereDate('cast_date', $parsedDate->toDateString())
            ->where('status', 'COMPLETED')
            ->orderBy('id')
            ->get();

        $totalHeats = $results->count();
        $totalTrees = (int) $results->sum('total_trees');
        $totalPcs = (int) $results->sum('total_pcs');

        return [
            'date' => $parsedDate->format('Y-m-d'),
            'cast_date' => $parsedDate,
            'results' => $results,
            'summary' => [
                'total_heats' => $totalHeats,
                'total_trees' => $totalTrees,
                'total_pcs' => $totalPcs,
            ],
        ];
    }

    /**
     * Build read-only Correction Workspace review data for a Casting Result,
     * including legacy mapping identity, per-PFKTR Scan Netto eligibility, and tree review rows.
     *
     * @return array<string, mixed>
     */
    public function getCorrectionWorkspaceData(LostWaxCastingResult $castingResult): array
    {
        $castingResult->load([
            'recorder',
            'voider',
            'legacyMapping.primaryCastingResult',
            'legacySecondaryMappings.secondaryCastingResult',
            'allTreesHistory.tree.printOrderLine.productionPlan',
            'allTreesHistory.tree.allocations.printOrderLine.productionPlan',
            'allTreesHistory.tree.workOrder.itemReference',
            'allTreesHistory.remover',
            'kitirs',
        ]);

        $legacyMapping = $castingResult->legacyMapping;
        $isPendingReview = $legacyMapping !== null
            && $legacyMapping->resolution_status === LostWaxCastingResultLegacyMapping::STATUS_PENDING_REVIEW;
        $isLegacySecondary = $legacyMapping !== null && ! $isPendingReview;
        $isLegacyPrimary = $castingResult->legacySecondaryMappings->isNotEmpty();

        $legacyRole = match (true) {
            $isPendingReview => 'PENDING_REVIEW',
            $isLegacySecondary => 'LEGACY_SECONDARY',
            $isLegacyPrimary => 'LEGACY_PRIMARY',
            default => 'STANDARD',
        };

        $kitirsByCode = $castingResult->kitirs
            ->keyBy(fn ($k) => trim((string) $k->production_code));

        $kitirIds = $castingResult->kitirs->pluck('id')->all();

        $fittingItemsByKitirId = empty($kitirIds)
            ? collect()
            : \App\Models\FittingItem::whereIn('lost_wax_kitir_id', $kitirIds)
                ->where('status', \App\Models\FittingItem::STATUS_ACTIVE)
                ->get()
                ->keyBy('lost_wax_kitir_id');

        $fittingItemIds = $fittingItemsByKitirId->pluck('id')->all();
        $executionsByItemId = empty($fittingItemIds)
            ? collect()
            : \App\Models\FittingStageExecution::whereIn('fitting_item_id', $fittingItemIds)
                ->get()
                ->groupBy('fitting_item_id');

        $allDetails = $castingResult->allTreesHistory;
        $activeDetails = $allDetails->where('status', LostWaxCastingResultTree::STATUS_ACTIVE)->values();
        $removedDetails = $allDetails->where('status', LostWaxCastingResultTree::STATUS_REMOVED)->values();

        // Group active trees by production_code (matching LostWaxKitirResolverService grouping)
        $groupedActive = $activeDetails->groupBy(fn ($t) => trim((string) $t->production_code));
        $allCodes = $groupedActive->keys()
            ->merge($kitirsByCode->keys())
            ->filter(fn ($c) => $c !== '')
            ->unique()
            ->values();

        $pfktrSummaries = collect();
        $pfktrByCode = [];

        foreach ($allCodes as $code) {
            $groupTrees = $groupedActive->get($code, collect());
            /** @var \App\Models\LostWaxKitir|null $kitir */
            $kitir = $kitirsByCode->get($code);
            /** @var \App\Models\FittingItem|null $fittingItem */
            $fittingItem = $kitir ? $fittingItemsByKitirId->get($kitir->id) : null;
            $itemExecutions = $fittingItem ? $executionsByItemId->get($fittingItem->id, collect()) : collect();

            $hasScanNetto = false;
            if ($fittingItem) {
                $hasScanNetto = $itemExecutions->contains(function ($exec) {
                    return $exec->stage === \App\Models\FittingItem::STAGE_NETTO_PF
                        || $exec->checkpoint_code === \App\Models\FittingStageExecution::CHECKPOINT_NETTO;
                }) || $fittingItem->current_stage !== \App\Models\FittingItem::STAGE_NETTO_PF;
            }

            if (! $kitir) {
                $eligibilityCode = 'NOT_TRANSFERRED';
                $eligibilityLabel = 'NOT TRANSFERRED';
                $isLocked = false;
                $scanNettoStatus = 'Belum Diterbitkan Kitir';
            } elseif (! $fittingItem) {
                $eligibilityCode = 'ISSUED_OR_PRINTED_NOT_TRANSFERRED';
                $eligibilityLabel = 'ISSUED / PRINTED — NOT TRANSFERRED';
                $isLocked = false;
                $scanNettoStatus = 'Belum Ditransfer ke Fitting';
            } elseif ($hasScanNetto) {
                $eligibilityCode = 'LOCKED_NETTO_COMPLETED';
                $eligibilityLabel = 'LOCKED — NETTO COMPLETED';
                $isLocked = true;
                $scanNettoStatus = 'Selesai Scan Netto';
            } else {
                $eligibilityCode = 'TRANSFERRED_CANCEL_REQUIRED';
                $eligibilityLabel = 'TRANSFERRED — CANCEL TRANSFER REQUIRED';
                $isLocked = true;
                $scanNettoStatus = 'Menunggu Scan Netto (di Fitting)';
            }

            $summaryRow = [
                'production_code' => $code,
                'kitir_id' => $kitir?->id,
                'traveler_number' => $kitir?->traveler_number,
                'tree_count' => $groupTrees->count(),
                'quantity_pcs' => (int) $groupTrees->sum('quantity_pcs'),
                'is_issued' => $kitir !== null && $kitir->issued_at !== null,
                'issued_at' => $kitir?->issued_at,
                'print_count' => $kitir ? (int) $kitir->print_count : 0,
                'printed_at' => $kitir?->printed_at,
                'needs_reprint' => $kitir ? (bool) $kitir->needs_reprint : false,
                'needs_reprint_if_corrected' => $kitir !== null && (int) $kitir->print_count > 0,
                'fitting_item_id' => $fittingItem?->id,
                'current_fitting_stage' => $fittingItem?->current_stage,
                'has_scan_netto' => $hasScanNetto,
                'scan_netto_status' => $scanNettoStatus,
                'eligibility_code' => $eligibilityCode,
                'eligibility_label' => $eligibilityLabel,
                'is_locked' => $isLocked,
            ];

            $pfktrSummaries->push($summaryRow);
            $pfktrByCode[$code] = $summaryRow;
        }

        $treeReviewRows = $allDetails->map(function (LostWaxCastingResultTree $detail) use ($pfktrByCode) {
            $code = trim((string) $detail->production_code);
            $pfktr = $pfktrByCode[$code] ?? null;
            $physTree = $detail->tree;

            $aisi = $physTree?->getSourceAisi();
            if (! $aisi && $physTree && $physTree->allocations->isNotEmpty()) {
                $aisi = $physTree->allocations->first()?->printOrderLine?->productionPlan?->aisi;
            }

            $isRemoved = $detail->status === LostWaxCastingResultTree::STATUS_REMOVED;

            return [
                'detail_id' => $detail->id,
                'tree_id' => $detail->lost_wax_tree_id,
                'barcode' => $detail->barcode,
                'human_barcode' => $physTree?->human_barcode,
                'production_code' => $detail->production_code ?: '-',
                'item_name' => $detail->item_name ?: '-',
                'aisi' => $aisi ?: '-',
                'quantity_pcs' => (int) $detail->quantity_pcs,
                'detail_status' => $detail->status ?: LostWaxCastingResultTree::STATUS_ACTIVE,
                'is_removed' => $isRemoved,
                'removed_at' => $detail->removed_at,
                'removed_by_name' => $detail->remover?->name,
                'current_stage' => $physTree?->current_stage ?? '-',
                'current_stage_label' => $physTree?->current_stage_label ?? '-',
                'pfktr_number' => $pfktr['traveler_number'] ?? null,
                'fitting_item_id' => $pfktr['fitting_item_id'] ?? null,
                'scan_netto_status' => $isRemoved ? 'Sudah Dikeluarkan (REMOVED)' : ($pfktr['scan_netto_status'] ?? 'Belum Diterbitkan Kitir'),
                'eligibility_code' => $isRemoved ? 'ALREADY_REMOVED' : ($pfktr['eligibility_code'] ?? 'NOT_TRANSFERRED'),
                'eligibility_label' => $isRemoved ? 'REMOVED' : ($pfktr['eligibility_label'] ?? 'NOT TRANSFERRED'),
                'is_locked' => $isRemoved ? true : ($pfktr['is_locked'] ?? false),
            ];
        })->values();

        return [
            'castingResult' => $castingResult,
            'legacyRole' => $legacyRole,
            'isPendingReview' => $isPendingReview,
            'isLegacySecondary' => $isLegacySecondary,
            'isLegacyPrimary' => $isLegacyPrimary,
            'legacyMapping' => $legacyMapping,
            'legacySecondaryMappings' => $castingResult->legacySecondaryMappings,
            'headerBlocksCorrection' => $isPendingReview || $castingResult->is_cancelled || $isLegacySecondary,
            'activeTreeCount' => $activeDetails->count(),
            'activeTotalPcs' => (int) $activeDetails->sum('quantity_pcs'),
            'removedTreeCount' => $removedDetails->count(),
            'pfktrSummaries' => $pfktrSummaries,
            'treeReviewRows' => $treeReviewRows,
        ];
    }

    /**
     * Enforce dedicated permission for Casting Result correction operations.
     *
     * @throws AuthorizationException
     */
    public function authorizeCorrection(User $user): void
    {
        if (! $user->can(self::PERMISSION_CORRECT_CASTING_RESULT)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk melakukan koreksi Hasil Cor Lost Wax.');
        }
    }

    /**
     * Atomically append one or more eligible LostWaxTrees to an existing primary COMPLETED Casting Result.
     *
     * @param  array<int|string>  $rawTreeIds
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function appendTreesToHeat(
        LostWaxCastingResult $castingResult,
        array $rawTreeIds,
        User $user,
        string $reason,
        ?string $idempotencyKey = null
    ): LostWaxCastingResult {
        $this->authorizeCorrection($user);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Alasan koreksi (append) wajib diisi.');
        }

        $parsedIds = array_map('intval', $rawTreeIds);
        $positiveIds = array_values(array_filter($parsedIds, fn (int $id) => $id > 0));
        if (empty($positiveIds) || count($positiveIds) !== count($parsedIds)) {
            throw new InvalidArgumentException('Minimal satu Traveler Card yang valid harus dipilih untuk ditambahkan.');
        }

        if (count($positiveIds) !== count(array_unique($positiveIds))) {
            throw new InvalidArgumentException('Daftar pohon tidak boleh mengandung duplikat dalam satu permintaan append.');
        }

        $treeIds = $positiveIds;
        sort($treeIds);

        $cleanIdempotencyKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 64)
            : null;

        if ($cleanIdempotencyKey !== null) {
            $existingCorrection = LostWaxCastingResultCorrection::where('idempotency_key', $cleanIdempotencyKey)->first();
            if ($existingCorrection) {
                return $this->validateAppendIdempotency($existingCorrection, $castingResult->id, $treeIds);
            }
        }

        $scope = $user->hasRole('ppic') ? $user->product_scope : null;

        try {
            return DB::transaction(function () use ($castingResult, $treeIds, $user, $cleanReason, $cleanIdempotencyKey, $scope) {
                // 1. Lock target Casting Result header FIRST
                $header = LostWaxCastingResult::where('id', $castingResult->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // 1.5. Re-check idempotency key AFTER parent lock is acquired so concurrent same-header retries replay instead of failing eligibility
                if ($cleanIdempotencyKey !== null) {
                    $existingLocked = LostWaxCastingResultCorrection::where('idempotency_key', $cleanIdempotencyKey)
                        ->lockForUpdate()
                        ->first();
                    if ($existingLocked) {
                        return $this->validateAppendIdempotency($existingLocked, $header->id, $treeIds);
                    }
                }

                if ($header->status !== 'COMPLETED') {
                    throw new InvalidArgumentException("Heat [{$header->heat_number}] berstatus {$header->status} dan tidak dapat menerima append tree.");
                }

                $isMappedSecondaryOrPending = $header->legacyMapping()->lockForUpdate()->exists();
                if ($isMappedSecondaryOrPending || $header->active_heat_number === null || trim((string) $header->active_heat_number) === '') {
                    throw new InvalidArgumentException("Heat [{$header->heat_number}] (CR#{$header->id}) bukan header primer aktif (Legacy Secondary / PENDING_REVIEW) sehingga tidak dapat menerima append tree.");
                }

                // 2. Lock existing Kitirs -> active FittingItems -> FittingStageExecutions in canonical order
                $kitirsByCode = LostWaxKitir::where('lost_wax_casting_result_id', $header->id)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy(fn ($k) => trim((string) $k->production_code));

                $kitirIds = $kitirsByCode->pluck('id')->all();
                $fittingItemsByKitirId = empty($kitirIds)
                    ? collect()
                    : \App\Models\FittingItem::whereIn('lost_wax_kitir_id', $kitirIds)
                        ->where('status', \App\Models\FittingItem::STATUS_ACTIVE)
                        ->orderBy('id', 'asc')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('lost_wax_kitir_id');

                $fittingItemIds = $fittingItemsByKitirId->pluck('id')->all();
                $executionsByItemId = empty($fittingItemIds)
                    ? collect()
                    : \App\Models\FittingStageExecution::whereIn('fitting_item_id', $fittingItemIds)
                        ->orderBy('id', 'asc')
                        ->lockForUpdate()
                        ->get()
                        ->groupBy('fitting_item_id');

                // 3. Lock candidate LostWaxTrees in ascending ID order
                $trees = LostWaxTree::whereIn('id', $treeIds)
                    ->with([
                        'defects',
                        'allocations.printOrderLine.productionPlan',
                        'printOrderLine.productionPlan',
                        'printOrderLine.printOrder',
                        'rangkaiExecution.workOrder',
                        'workOrder.itemReference',
                    ])
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($trees->count() !== count($treeIds)) {
                    throw new InvalidArgumentException('Sebagian Traveler Card yang dipilih tidak ditemukan dalam sistem.');
                }

                $preparedDetails = [];
                $targetCodes = [];

                foreach ($treeIds as $id) {
                    /** @var LostWaxTree|null $tree */
                    $tree = $trees->get($id);
                    if (! $tree) {
                        throw new InvalidArgumentException("Traveler Card ID [{$id}] tidak valid.");
                    }

                    $eligibility = $this->readyForCastingService->evaluateTreeEligibility($tree, $scope);
                    if (! $eligibility['eligible']) {
                        throw new InvalidArgumentException((string) $eligibility['message']);
                    }

                    $meta = $this->readyForCastingService->resolveTreeSnapshotMetadata($tree);
                    $code = trim((string) $meta['production_code']);
                    if (! in_array($code, $targetCodes, true)) {
                        $targetCodes[] = $code;
                    }

                    $preparedDetails[] = [
                        'tree' => $tree,
                        'barcode' => $tree->barcode,
                        'production_code' => $meta['production_code'],
                        'customer' => $meta['customer'] !== '-' ? $meta['customer'] : null,
                        'item_name' => $meta['item_name'] !== '-' ? $meta['item_name'] : null,
                        'quantity_pcs' => $meta['usable_quantity'],
                        'gross_pcs' => $meta['gross_pcs'],
                        'defect_pcs' => $meta['defect_pcs'],
                    ];
                }

                // 4. Enforce PFKTR Scan Netto / Transfer boundary ONLY for target production codes
                foreach ($targetCodes as $code) {
                    /** @var LostWaxKitir|null $kitir */
                    $kitir = $kitirsByCode->get($code);
                    if (! $kitir) {
                        continue;
                    }

                    /** @var \App\Models\FittingItem|null $fittingItem */
                    $fittingItem = $fittingItemsByKitirId->get($kitir->id);
                    if (! $fittingItem) {
                        continue;
                    }

                    $itemExecutions = $executionsByItemId->get($fittingItem->id, collect());
                    $hasScanNetto = $itemExecutions->contains(function ($exec) {
                        return $exec->stage === \App\Models\FittingItem::STAGE_NETTO_PF
                            || $exec->checkpoint_code === \App\Models\FittingStageExecution::CHECKPOINT_NETTO;
                    }) || $fittingItem->current_stage !== \App\Models\FittingItem::STAGE_NETTO_PF;

                    if ($hasScanNetto) {
                        throw new InvalidArgumentException(
                            "Kode Produksi [{$code}] pada Heat [{$header->heat_number}] sudah menyelesaikan Scan Netto (PFKTR: {$kitir->traveler_number}) dan terkunci permanen dari append tree."
                        );
                    }

                    throw new InvalidArgumentException(
                        "Kode Produksi [{$code}] pada Heat [{$header->heat_number}] sudah ditransfer ke Fitting Production (PFKTR: {$kitir->traveler_number}). Batalkan transfer di Fitting terlebih dahulu sebelum melakukan append."
                    );
                }

                // 5. Persist detail rows, transition tree stage, and record immutable audit trail
                $now = Carbon::now();
                $batchId = (string) Str::uuid();

                foreach ($preparedDetails as $idx => $detail) {
                    /** @var LostWaxTree $tree */
                    $tree = $detail['tree'];

                    LostWaxCastingResultTree::create([
                        'lost_wax_casting_result_id' => $header->id,
                        'lost_wax_tree_id' => $tree->id,
                        'active_tree_id' => $tree->id,
                        'barcode' => $detail['barcode'],
                        'production_code' => $detail['production_code'],
                        'customer' => $detail['customer'],
                        'item_name' => $detail['item_name'],
                        'quantity_pcs' => $detail['quantity_pcs'],
                        'gross_pcs' => $detail['gross_pcs'],
                        'defect_pcs' => $detail['defect_pcs'],
                        'status' => LostWaxCastingResultTree::STATUS_ACTIVE,
                    ]);

                    $tree->update(['current_stage' => 'cor']);

                    LostWaxCastingResultCorrection::create([
                        'action' => LostWaxCastingResultCorrection::ACTION_APPEND,
                        'batch_id' => $batchId,
                        'lost_wax_tree_id' => $tree->id,
                        'barcode' => $detail['barcode'],
                        'from_casting_result_id' => null,
                        'to_casting_result_id' => $header->id,
                        'production_code' => $detail['production_code'],
                        'quantity_pcs' => $detail['quantity_pcs'],
                        'reason' => $cleanReason,
                        'corrected_by' => $user->id,
                        'corrected_at' => $now,
                        'idempotency_key' => $idx === 0 ? $cleanIdempotencyKey : null,
                    ]);
                }

                // 6. Recalculate header totals & synchronize any untransferred Kitir snapshots
                $this->recalculateCastingResultTotals($header);

                foreach ($targetCodes as $code) {
                    $this->synchronizeKitir($header, $code);
                }

                return $header->fresh(['activeTrees.tree', 'kitirs', 'recorder']);
            });
        } catch (QueryException $e) {
            if ($cleanIdempotencyKey !== null && self::isCorrectionIdempotencyCollision($e)) {
                $existing = LostWaxCastingResultCorrection::where('idempotency_key', $cleanIdempotencyKey)->first();
                if ($existing) {
                    return $this->validateAppendIdempotency($existing, $castingResult->id, $treeIds);
                }
            }

            if (self::isActiveTreeCollision($e)) {
                throw new InvalidArgumentException(
                    'Sebagian Traveler Card baru saja dikonsumsi oleh transaksi hasil cor lain secara bersamaan.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Recalculate header total_trees and total_pcs strictly from ACTIVE detail rows.
     */
    public function recalculateCastingResultTotals(LostWaxCastingResult $header): void
    {
        $agg = LostWaxCastingResultTree::where('lost_wax_casting_result_id', $header->id)
            ->where('status', LostWaxCastingResultTree::STATUS_ACTIVE)
            ->selectRaw('COUNT(*) as total_trees, COALESCE(SUM(quantity_pcs), 0) as total_pcs')
            ->first();

        $header->update([
            'total_trees' => (int) ($agg->total_trees ?? 0),
            'total_pcs' => (int) ($agg->total_pcs ?? 0),
        ]);
    }

    /**
     * Synchronize an existing untransferred Kitir's tree_count, quantity_pcs, and stale reprint flag
     * while preserving traveler_number and print history.
     */
    public function synchronizeKitir(LostWaxCastingResult $header, string $productionCode): void
    {
        $code = trim($productionCode);
        if ($code === '' || $code === '-') {
            return;
        }

        $kitir = LostWaxKitir::where('lost_wax_casting_result_id', $header->id)
            ->where('production_code', $code)
            ->lockForUpdate()
            ->first();

        if (! $kitir) {
            return;
        }

        $activeTrees = LostWaxCastingResultTree::where('lost_wax_casting_result_id', $header->id)
            ->where('status', LostWaxCastingResultTree::STATUS_ACTIVE)
            ->where('production_code', $code)
            ->orderBy('id')
            ->get();

        $kitir->update([
            'tree_count' => $activeTrees->count(),
            'quantity_pcs' => (int) $activeTrees->sum('quantity_pcs'),
            'customer' => \App\Helpers\FormatHelper::formatDeduplicatedList($activeTrees->pluck('customer')) ?: $kitir->customer,
            'item_name' => \App\Helpers\FormatHelper::formatDeduplicatedList($activeTrees->pluck('item_name')) ?: $kitir->item_name,
            'needs_reprint' => ((int) $kitir->print_count > 0) ? true : (bool) $kitir->needs_reprint,
            'masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_PENDING,
        ]);

        SyncLostWaxKitirToMasterDataJob::dispatch($kitir->id)->afterCommit();
    }

    /**
     * @param  array<int>  $sortedTreeIds
     *
     * @throws InvalidArgumentException
     */
    protected function validateAppendIdempotency(
        LostWaxCastingResultCorrection $firstCorrection,
        int $targetCastingResultId,
        array $sortedTreeIds
    ): LostWaxCastingResult {
        if ($firstCorrection->action !== LostWaxCastingResultCorrection::ACTION_APPEND
            || (int) $firstCorrection->to_casting_result_id !== $targetCastingResultId) {
            throw new InvalidArgumentException('Idempotency key sudah digunakan untuk transaksi koreksi berbeda.');
        }

        if ($firstCorrection->batch_id !== null && trim((string) $firstCorrection->batch_id) !== '') {
            $batchTreeIds = LostWaxCastingResultCorrection::where('batch_id', $firstCorrection->batch_id)
                ->pluck('lost_wax_tree_id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();
        } else {
            // Fallback for legacy historical records created before batch_id existed
            $batchTreeIds = LostWaxCastingResultCorrection::where('action', LostWaxCastingResultCorrection::ACTION_APPEND)
                ->where('to_casting_result_id', $firstCorrection->to_casting_result_id)
                ->where('corrected_by', $firstCorrection->corrected_by)
                ->where('corrected_at', $firstCorrection->corrected_at)
                ->whereNull('batch_id')
                ->pluck('lost_wax_tree_id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();
        }

        if ($batchTreeIds !== $sortedTreeIds) {
            throw new InvalidArgumentException('Idempotency key sudah digunakan untuk daftar pohon yang berbeda.');
        }

        return LostWaxCastingResult::with(['activeTrees.tree', 'kitirs', 'recorder'])
            ->findOrFail($targetCastingResultId);
    }

    protected static function isCorrectionIdempotencyCollision(QueryException $e): bool
    {
        if (! self::isUniqueConstraintQueryException($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'idempotency_key') || str_contains($message, 'uk_lw_crc_idempotency');
    }
}

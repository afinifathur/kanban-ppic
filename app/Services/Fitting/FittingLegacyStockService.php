<?php

namespace App\Services\Fitting;

use App\Jobs\SyncLegacyFittingItemToMasterDataJob;
use App\Models\FittingItem;
use App\Models\FittingLegacyStock;
use App\Models\ProductionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FittingLegacyStockService
{
    public const STOCK_PREFIX = 'LEG';

    public const TRAVELER_PREFIX = 'PFKTR-LEG';

    public function __construct(
        private readonly FittingStageAuthorizationService $authService
    ) {}

    /**
     * Register one or more physical legacy baskets and issue exactly one FittingItem (PFKTR-LEG-...) per basket.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, FittingLegacyStock>
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     * @throws InvalidArgumentException
     */
    public function registerBaskets(
        array $rows,
        User $user,
        ?string $idempotencyKey = null
    ): array {
        $this->authService->authorizeLegacyStock($user);

        if (empty($rows)) {
            throw new InvalidArgumentException('Minimal satu baris basket stok lama wajib diisi.');
        }

        $cleanIdempotencyKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 64)
            : null;

        if ($cleanIdempotencyKey !== null) {
            $existing = FittingLegacyStock::with(['fittingItem', 'productionPlan'])
                ->where('idempotency_key', $cleanIdempotencyKey)
                ->orderBy('id')
                ->get();
            if ($existing->isNotEmpty()) {
                return $existing->all();
            }
        }

        $validatedRows = $this->validateRows($rows);
        $planIds = collect($validatedRows)->pluck('production_plan_id')->unique()->sort()->values()->all();

        $createdStocks = DB::transaction(function () use ($validatedRows, $planIds, $user, $cleanIdempotencyKey) {
            if ($cleanIdempotencyKey !== null) {
                $existing = FittingLegacyStock::with(['fittingItem', 'productionPlan'])
                    ->where('idempotency_key', $cleanIdempotencyKey)
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->get();
                if ($existing->isNotEmpty()) {
                    return $existing->all();
                }
            }

            $plans = ProductionPlan::whereIn('id', $planIds)
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($plans->count() !== count($planIds)) {
                throw new InvalidArgumentException('Sebagian Production Plan yang dipilih tidak ditemukan.');
            }

            foreach ($plans as $plan) {
                if ($plan->production_domain !== ProductionPlan::DOMAIN_LOST_WAX) {
                    throw new InvalidArgumentException("Production Plan [{$plan->code}] bukan berasal dari domain LOST_WAX.");
                }
                if (($plan->origin_type ?: ProductionPlan::ORIGIN_NORMAL) !== ProductionPlan::ORIGIN_LEGACY_STOCK) {
                    throw new InvalidArgumentException("Production Plan [{$plan->code}] adalah rencana produksi NORMAL, bukan LEGACY_STOCK.");
                }
                if ($plan->is_closed) {
                    throw new InvalidArgumentException("Production Plan [{$plan->code}] berstatus CLOSED.");
                }
            }

            $explicitBasketCodes = collect($validatedRows)
                ->pluck('basket_code')
                ->filter(fn ($code) => $code !== null && $code !== '')
                ->values()
                ->all();

            if (! empty($explicitBasketCodes)) {
                $existingActiveBaskets = FittingLegacyStock::whereIn('active_basket_code', $explicitBasketCodes)
                    ->lockForUpdate()
                    ->pluck('active_basket_code')
                    ->all();

                if (! empty($existingActiveBaskets)) {
                    throw new InvalidArgumentException('Basket Code ['.implode(', ', $existingActiveBaskets).'] sudah terdaftar aktif dan belum diselesaikan/dibatalkan.');
                }
            }

            $today = Carbon::today()->format('Ymd');
            $nextStockSeq = $this->nextSequenceNumber('fitting_legacy_stocks', 'stock_number', self::STOCK_PREFIX.'-'.$today.'-');
            $nextTravelerSeq = $this->nextSequenceNumber('fitting_items', 'traveler_number', self::TRAVELER_PREFIX.'-'.$today.'-');
            $nextAutoBasketSeq = $this->nextSequenceNumber('fitting_legacy_stocks', 'basket_code', 'BSK-'.$today.'-');

            $created = [];
            foreach ($validatedRows as $idx => $row) {
                /** @var ProductionPlan $plan */
                $plan = $plans->get($row['production_plan_id']);
                $stockNumber = sprintf('%s-%s-%04d', self::STOCK_PREFIX, $today, $nextStockSeq++);
                $travelerNumber = sprintf('%s-%s-%04d', self::TRAVELER_PREFIX, $today, $nextTravelerSeq++);
                $basketCode = ($row['basket_code'] !== null && $row['basket_code'] !== '')
                    ? $row['basket_code']
                    : sprintf('BSK-%s-%04d', $today, $nextAutoBasketSeq++);

                $unitWeight = $row['unit_weight'] !== null ? (float) $row['unit_weight'] : ($plan->weight !== null ? (float) $plan->weight : null);
                $totalWeight = $unitWeight !== null ? round($unitWeight * $row['qty'], 2) : 0.0;

                $rowIdempotency = ($cleanIdempotencyKey !== null && $idx === 0) ? $cleanIdempotencyKey : null;

                $stock = FittingLegacyStock::create([
                    'stock_number' => $stockNumber,
                    'basket_code' => $basketCode,
                    'active_basket_code' => $basketCode,
                    'production_plan_id' => $plan->id,
                    'production_code' => $plan->code,
                    'item_code' => $row['item_code'] ?? $plan->item_code,
                    'item_name' => $row['item_name'],
                    'aisi' => $row['aisi'],
                    'size' => $row['size'],
                    'heat_number' => $row['heat_number'],
                    'qty' => $row['qty'],
                    'line_number' => $row['line_number'],
                    'unit_weight' => $unitWeight,
                    'opname_date' => $row['opname_date'],
                    'actual_cast_date' => $row['actual_cast_date'],
                    'notes' => $row['notes'],
                    'idempotency_key' => $rowIdempotency,
                    'created_by' => $user->id,
                    'status' => FittingLegacyStock::STATUS_ACTIVE,
                ]);

                $item = FittingItem::create([
                    'origin_type' => FittingItem::ORIGIN_LEGACY_STOCK,
                    'fitting_transfer_id' => null,
                    'lost_wax_kitir_id' => null,
                    'active_kitir_id' => null,
                    'lost_wax_casting_result_id' => null,
                    'legacy_stock_id' => $stock->id,
                    'active_legacy_stock_id' => $stock->id,
                    'production_plan_id' => $plan->id,
                    'traveler_number' => $travelerNumber,
                    'heat_number' => $row['heat_number'],
                    'cast_date' => $row['actual_cast_date'],
                    'production_code' => $plan->code,
                    'item_code' => $row['item_code'] ?? $plan->item_code,
                    'item_name' => $row['item_name'],
                    'customer' => $plan->customer,
                    'line_number' => $row['line_number'],
                    'tree_count' => 1,
                    'qty_transferred' => $row['qty'],
                    'unit_weight_kg' => $unitWeight ?? 0,
                    'total_weight_kg' => $totalWeight,
                    'is_multi_allocation' => false,
                    'current_stage' => FittingItem::STAGE_NETTO_PF,
                    'status' => FittingItem::STATUS_ACTIVE,
                    'notes' => $row['notes'],
                ]);

                $stock->setRelation('fittingItem', $item);
                $stock->setRelation('productionPlan', $plan);
                $created[] = $stock;

                DB::afterCommit(function () use ($item) {
                    try {
                        SyncLegacyFittingItemToMasterDataJob::dispatch($item->id);
                    } catch (\Throwable $e) {
                        // Never block local registration on external KPI queue dispatch error
                    }
                });
            }

            return $created;
        });

        return $createdStocks;
    }

    /**
     * Cancel a legacy stock basket & its issued FittingItem ONLY if no FittingStageExecution exists.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     * @throws InvalidArgumentException
     */
    public function cancelBasket(FittingLegacyStock $stock, User $user, string $reason): FittingLegacyStock
    {
        $this->authService->authorizeLegacyStock($user);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Alasan pembatalan stok legacy wajib diisi.');
        }

        return DB::transaction(function () use ($stock, $user, $cleanReason) {
            $lockedStock = FittingLegacyStock::where('id', $stock->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedStock->status === FittingLegacyStock::STATUS_CANCELLED) {
                throw new InvalidArgumentException("Stok legacy [{$lockedStock->stock_number}] sudah dibatalkan sebelumnya.");
            }

            $lockedItem = FittingItem::where('legacy_stock_id', $lockedStock->id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($lockedItem) {
                if ($lockedItem->stageExecutions()->lockForUpdate()->exists()) {
                    throw new InvalidArgumentException(
                        "Kitir [{$lockedItem->traveler_number}] tidak dapat dibatalkan karena sudah memiliki riwayat scan pada lantai produksi Fitting."
                    );
                }

                $lockedItem->update([
                    'status' => FittingItem::STATUS_CANCELLED,
                    'active_legacy_stock_id' => null,
                    'current_stage' => null,
                    'cancelled_by' => $user->id,
                    'cancelled_at' => Carbon::now(),
                    'cancel_reason' => $cleanReason,
                ]);
            }

            $lockedStock->update([
                'status' => FittingLegacyStock::STATUS_CANCELLED,
                'active_basket_code' => null,
                'cancelled_by' => $user->id,
                'cancelled_at' => Carbon::now(),
                'cancellation_reason' => $cleanReason,
            ]);

            return $lockedStock->fresh(['fittingItem', 'productionPlan', 'creator', 'canceller']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function validateRows(array $rows): array
    {
        $validated = [];
        $seenBaskets = [];

        foreach ($rows as $idx => $raw) {
            $rowNum = $idx + 1;
            $planId = (int) ($raw['production_plan_id'] ?? 0);
            $basketCode = strtoupper(trim((string) ($raw['basket_code'] ?? '')));
            $itemName = trim((string) ($raw['item_name'] ?? ''));
            $heatNumber = strtoupper(trim((string) ($raw['heat_number'] ?? '')));
            $qty = isset($raw['qty']) && is_numeric($raw['qty']) ? (int) $raw['qty'] : 0;
            $lineNumber = isset($raw['line_number']) && is_numeric($raw['line_number']) ? (int) $raw['line_number'] : 0;
            $opnameDateRaw = trim((string) ($raw['opname_date'] ?? ''));
            $castDateRaw = trim((string) ($raw['actual_cast_date'] ?? ''));

            if ($planId <= 0) {
                throw new InvalidArgumentException("Baris #{$rowNum}: Production Plan wajib dipilih.");
            }
            if ($basketCode !== '') {
                if (isset($seenBaskets[$basketCode])) {
                    throw new InvalidArgumentException("Baris #{$rowNum}: Basket Code [{$basketCode}] duplikat dalam satu pengajuan.");
                }
                $seenBaskets[$basketCode] = true;
            }

            if ($itemName === '') {
                throw new InvalidArgumentException("Baris #{$rowNum}: Nama Produk wajib diisi.");
            }
            if ($heatNumber === '') {
                throw new InvalidArgumentException("Baris #{$rowNum}: Heat Number wajib diisi.");
            }
            if ($qty <= 0) {
                throw new InvalidArgumentException("Baris #{$rowNum}: Quantity harus lebih besar dari 0.");
            }
            if (! in_array($lineNumber, FittingItem::VALID_LINE_NUMBERS, true)) {
                throw new InvalidArgumentException("Baris #{$rowNum}: Line Number harus bernilai 1 sampai 4.");
            }
            if ($opnameDateRaw === '') {
                throw new InvalidArgumentException("Baris #{$rowNum}: Tanggal Opname wajib diisi.");
            }

            $opnameDate = Carbon::parse($opnameDateRaw)->format('Y-m-d');
            $actualCastDate = $castDateRaw !== '' ? Carbon::parse($castDateRaw)->format('Y-m-d') : null;

            $unitWeight = (isset($raw['unit_weight']) && $raw['unit_weight'] !== '' && is_numeric($raw['unit_weight']))
                ? (float) $raw['unit_weight']
                : null;
            if ($unitWeight !== null && $unitWeight < 0) {
                throw new InvalidArgumentException("Baris #{$rowNum}: Berat per PCS tidak boleh negatif.");
            }

            $validated[] = [
                'production_plan_id' => $planId,
                'basket_code' => $basketCode !== '' ? $basketCode : null,
                'item_code' => isset($raw['item_code']) && trim((string) $raw['item_code']) !== '' ? trim((string) $raw['item_code']) : null,
                'item_name' => $itemName,
                'aisi' => isset($raw['aisi']) && trim((string) $raw['aisi']) !== '' ? trim((string) $raw['aisi']) : null,
                'size' => isset($raw['size']) && trim((string) $raw['size']) !== '' ? trim((string) $raw['size']) : null,
                'heat_number' => $heatNumber,
                'qty' => $qty,
                'line_number' => $lineNumber,
                'unit_weight' => $unitWeight,
                'opname_date' => $opnameDate,
                'actual_cast_date' => $actualCastDate,
                'notes' => isset($raw['notes']) && trim((string) $raw['notes']) !== '' ? trim((string) $raw['notes']) : null,
            ];
        }

        return $validated;
    }

    protected function nextSequenceNumber(string $table, string $column, string $prefix): int
    {
        $latest = DB::table($table)
            ->where($column, 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc($column)
            ->value($column);

        if (! $latest) {
            return 1;
        }

        $parts = explode('-', (string) $latest);

        return ((int) end($parts)) + 1;
    }
}

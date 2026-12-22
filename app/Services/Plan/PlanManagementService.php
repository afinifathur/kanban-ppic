<?php

namespace App\Services\Plan;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanAuditLog;
use App\Models\ProductionPlanGroup;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PlanManagementService
{
    /**
     * Create a new planning group (or attach if same active group key? No: reject duplicate active group)
     * and persist all validated items atomically.
     *
     * @param  array{date?: ?string, title: string, production_domain: string, target_delivery_date?: ?string, notes?: ?string}  $header
     * @param  array<int, array<string, mixed>>  $rawPlans
     * @return array<string, mixed>
     */
    public function createPlanWithItems(array $header, array $rawPlans, User $user): array
    {
        $cleanTitle = trim((string) ($header['title'] ?? ''));
        if ($cleanTitle === '') {
            throw new InvalidArgumentException('Judul Rencana wajib diisi.');
        }

        $planDate = ! empty($header['date'])
            ? Carbon::parse((string) $header['date'])->format('Y-m-d')
            : now()->format('Y-m-d');

        $productionDomain = (string) ($header['production_domain'] ?? '');
        $productScope = $user->product_scope ? (string) $user->product_scope : null;
        $originType = strtoupper(trim((string) ($header['origin_type'] ?? ProductionPlan::ORIGIN_NORMAL)));

        if (! in_array($originType, [ProductionPlan::ORIGIN_NORMAL, ProductionPlan::ORIGIN_LEGACY_STOCK], true)) {
            throw new InvalidArgumentException('Tipe asal rencana (origin_type) tidak valid.');
        }

        if ($originType === ProductionPlan::ORIGIN_LEGACY_STOCK && $productionDomain !== ProductionPlan::DOMAIN_LOST_WAX) {
            throw new InvalidArgumentException('Penanda Stok Lama (Legacy Stock) hanya diperbolehkan untuk domain Lost Wax.');
        }

        $validation = $this->validateBatchRows($rawPlans);
        if (! empty($validation['errors'])) {
            return [
                'success' => false,
                'errors' => $validation['errors'],
                'total_submitted' => count($rawPlans),
            ];
        }

        $validatedPlans = $validation['validated'];
        $activeKey = ProductionPlanGroup::computeActiveGroupKey($planDate, $cleanTitle, $productionDomain, $productScope, $originType);

        try {
            $result = DB::transaction(function () use ($header, $cleanTitle, $planDate, $productionDomain, $productScope, $originType, $activeKey, $validatedPlans, $user) {
                $existingActive = ProductionPlanGroup::where('active_group_key', $activeKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingActive) {
                    throw new InvalidArgumentException(
                        "Kelompok rencana [{$cleanTitle}] pada tanggal {$planDate} sudah ada. Gunakan fitur Tambah Item pada kelompok tersebut."
                    );
                }

                $group = ProductionPlanGroup::create([
                    'title' => $cleanTitle,
                    'plan_date' => $planDate,
                    'production_domain' => $productionDomain,
                    'product_scope' => $productScope,
                    'origin_type' => $originType,
                    'target_delivery_date' => $header['target_delivery_date'] ?? null,
                    'notes' => $header['notes'] ?? null,
                    'active_group_key' => $activeKey,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);

                $items = $this->insertItemsIntoGroup($group, $validatedPlans, $user, 'Pembuatan rencana baru');

                return [
                    'success' => true,
                    'group' => $group,
                    'items' => $items,
                    'processed' => count($items),
                ];
            });
        } catch (QueryException $e) {
            if ($this->isActiveGroupKeyCollision($e)) {
                throw new InvalidArgumentException(
                    "Kelompok rencana [{$cleanTitle}] pada tanggal {$planDate} baru saja dibuat oleh pengguna lain."
                );
            }
            throw $e;
        }

        return $result;
    }

    /**
     * Add new Production Codes to an existing active planning group.
     * Uses group->plan_date for production_plans.created_at and actual now() for audit acted_at.
     *
     * @param  array<int, array<string, mixed>>  $rawPlans
     * @return array<string, mixed>
     */
    public function addItemsToExistingGroup(
        ProductionPlanGroup $group,
        array $rawPlans,
        User $user,
        ?string $reason = null
    ): array {
        $validation = $this->validateBatchRows($rawPlans);
        if (! empty($validation['errors'])) {
            return [
                'success' => false,
                'errors' => $validation['errors'],
                'total_submitted' => count($rawPlans),
            ];
        }

        $validatedPlans = $validation['validated'];

        return DB::transaction(function () use ($group, $validatedPlans, $user, $reason) {
            $lockedGroup = ProductionPlanGroup::withTrashed()
                ->whereKey($group->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedGroup->trashed()) {
                throw new InvalidArgumentException('Tidak dapat menambahkan item ke kelompok rencana yang sudah diarsipkan.');
            }

            if ($user->hasRole('ppic') && $lockedGroup->product_scope !== $user->product_scope) {
                throw new InvalidArgumentException('Product scope pengguna tidak sesuai dengan kelompok rencana tujuan.');
            }

            $items = $this->insertItemsIntoGroup(
                $lockedGroup,
                $validatedPlans,
                $user,
                trim((string) $reason) !== '' ? trim((string) $reason) : 'Penambahan item ke rencana existing'
            );

            return [
                'success' => true,
                'group' => $lockedGroup,
                'items' => $items,
                'processed' => count($items),
            ];
        });
    }

    /**
     * Atomically transfer one or more ProductionPlan items to another active group in the same domain and scope.
     * Preserves production_plans.id and created_at, synchronizes title, and writes immutable audit logs.
     *
     * @param  array<int, int|string>  $rawPlanIds
     * @return array{batch_uuid: string, moved_count: int, target_group: ProductionPlanGroup}
     */
    public function transferItems(
        array $rawPlanIds,
        ProductionPlanGroup $targetGroup,
        User $user,
        string $reason,
        ?ProductionPlanGroup $expectedSourceGroup = null
    ): array {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Alasan pemindahan kode produksi wajib diisi.');
        }

        $planIds = array_values(array_unique(array_filter(array_map('intval', $rawPlanIds), fn (int $id) => $id > 0)));
        if (empty($planIds)) {
            throw new InvalidArgumentException('Minimal satu kode produksi harus dipilih untuk dipindahkan.');
        }
        sort($planIds, SORT_NUMERIC);

        return DB::transaction(function () use ($planIds, $targetGroup, $user, $cleanReason, $expectedSourceGroup) {
            $lockedTarget = ProductionPlanGroup::withTrashed()
                ->whereKey($targetGroup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTarget->trashed()) {
                throw new InvalidArgumentException('Kelompok tujuan sudah diarsipkan dan tidak dapat menerima pemindahan.');
            }

            if ($user->hasRole('ppic') && $lockedTarget->product_scope !== $user->product_scope) {
                throw new InvalidArgumentException('Tidak dapat memindahkan item ke kelompok di luar product scope Anda.');
            }

            $items = ProductionPlan::whereIn('id', $planIds)
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            if ($items->count() !== count($planIds)) {
                throw new InvalidArgumentException('Sebagian kode produksi yang dipilih tidak ditemukan.');
            }

            $sourceGroupIds = $items->pluck('plan_group_id')
                ->filter()
                ->map(fn ($v) => (int) $v)
                ->unique()
                ->reject(fn (int $id) => $id === (int) $lockedTarget->id)
                ->sort()
                ->values()
                ->all();

            $sourceGroups = ! empty($sourceGroupIds)
                ? ProductionPlanGroup::withTrashed()
                    ->whereIn('id', $sourceGroupIds)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            foreach ($items as $item) {
                if ($expectedSourceGroup !== null && (int) $item->plan_group_id !== (int) $expectedSourceGroup->id) {
                    throw new InvalidArgumentException("Kode Produksi [{$item->code}] bukan anggota kelompok asal [{$expectedSourceGroup->title}].");
                }

                if ((int) $item->plan_group_id === (int) $lockedTarget->id) {
                    throw new InvalidArgumentException("Kode Produksi [{$item->code}] sudah berada di kelompok tujuan.");
                }

                $srcGroup = $item->plan_group_id ? $sourceGroups->get((int) $item->plan_group_id) : null;
                if ($srcGroup && $srcGroup->trashed()) {
                    throw new InvalidArgumentException("Kelompok asal untuk [{$item->code}] sudah diarsipkan.");
                }

                if ($item->is_closed) {
                    throw new InvalidArgumentException("Kode Produksi [{$item->code}] berstatus CLOSED dan tidak boleh dipindahkan melalui alur normal.");
                }

                if ($item->production_domain !== $lockedTarget->production_domain) {
                    throw new InvalidArgumentException("Kode Produksi [{$item->code}] tidak dapat dipindahkan lintas domain produksi.");
                }

                if ($item->product_scope !== $lockedTarget->product_scope) {
                    throw new InvalidArgumentException("Kode Produksi [{$item->code}] tidak dapat dipindahkan lintas product scope.");
                }

                $itemOrigin = $item->origin_type ?: ProductionPlan::ORIGIN_NORMAL;
                $targetOrigin = $lockedTarget->origin_type ?: ProductionPlan::ORIGIN_NORMAL;
                if ($itemOrigin !== $targetOrigin) {
                    throw new InvalidArgumentException("Kode Produksi [{$item->code}] tidak dapat dipindahkan lintas tipe kelompok (NORMAL vs LEGACY_STOCK).");
                }
            }

            $batchUuid = (string) Str::uuid();
            $actedAt = Carbon::now();

            foreach ($items as $item) {
                $fromGroupId = $item->plan_group_id ? (int) $item->plan_group_id : null;
                $fromTitle = $item->title;

                // Preserve production_plans.id and created_at strictly
                $item->timestamps = false;
                $item->plan_group_id = $lockedTarget->id;
                $item->title = $lockedTarget->title;
                $item->save();

                ProductionPlanAuditLog::create([
                    'batch_uuid' => $batchUuid,
                    'action' => ProductionPlanAuditLog::ACTION_TRANSFER,
                    'production_plan_id' => $item->id,
                    'code_snapshot' => $item->code,
                    'qty_planned_snapshot' => (int) $item->qty_planned,
                    'from_group_id' => $fromGroupId,
                    'from_title_snapshot' => $fromTitle,
                    'to_group_id' => $lockedTarget->id,
                    'to_title_snapshot' => $lockedTarget->title,
                    'reason' => $cleanReason,
                    'metadata' => [
                        'production_domain' => $item->production_domain,
                        'product_scope' => $item->product_scope,
                    ],
                    'acted_by' => $user->id,
                    'acted_by_name_snapshot' => $user->name,
                    'acted_at' => $actedAt,
                ]);
            }

            return [
                'batch_uuid' => $batchUuid,
                'moved_count' => $items->count(),
                'target_group' => $lockedTarget,
            ];
        });
    }

    /**
     * Rename a single planning group and synchronize production_plans.title for its members only.
     */
    public function renameGroup(
        ProductionPlanGroup $group,
        string $newTitle,
        User $user,
        ?string $reason = null
    ): ProductionPlanGroup {
        $cleanTitle = trim($newTitle);
        if ($cleanTitle === '') {
            throw new InvalidArgumentException('Judul Rencana baru wajib diisi.');
        }

        try {
            return DB::transaction(function () use ($group, $cleanTitle, $user, $reason) {
                $locked = ProductionPlanGroup::withTrashed()
                    ->whereKey($group->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->trashed()) {
                    throw new InvalidArgumentException('Kelompok yang sudah diarsipkan tidak dapat diubah judulnya.');
                }

                $oldTitle = $locked->title;
                $planDateStr = $locked->plan_date->format('Y-m-d');
                $newKey = ProductionPlanGroup::computeActiveGroupKey(
                    $planDateStr,
                    $cleanTitle,
                    $locked->production_domain,
                    $locked->product_scope,
                    $locked->origin_type ?: ProductionPlan::ORIGIN_NORMAL
                );

                $conflict = ProductionPlanGroup::where('active_group_key', $newKey)
                    ->where('id', '!=', $locked->id)
                    ->lockForUpdate()
                    ->first();

                if ($conflict) {
                    throw new InvalidArgumentException(
                        "Judul [{$cleanTitle}] sudah digunakan oleh kelompok aktif lain pada tanggal {$planDateStr}."
                    );
                }

                $locked->update([
                    'title' => $cleanTitle,
                    'active_group_key' => $newKey,
                    'updated_by' => $user->id,
                ]);

                ProductionPlan::where('plan_group_id', $locked->id)
                    ->update(['title' => $cleanTitle]);

                ProductionPlanAuditLog::create([
                    'batch_uuid' => (string) Str::uuid(),
                    'action' => ProductionPlanAuditLog::ACTION_RENAME_GROUP,
                    'production_plan_id' => null,
                    'from_group_id' => $locked->id,
                    'from_title_snapshot' => $oldTitle,
                    'to_group_id' => $locked->id,
                    'to_title_snapshot' => $cleanTitle,
                    'reason' => trim((string) $reason) !== '' ? trim((string) $reason) : 'Perubahan judul rencana',
                    'metadata' => [
                        'plan_date' => $planDateStr,
                        'production_domain' => $locked->production_domain,
                        'product_scope' => $locked->product_scope,
                    ],
                    'acted_by' => $user->id,
                    'acted_by_name_snapshot' => $user->name,
                    'acted_at' => Carbon::now(),
                ]);

                return $locked->fresh();
            });
        } catch (QueryException $e) {
            if ($this->isActiveGroupKeyCollision($e)) {
                throw new InvalidArgumentException("Judul [{$cleanTitle}] sudah digunakan oleh kelompok aktif lain.");
            }
            throw $e;
        }
    }

    /**
     * Delete an unused ProductionPlan item after checking all operational guards (including Fitting),
     * writing an immutable audit log before deleting.
     */
    public function deleteItem(ProductionPlan $plan, User $user, string $reason): void
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Alasan penghapusan kode produksi wajib diisi.');
        }

        DB::transaction(function () use ($plan, $user, $cleanReason) {
            $locked = ProductionPlan::whereKey($plan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->is_closed) {
                throw new InvalidArgumentException('Tidak bisa menghapus rencana yang sudah ditutup.');
            }

            if ($locked->printOrderLines()->exists()) {
                throw new InvalidArgumentException('Tidak bisa menghapus rencana yang sudah memiliki SPK cetak.');
            }

            if ($locked->castingOrderLines()->exists() || $locked->sandCastingResultLines()->exists()) {
                throw new InvalidArgumentException('Tidak bisa menghapus rencana yang sudah memiliki Perintah Cor atau Hasil Cor.');
            }

            if ($locked->items()->exists()) {
                throw new InvalidArgumentException('Tidak bisa menghapus rencana yang sudah memiliki data produksi.');
            }

            if ($locked->fittingItems()->exists() || $locked->fittingItemAllocations()->exists()) {
                throw new InvalidArgumentException('Tidak bisa menghapus rencana yang sudah memiliki transaksi Fitting (PFKTR / Alokasi).');
            }

            $group = $locked->plan_group_id
                ? ProductionPlanGroup::withTrashed()->find($locked->plan_group_id)
                : null;

            ProductionPlanAuditLog::create([
                'batch_uuid' => (string) Str::uuid(),
                'action' => ProductionPlanAuditLog::ACTION_DELETE_ITEM,
                'production_plan_id' => $locked->id,
                'code_snapshot' => $locked->code,
                'qty_planned_snapshot' => (int) $locked->qty_planned,
                'from_group_id' => $group?->id,
                'from_title_snapshot' => $group?->title ?? $locked->title,
                'to_group_id' => null,
                'to_title_snapshot' => null,
                'reason' => $cleanReason,
                'metadata' => [
                    'item_code' => $locked->item_code,
                    'item_name' => $locked->item_name,
                    'po_number' => $locked->po_number,
                    'customer' => $locked->customer,
                    'production_domain' => $locked->production_domain,
                    'product_scope' => $locked->product_scope,
                ],
                'acted_by' => $user->id,
                'acted_by_name_snapshot' => $user->name,
                'acted_at' => Carbon::now(),
            ]);

            $locked->delete();
        });
    }

    /**
     * Soft-delete (archive) an empty planning group and clear its active_group_key.
     */
    public function archiveGroup(ProductionPlanGroup $group, User $user, string $reason): ProductionPlanGroup
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Alasan pengarsipan kelompok rencana wajib diisi.');
        }

        return DB::transaction(function () use ($group, $user, $cleanReason) {
            $locked = ProductionPlanGroup::withTrashed()
                ->whereKey($group->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->trashed()) {
                throw new InvalidArgumentException('Kelompok rencana sudah diarsipkan sebelumnya.');
            }

            $itemCount = ProductionPlan::where('plan_group_id', $locked->id)->count();
            if ($itemCount > 0) {
                throw new InvalidArgumentException(
                    "Kelompok rencana masih memiliki {$itemCount} Production Code. Pindahkan atau hapus item terlebih dahulu sebelum mengarsipkan."
                );
            }

            $locked->update([
                'active_group_key' => null,
                'archived_by' => $user->id,
                'archived_reason' => $cleanReason,
                'updated_by' => $user->id,
            ]);
            $locked->delete();

            ProductionPlanAuditLog::create([
                'batch_uuid' => (string) Str::uuid(),
                'action' => ProductionPlanAuditLog::ACTION_ARCHIVE_GROUP,
                'production_plan_id' => null,
                'from_group_id' => $locked->id,
                'from_title_snapshot' => $locked->title,
                'to_group_id' => null,
                'to_title_snapshot' => null,
                'reason' => $cleanReason,
                'metadata' => [
                    'plan_date' => $locked->plan_date->format('Y-m-d'),
                    'production_domain' => $locked->production_domain,
                    'product_scope' => $locked->product_scope,
                ],
                'acted_by' => $user->id,
                'acted_by_name_snapshot' => $user->name,
                'acted_at' => Carbon::now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Restore an archived planning group if no other active group holds the same active_group_key.
     */
    public function restoreGroup(ProductionPlanGroup $group, User $user, ?string $reason = null): ProductionPlanGroup
    {
        try {
            return DB::transaction(function () use ($group, $user, $reason) {
                $locked = ProductionPlanGroup::withTrashed()
                    ->whereKey($group->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->trashed()) {
                    throw new InvalidArgumentException('Kelompok rencana tidak berstatus arsip.');
                }

                $planDateStr = $locked->plan_date->format('Y-m-d');
                $key = ProductionPlanGroup::computeActiveGroupKey(
                    $planDateStr,
                    $locked->title,
                    $locked->production_domain,
                    $locked->product_scope,
                    $locked->origin_type ?: ProductionPlan::ORIGIN_NORMAL
                );

                $conflict = ProductionPlanGroup::where('active_group_key', $key)
                    ->where('id', '!=', $locked->id)
                    ->lockForUpdate()
                    ->first();

                if ($conflict) {
                    throw new InvalidArgumentException(
                        "Tidak dapat memulihkan kelompok [{$locked->title}] karena sudah ada kelompok aktif lain dengan identitas yang sama."
                    );
                }

                $locked->restore();
                $locked->update([
                    'active_group_key' => $key,
                    'archived_by' => null,
                    'archived_reason' => null,
                    'updated_by' => $user->id,
                ]);

                ProductionPlanAuditLog::create([
                    'batch_uuid' => (string) Str::uuid(),
                    'action' => ProductionPlanAuditLog::ACTION_RESTORE_GROUP,
                    'production_plan_id' => null,
                    'from_group_id' => $locked->id,
                    'from_title_snapshot' => $locked->title,
                    'to_group_id' => $locked->id,
                    'to_title_snapshot' => $locked->title,
                    'reason' => trim((string) $reason) !== '' ? trim((string) $reason) : 'Pemulihan kelompok rencana dari arsip',
                    'metadata' => [
                        'plan_date' => $planDateStr,
                        'production_domain' => $locked->production_domain,
                        'product_scope' => $locked->product_scope,
                    ],
                    'acted_by' => $user->id,
                    'acted_by_name_snapshot' => $user->name,
                    'acted_at' => Carbon::now(),
                ]);

                return $locked->fresh();
            });
        } catch (QueryException $e) {
            if ($this->isActiveGroupKeyCollision($e)) {
                throw new InvalidArgumentException('Tidak dapat memulihkan kelompok karena konflik dengan kelompok aktif lain.');
            }
            throw $e;
        }
    }

    /**
     * Validate Handsontable batch rows (Pass 1 + Pass 2, all-or-nothing).
     *
     * @param  array<int, array<string, mixed>>  $rawPlans
     * @return array{validated: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
     */
    protected function validateBatchRows(array $rawPlans): array
    {
        $errors = [];
        $validatedPlans = [];
        $seenBatchCodes = [];

        foreach ($rawPlans as $index => $rawPlan) {
            $rowNumber = $rawPlan['row_number'] ?? ($index + 1);
            $rawCode = $rawPlan['code'] ?? '';
            $normalizedCode = strtoupper(trim((string) $rawCode));

            $itemCode = isset($rawPlan['item_code']) ? trim((string) $rawPlan['item_code']) : '';
            $itemName = isset($rawPlan['item_name']) ? trim((string) $rawPlan['item_name']) : '';
            $poNumber = isset($rawPlan['po_number']) ? trim((string) $rawPlan['po_number']) : '';
            $qtyPlannedRaw = $rawPlan['qty_planned'] ?? null;
            $lineNumberRaw = $rawPlan['line_number'] ?? null;
            $customer = isset($rawPlan['customer']) ? trim((string) $rawPlan['customer']) : null;
            $aisi = isset($rawPlan['aisi']) ? trim((string) $rawPlan['aisi']) : null;
            $size = isset($rawPlan['size']) ? trim((string) $rawPlan['size']) : null;
            $weight = (isset($rawPlan['weight']) && $rawPlan['weight'] !== '' && is_numeric($rawPlan['weight'])) ? (float) $rawPlan['weight'] : null;
            $poQty = (isset($rawPlan['po_quantity']) && $rawPlan['po_quantity'] !== '' && is_numeric($rawPlan['po_quantity'])) ? (int) $rawPlan['po_quantity'] : null;

            $rowHasError = false;

            if ($normalizedCode === '') {
                $errors[] = ['row' => $rowNumber, 'code' => null, 'reason' => 'Kode Produksi (Code) wajib diisi.'];
                $rowHasError = true;
            }
            if ($itemCode === '') {
                $errors[] = ['row' => $rowNumber, 'code' => $normalizedCode ?: null, 'reason' => 'Item Code wajib diisi.'];
                $rowHasError = true;
            }
            if ($itemName === '') {
                $errors[] = ['row' => $rowNumber, 'code' => $normalizedCode ?: null, 'reason' => 'Item Name wajib diisi.'];
                $rowHasError = true;
            }
            if ($poNumber === '') {
                $errors[] = ['row' => $rowNumber, 'code' => $normalizedCode ?: null, 'reason' => 'P.O. Number wajib diisi.'];
                $rowHasError = true;
            }
            if ($qtyPlannedRaw === null || $qtyPlannedRaw === '' || ! is_numeric($qtyPlannedRaw) || (int) $qtyPlannedRaw <= 0) {
                $errors[] = ['row' => $rowNumber, 'code' => $normalizedCode ?: null, 'reason' => 'Qty Planned wajib berupa angka lebih dari 0.'];
                $rowHasError = true;
            }

            $lineNumber = (int) filter_var((string) $lineNumberRaw, FILTER_SANITIZE_NUMBER_INT);
            if ($lineNumber <= 0) {
                $lineNumber = $index + 1;
            }

            if ($normalizedCode !== '') {
                if (isset($seenBatchCodes[$normalizedCode])) {
                    $errors[] = [
                        'row' => $rowNumber,
                        'code' => $normalizedCode,
                        'reason' => "Kode Produksi '{$normalizedCode}' duplikat di dalam batch ini (sama dengan Baris {$seenBatchCodes[$normalizedCode]}).",
                    ];
                    $rowHasError = true;
                } else {
                    $seenBatchCodes[$normalizedCode] = $rowNumber;
                }
            }

            if (! $rowHasError) {
                $validatedPlans[] = [
                    'row_number' => $rowNumber,
                    'code' => $normalizedCode,
                    'item_code' => $itemCode,
                    'item_name' => $itemName,
                    'aisi' => $aisi,
                    'size' => $size,
                    'weight' => $weight,
                    'po_number' => $poNumber,
                    'po_quantity' => $poQty,
                    'qty_planned' => (int) $qtyPlannedRaw,
                    'line_number' => $lineNumber,
                    'customer' => $customer,
                ];
            }
        }

        $distinctCodes = array_keys($seenBatchCodes);
        if (! empty($distinctCodes)) {
            $existingPlans = ProductionPlan::whereIn('code', $distinctCodes)
                ->get(['id', 'code', 'title', 'po_number', 'item_code', 'item_name', 'customer', 'created_at', 'production_domain', 'product_scope']);

            if ($existingPlans->isNotEmpty()) {
                $existingGrouped = $existingPlans->groupBy(fn ($p) => strtoupper(trim((string) $p->code)));

                foreach ($validatedPlans as $vPlan) {
                    $c = $vPlan['code'];
                    if ($existingGrouped->has($c)) {
                        $matches = $existingGrouped->get($c);
                        $firstMatch = $matches->first();
                        $matchCount = $matches->count();

                        $details = "ID: {$firstMatch->id}, PO: {$firstMatch->po_number}, Item: {$firstMatch->item_code}";
                        if ($firstMatch->created_at) {
                            $details .= ', Tgl: '.$firstMatch->created_at->format('Y-m-d');
                        }
                        if ($matchCount > 1) {
                            $details .= " dan {$matchCount} data historis lainnya";
                        }

                        $errors[] = [
                            'row' => $vPlan['row_number'],
                            'code' => $c,
                            'reason' => "Kode Produksi '{$c}' sudah terdaftar di sistem ({$details}).",
                        ];
                    }
                }
            }
        }

        if (! empty($errors)) {
            usort($errors, fn ($a, $b) => ($a['row'] ?? 0) <=> ($b['row'] ?? 0));
        }

        return [
            'validated' => $validatedPlans,
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $validatedPlans
     * @return array<int, ProductionPlan>
     */
    protected function insertItemsIntoGroup(
        ProductionPlanGroup $group,
        array $validatedPlans,
        User $user,
        string $reason
    ): array {
        $batchUuid = (string) Str::uuid();
        $actedAt = Carbon::now();
        $planTimestamp = $group->plan_date->format('Y-m-d').' '.$actedAt->format('H:i:s');
        $createdItems = [];

        foreach ($validatedPlans as $plan) {
            $created = ProductionPlan::create([
                'code' => $plan['code'],
                'title' => $group->title,
                'plan_group_id' => $group->id,
                'item_code' => $plan['item_code'],
                'item_name' => $plan['item_name'],
                'aisi' => $plan['aisi'],
                'size' => $plan['size'],
                'weight' => $plan['weight'],
                'po_number' => $plan['po_number'],
                'po_quantity' => $plan['po_quantity'],
                'qty_planned' => $plan['qty_planned'],
                'qty_remaining' => $plan['qty_planned'],
                'line_number' => $plan['line_number'],
                'customer' => $plan['customer'],
                'product_scope' => $group->product_scope,
                'production_domain' => $group->production_domain,
                'origin_type' => $group->origin_type ?: ProductionPlan::ORIGIN_NORMAL,
                'status' => 'planning',
                'created_at' => $planTimestamp,
                'updated_at' => $planTimestamp,
            ]);

            ProductionPlanAuditLog::create([
                'batch_uuid' => $batchUuid,
                'action' => ProductionPlanAuditLog::ACTION_ADD_ITEM,
                'production_plan_id' => $created->id,
                'code_snapshot' => $created->code,
                'qty_planned_snapshot' => (int) $created->qty_planned,
                'from_group_id' => null,
                'from_title_snapshot' => null,
                'to_group_id' => $group->id,
                'to_title_snapshot' => $group->title,
                'reason' => $reason,
                'metadata' => [
                    'row_number' => $plan['row_number'],
                    'production_domain' => $group->production_domain,
                    'product_scope' => $group->product_scope,
                ],
                'acted_by' => $user->id,
                'acted_by_name_snapshot' => $user->name,
                'acted_at' => $actedAt,
            ]);

            $createdItems[] = $created;
        }

        return $createdItems;
    }

    protected function isActiveGroupKeyCollision(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        $isUnique = $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'unique constraint failed');

        return $isUnique && (str_contains($message, 'active_group_key') || str_contains($message, 'uk_ppg_active_group_key'));
    }
}

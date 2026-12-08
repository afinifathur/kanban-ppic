<?php

namespace App\Services\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxLayerControlReportLayer;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LayerControlReportService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const MAX_REPORT_NUMBER_RETRIES = 3;

    public const LAYER_STAGES = [
        1 => 'layer_1',
        2 => 'layer_2',
        3 => 'layer_3',
        4 => 'layer_4',
        5 => 'layer_5',
        6 => 'layer_6',
        7 => 'layer_7',
    ];

    /**
     * Canonical Lost Wax stage order aligned with LostWaxProductionReportService.
     */
    public const STAGE_ORDER = [
        'cetak' => 1,
        'assembly' => 2,
        'rangkai' => 2,
        'sebelum_scan' => 2,
        'layer_1' => 3,
        'layer_2' => 4,
        'layer_3' => 5,
        'layer_4' => 6,
        'layer_5' => 7,
        'layer_6' => 8,
        'layer_7' => 9,
        'oven' => 10,
        'siap_cor' => 11,
        'cor' => 12,
    ];

    /**
     * Retrieve valid (result = success, non-void) Layer 1-7 scan events for a tree, keyed by stage.
     *
     * @return Collection<string, LostWaxScanEvent>
     */
    public function getValidLayerEvents(LostWaxTree $tree): Collection
    {
        $events = LostWaxScanEvent::with('operator')
            ->where('tree_id', $tree->id)
            ->whereIn('stage', array_values(self::LAYER_STAGES))
            ->where('result', 'success')
            ->whereDoesntHave('void')
            ->orderBy('scanned_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $byStage = collect();
        foreach ($events as $event) {
            if (! $byStage->has($event->stage)) {
                $byStage->put($event->stage, $event);
            }
        }

        return $byStage;
    }

    /**
     * Retrieve the first valid Layer 1 scan timestamp for a tree.
     */
    public function getFirstValidLayer1Timestamp(LostWaxTree $tree): ?Carbon
    {
        $event = LostWaxScanEvent::where('tree_id', $tree->id)
            ->where('stage', 'layer_1')
            ->where('result', 'success')
            ->whereDoesntHave('void')
            ->orderBy('scanned_at', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        return $event?->scanned_at ? Carbon::parse($event->scanned_at, self::TIMEZONE) : null;
    }

    /**
     * Calculate active (non-void) defect quantities grouped by normalized stage and post_siap_cor context.
     *
     * @return array{by_stage: array<string, int>, total_defect_qty: int}
     */
    public function getActiveDefectsSummary(LostWaxTree $tree): array
    {
        $defects = $tree->relationLoaded('activeDefects')
            ? $tree->activeDefects
            : $tree->activeDefects()->get();

        $byStage = [];
        $totalDefectQty = 0;

        foreach ($defects as $defect) {
            $qty = (int) $defect->defect_qty;
            $totalDefectQty += $qty;

            $context = strtolower(trim((string) ($defect->defect_context ?? 'pre_siap_cor')));
            if ($context === 'post_siap_cor') {
                // Post-Siap Cor defects occur after Layer 7 (at Oven/Siap Cor) and must not reduce Layer 1-7
                $byStage['post_siap_cor'] = ($byStage['post_siap_cor'] ?? 0) + $qty;

                continue;
            }

            $stage = strtolower(trim((string) $defect->stage));
            if ($stage === '' || ! array_key_exists($stage, self::STAGE_ORDER)) {
                throw new InvalidArgumentException("Stage defect '{$defect->stage}' pada barcode [{$tree->barcode}] tidak dikenali.");
            }

            $byStage[$stage] = ($byStage[$stage] ?? 0) + $qty;
        }

        return [
            'by_stage' => $byStage,
            'total_defect_qty' => $totalDefectQty,
        ];
    }

    /**
     * Calculate historical remaining quantities for Layer 1-7 and Isi quantity (original tree quantity).
     *
     * @return array{
     *     original_qty: int,
     *     total_defect_qty: int,
     *     isi_qty: int,
     *     layers: array<int, int>
     * }
     */
    public function calculateLayerQuantities(LostWaxTree $tree): array
    {
        $originalQty = (int) $tree->quantity;
        $defectSummary = $this->getActiveDefectsSummary($tree);
        $defectsByStage = $defectSummary['by_stage'];

        $layerQtys = [];
        foreach (self::LAYER_STAGES as $layerNum => $layerStage) {
            $layerOrder = self::STAGE_ORDER[$layerStage];
            $cumulativeDefects = 0;

            foreach ($defectsByStage as $defectStage => $qty) {
                if ($defectStage === 'post_siap_cor') {
                    continue;
                }
                $defectOrder = self::STAGE_ORDER[$defectStage];
                if ($defectOrder <= $layerOrder) {
                    $cumulativeDefects += $qty;
                }
            }

            $layerQtys[$layerNum] = max(0, $originalQty - $cumulativeDefects);
        }

        return [
            'original_qty' => $originalQty,
            'total_defect_qty' => $defectSummary['total_defect_qty'],
            'isi_qty' => $originalQty,
            'layers' => $layerQtys,
        ];
    }

    /**
     * Build product allocation snapshot for a physical tree without duplicating Tanjek or physical qty.
     *
     * @return array{
     *     production_code_snapshot: string,
     *     product_category: string,
     *     fitting_pcs: int,
     *     flange_pcs: int,
     *     allocations: array<int, array<string, mixed>>
     * }
     */
    public function buildAllocationsSnapshot(LostWaxTree $tree): array
    {
        $allocations = $tree->relationLoaded('allocations')
            ? $tree->allocations
            : $tree->allocations()->with('printOrderLine.productionPlan')->orderBy('id', 'asc')->get();

        if ($allocations->isNotEmpty()) {
            $snapshotList = [];
            $codes = [];
            $categories = [];
            $fittingPcs = 0;
            $flangePcs = 0;

            foreach ($allocations as $alloc) {
                $line = $alloc->printOrderLine;
                $plan = $line?->productionPlan;
                $code = trim((string) ($plan?->code ?? $line?->code ?? '-'));
                if ($code !== '' && $code !== '-') {
                    $codes[] = $code;
                }

                $allocCategory = $this->resolveCategoryFromScope($plan?->product_scope, $tree);
                if ($allocCategory === 'OTHER') {
                    throw new InvalidArgumentException("Alokasi [{$code}] pada barcode [{$tree->barcode}] tidak dapat diklasifikasikan sebagai Fitting atau Flange.");
                }

                $allocQty = (int) $alloc->allocated_qty;
                $categories[] = $allocCategory;
                if ($allocCategory === 'FITTING') {
                    $fittingPcs += $allocQty;
                } elseif ($allocCategory === 'FLANGE') {
                    $flangePcs += $allocQty;
                }

                $snapshotList[] = [
                    'print_order_line_id' => $alloc->lost_wax_print_order_line_id,
                    'production_plan_id' => $plan?->id,
                    'production_code' => $code,
                    'product_category' => $allocCategory,
                    'allocated_qty' => $allocQty,
                    'item_name' => $plan?->item_name ?? $line?->item_name ?? '-',
                    'aisi' => $line?->aisi,
                    'size' => $line?->size ?? $plan?->size,
                ];
            }

            $uniqueCodes = array_values(array_unique($codes));
            $uniqueCats = array_values(array_unique($categories));
            $treeCategory = count($uniqueCats) === 1 ? $uniqueCats[0] : 'MIXED';

            return [
                'production_code_snapshot' => ! empty($uniqueCodes) ? implode(', ', $uniqueCodes) : '-',
                'product_category' => $treeCategory,
                'fitting_pcs' => $fittingPcs,
                'flange_pcs' => $flangePcs,
                'allocations' => $snapshotList,
            ];
        }

        $singleCode = trim((string) ($tree->getSourceCode() ?? '-'));
        $singleCategory = $this->resolveCategoryFromScope($tree->printOrderLine?->productionPlan?->product_scope, $tree);
        if ($singleCategory === 'OTHER') {
            throw new InvalidArgumentException("Kategori produk untuk barcode [{$tree->barcode}] tidak dapat diklasifikasikan sebagai Fitting atau Flange.");
        }

        $qty = (int) $tree->quantity;

        return [
            'production_code_snapshot' => $singleCode !== '' ? $singleCode : '-',
            'product_category' => $singleCategory,
            'fitting_pcs' => $singleCategory === 'FITTING' ? $qty : 0,
            'flange_pcs' => $singleCategory === 'FLANGE' ? $qty : 0,
            'allocations' => [
                [
                    'print_order_line_id' => $tree->lost_wax_print_order_line_id,
                    'production_plan_id' => $tree->printOrderLine?->production_plan_id ?? $tree->production_plan_id,
                    'production_code' => $singleCode !== '' ? $singleCode : '-',
                    'product_category' => $singleCategory,
                    'allocated_qty' => $qty,
                    'item_name' => $tree->getSourceProduct() ?? '-',
                    'aisi' => $tree->getSourceAisi(),
                    'size' => $tree->getSourceSize(),
                ],
            ],
        ];
    }

    /**
     * Resolve product category (FITTING, FLANGE, OTHER) from ProductionPlan product_scope or legacy family_code.
     */
    protected function resolveCategoryFromScope(?string $rawScope, LostWaxTree $tree): string
    {
        $scope = strtoupper(trim((string) $rawScope));

        if (str_contains($scope, 'FITTING')) {
            return 'FITTING';
        }
        if (str_contains($scope, 'FLANGE')) {
            return 'FLANGE';
        }

        $familyCode = trim((string) ($tree->family_code ?? $tree->workOrder?->family_code ?? ''));
        if (in_array($familyCode, ['1', '2'], true)) {
            return 'FITTING';
        }
        if (in_array($familyCode, ['3', '4', '6'], true)) {
            return 'FLANGE';
        }

        return 'OTHER';
    }

    /**
     * Atomically validate, calculate, and persist an immutable Layer Control Report snapshot.
     *
     * @param  array<int|string>  $rawTreeIds
     *
     * @throws InvalidArgumentException
     */
    public function confirmReport(
        int $rackId,
        string $entryDate,
        array $rawTreeIds,
        User $user,
        ?string $idempotencyKey = null
    ): LostWaxLayerControlReport {
        $treeIds = array_values(array_unique(array_filter(array_map('intval', $rawTreeIds), fn (int $id) => $id > 0)));
        if (empty($treeIds)) {
            throw new InvalidArgumentException('Minimal satu barcode tree harus dipilih untuk konfirmasi Layer Control Report.');
        }
        sort($treeIds, SORT_NUMERIC);

        $parsedDate = Carbon::parse($entryDate, self::TIMEZONE)->toDateString();
        $cleanIdempotencyKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 64)
            : null;

        if ($cleanIdempotencyKey !== null) {
            $existing = LostWaxLayerControlReport::with(['items', 'layers'])
                ->where('idempotency_key', $cleanIdempotencyKey)
                ->first();
            if ($existing) {
                return $this->validateIdempotencyPayload($existing, $rackId, $parsedDate);
            }
        }

        $rack = LostWaxCoatingRack::find($rackId);
        if (! $rack) {
            throw new InvalidArgumentException('Coating rack tidak ditemukan.');
        }

        $rackLabel = $rack->label ?: ('RAK-'.str_pad((string) $rack->rack_number, 2, '0', STR_PAD_LEFT));

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use ($rack, $rackLabel, $parsedDate, $treeIds, $user, $cleanIdempotencyKey) {
                    if ($cleanIdempotencyKey !== null) {
                        $existingLocked = LostWaxLayerControlReport::with(['items', 'layers'])
                            ->where('idempotency_key', $cleanIdempotencyKey)
                            ->lockForUpdate()
                            ->first();
                        if ($existingLocked) {
                            return $this->validateIdempotencyPayload($existingLocked, (int) $rack->id, $parsedDate);
                        }
                    }

                // 1. Lock LostWaxTree rows in ascending ID order
                $trees = LostWaxTree::with([
                    'printOrderLine.productionPlan',
                    'allocations.printOrderLine.productionPlan',
                    'workOrder.itemReference',
                    'activeDefects',
                ])
                    ->whereIn('id', $treeIds)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($trees->count() !== count($treeIds)) {
                    throw new InvalidArgumentException('Sebagian barcode tree yang dipilih tidak ditemukan.');
                }

                // 2. Check existing snapshot inclusion
                $alreadyReportedIds = LostWaxLayerControlReportItem::whereIn('lost_wax_tree_id', $treeIds)
                    ->lockForUpdate()
                    ->pluck('lost_wax_tree_id')
                    ->all();
                if (! empty($alreadyReportedIds)) {
                    $dupTree = $trees->get($alreadyReportedIds[0]);
                    $label = $dupTree?->barcode ?? ('ID '.$alreadyReportedIds[0]);
                    throw new InvalidArgumentException("Barcode [{$label}] sudah terdaftar pada Layer Control Report lain.");
                }

                // 3. Revalidate each tree and build item & layer snapshots
                $preparedItems = [];
                $layerAggregates = [];
                foreach (self::LAYER_STAGES as $num => $stageName) {
                    $layerAggregates[$num] = [
                        'layer_number' => $num,
                        'layer_stage' => $stageName,
                        'scan_started_at' => null,
                        'operator_name_snapshot' => null,
                    ];
                }

                $totalTanjek = 0;
                $totalPcs = 0;
                $fittingTanjek = 0;
                $fittingPcs = 0;
                $flangeTanjek = 0;
                $flangePcs = 0;

                foreach ($treeIds as $treeId) {
                    /** @var LostWaxTree $tree */
                    $tree = $trees->get($treeId);

                    if ($tree->status === 'cancelled') {
                        throw new InvalidArgumentException("Barcode [{$tree->barcode}] berstatus dibatalkan (cancelled).");
                    }

                    if ((int) $tree->rack_id !== (int) $rack->id) {
                        throw new InvalidArgumentException("Barcode [{$tree->barcode}] tidak berada pada rak {$rackLabel}.");
                    }

                    $layer1At = $this->getFirstValidLayer1Timestamp($tree);
                    if (! $layer1At) {
                        throw new InvalidArgumentException("Barcode [{$tree->barcode}] belum memiliki scan Layer 1 yang valid.");
                    }

                    if ($layer1At->copy()->setTimezone(self::TIMEZONE)->toDateString() !== $parsedDate) {
                        throw new InvalidArgumentException("Tanggal scan Layer 1 untuk barcode [{$tree->barcode}] tidak sesuai dengan tanggal laporan ({$parsedDate}).");
                    }

                    $qtyData = $this->calculateLayerQuantities($tree);
                    $allocData = $this->buildAllocationsSnapshot($tree);
                    $category = $allocData['product_category'];
                    $layerEvents = $this->getValidLayerEvents($tree);

                    foreach (self::LAYER_STAGES as $num => $stageName) {
                        /** @var LostWaxScanEvent|null $ev */
                        $ev = $layerEvents->get($stageName);
                        if ($ev && $ev->scanned_at) {
                            $evTime = Carbon::parse($ev->scanned_at, self::TIMEZONE);
                            $currentStart = $layerAggregates[$num]['scan_started_at'];
                            if ($currentStart === null || $evTime->lt($currentStart)) {
                                $layerAggregates[$num]['scan_started_at'] = $evTime;
                                $layerAggregates[$num]['operator_name_snapshot'] = $ev->operator?->name;
                            }
                        }
                    }

                    $totalTanjek++;
                    $totalPcs += $qtyData['isi_qty'];
                    $fittingPcs += $allocData['fitting_pcs'];
                    $flangePcs += $allocData['flange_pcs'];

                    if ($category === 'FITTING') {
                        $fittingTanjek++;
                    } elseif ($category === 'FLANGE') {
                        $flangeTanjek++;
                    }

                    $preparedItems[] = [
                        'lost_wax_tree_id' => $tree->id,
                        'barcode' => $tree->barcode,
                        'production_code_snapshot' => $allocData['production_code_snapshot'],
                        'allocations_snapshot' => $allocData['allocations'],
                        'item_name_snapshot' => (string) ($tree->getSourceProduct() ?? '-'),
                        'aisi_snapshot' => $tree->getSourceAisi(),
                        'size_snapshot' => $tree->getSourceSize(),
                        'product_category' => $category,
                        'original_qty' => $qtyData['original_qty'],
                        'total_defect_qty' => $qtyData['total_defect_qty'],
                        'isi_qty' => $qtyData['isi_qty'],
                        'layer_1_qty' => $qtyData['layers'][1],
                        'layer_2_qty' => $qtyData['layers'][2],
                        'layer_3_qty' => $qtyData['layers'][3],
                        'layer_4_qty' => $qtyData['layers'][4],
                        'layer_5_qty' => $qtyData['layers'][5],
                        'layer_6_qty' => $qtyData['layers'][6],
                        'layer_7_qty' => $qtyData['layers'][7],
                        'layer_1_at' => $layer1At,
                    ];
                }

                $reportNumber = $this->generateNextReportNumber($parsedDate);
                $now = Carbon::now(self::TIMEZONE);

                $report = LostWaxLayerControlReport::create([
                    'report_number' => $reportNumber,
                    'rack_id' => $rack->id,
                    'rack_label_snapshot' => $rackLabel,
                    'entry_date' => $parsedDate,
                    'status' => LostWaxLayerControlReport::STATUS_CONFIRMED,
                    'total_tanjek' => $totalTanjek,
                    'total_pcs' => $totalPcs,
                    'fitting_tanjek' => $fittingTanjek,
                    'fitting_pcs' => $fittingPcs,
                    'flange_tanjek' => $flangeTanjek,
                    'flange_pcs' => $flangePcs,
                    'idempotency_key' => $cleanIdempotencyKey,
                    'created_by' => $user->id,
                    'confirmed_by' => $user->id,
                    'confirmed_by_name_snapshot' => $user->name,
                    'confirmed_at' => $now,
                ]);

                foreach ($preparedItems as $itemData) {
                    $itemData['report_id'] = $report->id;
                    LostWaxLayerControlReportItem::create($itemData);
                }

                foreach ($layerAggregates as $layerData) {
                    $scanStartedAt = $layerData['scan_started_at'];
                    LostWaxLayerControlReportLayer::create([
                        'report_id' => $report->id,
                        'layer_number' => $layerData['layer_number'],
                        'layer_stage' => $layerData['layer_stage'],
                        'scan_date' => $scanStartedAt ? $scanStartedAt->toDateString() : null,
                        'scan_started_at' => $scanStartedAt,
                        'operator_name_snapshot' => $layerData['operator_name_snapshot'],
                    ]);
                }

                return $report->load(['items', 'layers']);
                });
            } catch (QueryException $e) {
                if ($cleanIdempotencyKey !== null && self::isIdempotencyCollision($e)) {
                    $existing = LostWaxLayerControlReport::with(['items', 'layers'])
                        ->where('idempotency_key', $cleanIdempotencyKey)
                        ->first();
                    if ($existing) {
                        return $this->validateIdempotencyPayload($existing, (int) $rack->id, $parsedDate);
                    }
                }

                if (self::isReportNumberCollision($e)) {
                    if ($attempt < self::MAX_REPORT_NUMBER_RETRIES) {
                        continue;
                    }

                    throw new InvalidArgumentException(
                        'Gagal membuat nomor Layer Control Report unik setelah '.self::MAX_REPORT_NUMBER_RETRIES.' percobaan karena transaksi bersamaan. Silakan coba lagi.',
                        0,
                        $e
                    );
                }

                throw $e;
            }
        }
    }

    protected function validateIdempotencyPayload(LostWaxLayerControlReport $existing, int $rackId, string $parsedDate): LostWaxLayerControlReport
    {
        $existingDate = $existing->entry_date ? $existing->entry_date->toDateString() : null;
        if ((int) $existing->rack_id !== $rackId || $existingDate !== $parsedDate) {
            throw new InvalidArgumentException(
                "Idempotency key sudah digunakan untuk konteks laporan berbeda ({$existing->report_number})."
            );
        }

        return $existing;
    }

    public static function isReportNumberCollision(QueryException $e): bool
    {
        if (! self::isUniqueConstraintQueryException($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'report_number');
    }

    public static function isIdempotencyCollision(QueryException $e): bool
    {
        if (! self::isUniqueConstraintQueryException($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'idempotency_key') || str_contains($message, 'idempotency');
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
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'unique constraint failed');
    }

    /**
     * Retrieve eligible tree candidates and excluded anomaly explanations for a given rack & entry date.
     * Strictly READ-ONLY.
     *
     * @return array{
     *     rack: LostWaxCoatingRack,
     *     rack_label: string,
     *     entry_date: string,
     *     candidates: array<int, array<string, mixed>>,
     *     excluded: array<int, array{id: int, barcode: string, reason: string}>
     * }
     *
     * @throws InvalidArgumentException
     */
    public function getEligibleCandidates(int $rackId, string $entryDate): array
    {
        $rack = LostWaxCoatingRack::find($rackId);
        if (! $rack) {
            throw new InvalidArgumentException('Coating rack tidak ditemukan.');
        }

        $parsedDate = Carbon::parse($entryDate, self::TIMEZONE)->toDateString();
        $rackLabel = $rack->label ?: ('RAK-'.str_pad((string) $rack->rack_number, 2, '0', STR_PAD_LEFT));

        $trees = LostWaxTree::with([
            'printOrderLine.productionPlan',
            'allocations.printOrderLine.productionPlan',
            'workOrder.itemReference',
            'activeDefects',
            'layerControlReportItem.report',
        ])
            ->where('rack_id', $rack->id)
            ->orderBy('id', 'asc')
            ->get();

        $candidates = [];
        $excluded = [];

        foreach ($trees as $tree) {
            if ($tree->status === 'cancelled') {
                $excluded[] = [
                    'id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => 'Tree berstatus dibatalkan (cancelled).',
                ];

                continue;
            }

            if ($tree->layerControlReportItem !== null) {
                $repNo = $tree->layerControlReportItem->report?->report_number ?? '-';
                $excluded[] = [
                    'id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => "Sudah masuk ke Layer Control Report ({$repNo}).",
                ];

                continue;
            }

            $layer1At = $this->getFirstValidLayer1Timestamp($tree);
            if (! $layer1At) {
                $excluded[] = [
                    'id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => 'Belum memiliki scan Layer 1 yang valid (atau scan Layer 1 di-void).',
                ];

                continue;
            }

            $treeDate = $layer1At->copy()->setTimezone(self::TIMEZONE)->toDateString();
            if ($treeDate !== $parsedDate) {
                $excluded[] = [
                    'id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => "Tanggal scan Layer 1 ({$treeDate}) berbeda dengan tanggal dipilih ({$parsedDate}).",
                ];

                continue;
            }

            try {
                $qtyData = $this->calculateLayerQuantities($tree);
                $allocData = $this->buildAllocationsSnapshot($tree);
            } catch (InvalidArgumentException $e) {
                $excluded[] = [
                    'id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => $e->getMessage(),
                ];

                continue;
            }

            $candidates[] = [
                'id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_code' => $allocData['production_code_snapshot'],
                'is_multi_allocation' => count($allocData['allocations']) > 1,
                'allocations' => $allocData['allocations'],
                'item_name' => (string) ($tree->getSourceProduct() ?? '-'),
                'aisi' => $tree->getSourceAisi() ?? '-',
                'size' => $tree->getSourceSize() ?? '-',
                'product_category' => $allocData['product_category'],
                'original_qty' => $qtyData['original_qty'],
                'isi_qty' => $qtyData['isi_qty'],
                'layer_1_at' => $layer1At->copy()->setTimezone(self::TIMEZONE)->format('Y-m-d H:i'),
            ];
        }

        return [
            'rack' => $rack,
            'rack_label' => $rackLabel,
            'entry_date' => $parsedDate,
            'candidates' => $candidates,
            'excluded' => $excluded,
        ];
    }

    /**
     * Build read-only A4 Landscape Layer Control Report preview data from selected tree IDs.
     * Never persists any snapshot or modifies any tree/rack/scan record.
     *
     * @param  array<int|string>  $rawTreeIds
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function buildPreviewData(int $rackId, string $entryDate, array $rawTreeIds): array
    {
        $treeIds = array_values(array_unique(array_filter(array_map('intval', $rawTreeIds), fn (int $id) => $id > 0)));
        if (empty($treeIds)) {
            throw new InvalidArgumentException('Minimal satu barcode tree harus dipilih untuk melihat preview.');
        }
        sort($treeIds, SORT_NUMERIC);

        $rack = LostWaxCoatingRack::find($rackId);
        if (! $rack) {
            throw new InvalidArgumentException('Coating rack tidak ditemukan.');
        }

        $parsedDate = Carbon::parse($entryDate, self::TIMEZONE)->toDateString();
        $rackLabel = $rack->label ?: ('RAK-'.str_pad((string) $rack->rack_number, 2, '0', STR_PAD_LEFT));

        $trees = LostWaxTree::with([
            'printOrderLine.productionPlan',
            'allocations.printOrderLine.productionPlan',
            'workOrder.itemReference',
            'activeDefects',
            'layerControlReportItem',
        ])
            ->whereIn('id', $treeIds)
            ->orderBy('id', 'asc')
            ->get()
            ->keyBy('id');

        if ($trees->count() !== count($treeIds)) {
            throw new InvalidArgumentException('Sebagian barcode tree yang dipilih tidak ditemukan.');
        }

        $totalTanjek = 0;
        $totalPcs = 0;
        $fittingTanjek = 0;
        $fittingPcs = 0;
        $flangeTanjek = 0;
        $flangePcs = 0;
        $layerTotals = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0];

        $layerAggregates = [];
        foreach (self::LAYER_STAGES as $num => $stageName) {
            $layerAggregates[$num] = [
                'layer_number' => $num,
                'layer_stage' => $stageName,
                'scan_date' => null,
                'scan_started_at' => null,
                'operator_name' => null,
            ];
        }

        $groupedRows = [];
        $physicalItems = [];

        foreach ($treeIds as $treeId) {
            /** @var LostWaxTree $tree */
            $tree = $trees->get($treeId);

            if ($tree->status === 'cancelled') {
                throw new InvalidArgumentException("Barcode [{$tree->barcode}] berstatus dibatalkan (cancelled).");
            }
            if ((int) $tree->rack_id !== (int) $rack->id) {
                throw new InvalidArgumentException("Barcode [{$tree->barcode}] tidak lagi berada pada rak {$rackLabel}.");
            }
            if ($tree->layerControlReportItem !== null) {
                throw new InvalidArgumentException("Barcode [{$tree->barcode}] sudah terdaftar pada Layer Control Report lain.");
            }

            $layer1At = $this->getFirstValidLayer1Timestamp($tree);
            if (! $layer1At) {
                throw new InvalidArgumentException("Barcode [{$tree->barcode}] belum memiliki scan Layer 1 yang valid.");
            }
            if ($layer1At->copy()->setTimezone(self::TIMEZONE)->toDateString() !== $parsedDate) {
                throw new InvalidArgumentException("Tanggal scan Layer 1 barcode [{$tree->barcode}] tidak sesuai dengan {$parsedDate}.");
            }

            $qtyData = $this->calculateLayerQuantities($tree);
            $allocData = $this->buildAllocationsSnapshot($tree);
            $category = $allocData['product_category'];
            $layerEvents = $this->getValidLayerEvents($tree);

            foreach (self::LAYER_STAGES as $num => $stageName) {
                $layerTotals[$num] += $qtyData['layers'][$num];
                /** @var LostWaxScanEvent|null $ev */
                $ev = $layerEvents->get($stageName);
                if ($ev && $ev->scanned_at) {
                    $evTime = Carbon::parse($ev->scanned_at, self::TIMEZONE);
                    $currentStart = $layerAggregates[$num]['scan_started_at'];
                    if ($currentStart === null || $evTime->lt($currentStart)) {
                        $layerAggregates[$num]['scan_started_at'] = $evTime;
                        $layerAggregates[$num]['scan_date'] = $evTime->toDateString();
                        $layerAggregates[$num]['operator_name'] = $ev->operator?->name;
                    }
                }
            }

            $totalTanjek++;
            $totalPcs += $qtyData['isi_qty'];
            $fittingPcs += $allocData['fitting_pcs'];
            $flangePcs += $allocData['flange_pcs'];

            if ($category === 'FITTING') {
                $fittingTanjek++;
            } elseif ($category === 'FLANGE') {
                $flangeTanjek++;
            }

            $physicalItems[] = [
                'tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_code' => $allocData['production_code_snapshot'],
                'product_category' => $category,
                'isi_qty' => $qtyData['isi_qty'],
                'layers' => $qtyData['layers'],
                'allocations' => $allocData['allocations'],
            ];

            // Build Upper Table rows:
            // - Single-allocation trees: grouped by Production Code + Product Spec
            // - Multi-allocation trees: 1 physical tree row (1 Tanjek, 1 original Isi/Total PCS) with allocation breakdown
            $allocs = $allocData['allocations'];
            $isMulti = count($allocs) > 1;

            if ($isMulti) {
                $multiKey = 'MULTI|TREE|'.$tree->id;
                $groupedRows[$multiKey] = [
                    'entry_date' => $parsedDate,
                    'rack_label' => $rackLabel,
                    'barcode' => $tree->barcode,
                    'production_code' => $allocData['production_code_snapshot'],
                    'item_name' => (string) ($tree->getSourceProduct() ?? '-'),
                    'aisi' => $tree->getSourceAisi() ?? '-',
                    'size' => $tree->getSourceSize() ?? '-',
                    'tanjek' => 1,
                    'isi_pcs' => $qtyData['isi_qty'],
                    'total_pcs' => $qtyData['isi_qty'],
                    'has_multi_allocation' => true,
                    'allocations' => $allocs,
                    'layers' => $qtyData['layers'],
                ];
            } else {
                $alloc = $allocs[0];
                $specKey = implode('|', [
                    $alloc['production_code'],
                    $alloc['item_name'] ?? '-',
                    $alloc['aisi'] ?? '-',
                    $alloc['size'] ?? '-',
                ]);

                if (! isset($groupedRows[$specKey])) {
                    $groupedRows[$specKey] = [
                        'entry_date' => $parsedDate,
                        'rack_label' => $rackLabel,
                        'barcode' => null,
                        'production_code' => $alloc['production_code'],
                        'item_name' => $alloc['item_name'] ?? '-',
                        'aisi' => $alloc['aisi'] ?? '-',
                        'size' => $alloc['size'] ?? '-',
                        'tanjek' => 0,
                        'isi_pcs' => 0,
                        'total_pcs' => 0,
                        'has_multi_allocation' => false,
                        'allocations' => [],
                        'layers' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0],
                    ];
                }

                $groupedRows[$specKey]['tanjek'] += 1;
                $groupedRows[$specKey]['isi_pcs'] += $qtyData['isi_qty'];
                $groupedRows[$specKey]['total_pcs'] += $qtyData['isi_qty'];

                foreach (self::LAYER_STAGES as $num => $stageName) {
                    $groupedRows[$specKey]['layers'][$num] += $qtyData['layers'][$num];
                }
            }
        }

        return [
            'rack' => $rack,
            'rack_label' => $rackLabel,
            'entry_date' => $parsedDate,
            'selected_tree_ids' => $treeIds,
            'grouped_rows' => array_values($groupedRows),
            'physical_items' => $physicalItems,
            'layers' => array_values($layerAggregates),
            'totals' => [
                'total_tanjek' => $totalTanjek,
                'total_pcs' => $totalPcs,
                'fitting_tanjek' => $fittingTanjek,
                'fitting_pcs' => $fittingPcs,
                'flange_tanjek' => $flangeTanjek,
                'flange_pcs' => $flangePcs,
                'layers' => $layerTotals,
            ],
        ];
    }

    /**
     * Build display & print payload exclusively from immutable snapshot tables.
     * Never queries live trees, scan events, defects, or allocations.
     *
     * @return array<string, mixed>
     */
    public function buildSnapshotDisplayData(LostWaxLayerControlReport $report): array
    {
        if (! $report->relationLoaded('items')) {
            $report->load('items');
        }
        if (! $report->relationLoaded('layers')) {
            $report->load('layers');
        }

        $entryDate = $report->entry_date ? $report->entry_date->toDateString() : '-';
        $rackLabel = $report->rack_label_snapshot;
        $groupedRows = [];
        $layerTotals = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0];

        foreach ($report->items as $item) {
            $allocs = is_array($item->allocations_snapshot) ? $item->allocations_snapshot : [];
            $isMulti = count($allocs) > 1;

            for ($l = 1; $l <= 7; $l++) {
                $layerTotals[$l] += (int) $item->{"layer_{$l}_qty"};
            }

            if ($isMulti) {
                $multiKey = 'MULTI|ITEM|'.$item->id;
                $groupedRows[$multiKey] = [
                    'entry_date' => $entryDate,
                    'rack_label' => $rackLabel,
                    'barcode' => $item->barcode,
                    'production_code' => $item->production_code_snapshot,
                    'item_name' => $item->item_name_snapshot,
                    'aisi' => $item->aisi_snapshot ?? '-',
                    'size' => $item->size_snapshot ?? '-',
                    'tanjek' => 1,
                    'isi_pcs' => (int) $item->isi_qty,
                    'total_pcs' => (int) $item->isi_qty,
                    'has_multi_allocation' => true,
                    'allocations' => $allocs,
                    'layers' => [
                        1 => (int) $item->layer_1_qty,
                        2 => (int) $item->layer_2_qty,
                        3 => (int) $item->layer_3_qty,
                        4 => (int) $item->layer_4_qty,
                        5 => (int) $item->layer_5_qty,
                        6 => (int) $item->layer_6_qty,
                        7 => (int) $item->layer_7_qty,
                    ],
                ];
            } else {
                $specKey = implode('|', [
                    $item->production_code_snapshot,
                    $item->item_name_snapshot,
                    $item->aisi_snapshot ?? '-',
                    $item->size_snapshot ?? '-',
                ]);

                if (! isset($groupedRows[$specKey])) {
                    $groupedRows[$specKey] = [
                        'entry_date' => $entryDate,
                        'rack_label' => $rackLabel,
                        'barcode' => null,
                        'production_code' => $item->production_code_snapshot,
                        'item_name' => $item->item_name_snapshot,
                        'aisi' => $item->aisi_snapshot ?? '-',
                        'size' => $item->size_snapshot ?? '-',
                        'tanjek' => 0,
                        'isi_pcs' => 0,
                        'total_pcs' => 0,
                        'has_multi_allocation' => false,
                        'allocations' => [],
                        'layers' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0],
                    ];
                }

                $groupedRows[$specKey]['tanjek'] += 1;
                $groupedRows[$specKey]['isi_pcs'] += (int) $item->isi_qty;
                $groupedRows[$specKey]['total_pcs'] += (int) $item->isi_qty;

                for ($l = 1; $l <= 7; $l++) {
                    $groupedRows[$specKey]['layers'][$l] += (int) $item->{"layer_{$l}_qty"};
                }
            }
        }

        $layers = $report->layers->map(fn ($layer) => [
            'layer_number' => (int) $layer->layer_number,
            'layer_stage' => $layer->layer_stage,
            'scan_date' => $layer->scan_date ? $layer->scan_date->toDateString() : null,
            'scan_started_at' => $layer->scan_started_at,
            'operator_name' => $layer->operator_name_snapshot,
        ])->values()->all();

        return [
            'report' => $report,
            'rack_label' => $rackLabel,
            'entry_date' => $entryDate,
            'grouped_rows' => array_values($groupedRows),
            'layers' => $layers,
            'totals' => [
                'total_tanjek' => (int) $report->total_tanjek,
                'total_pcs' => (int) $report->total_pcs,
                'fitting_tanjek' => (int) $report->fitting_tanjek,
                'fitting_pcs' => (int) $report->fitting_pcs,
                'flange_tanjek' => (int) $report->flange_tanjek,
                'flange_pcs' => (int) $report->flange_pcs,
                'layers' => $layerTotals,
            ],
        ];
    }

    protected function generateNextReportNumber(string $dateStr): string
    {
        $prefix = 'LCR-'.str_replace('-', '', $dateStr).'-';
        $latest = LostWaxLayerControlReport::where('report_number', 'like', $prefix.'%')
            ->orderByDesc('report_number')
            ->lockForUpdate()
            ->value('report_number');

        $nextSeq = 1;
        if ($latest) {
            $suffix = (int) substr($latest, strlen($prefix));
            $nextSeq = $suffix + 1;
        }

        return $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}

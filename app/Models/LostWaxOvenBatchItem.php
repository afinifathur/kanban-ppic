<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LostWaxOvenBatchItem extends Model
{
    public const CATEGORY_FITTING = 'FITTING';

    public const CATEGORY_FLANGE_STAINLESS = 'FLANGE_STAINLESS';

    public const CATEGORY_FLANGE_BESI = 'FLANGE_BESI';

    protected $fillable = [
        'batch_id',
        'revision_id',
        'category',
        'lcr_report_id',
        'lcr_report_number_snapshot',
        'lost_wax_tree_id',
        'barcode',
        'production_plan_id',
        'print_order_line_id',
        'production_code_snapshot',
        'item_name_snapshot',
        'aisi_snapshot',
        'size_snapshot',
        'tanjek_count',
        'pcs_per_tanjek',
        'total_pcs',
        'is_category_anomaly',
        'anomaly_note',
        'process_date_snapshot',
        'final_scan_at',
    ];

    protected $casts = [
        'batch_id' => 'integer',
        'revision_id' => 'integer',
        'lcr_report_id' => 'integer',
        'lost_wax_tree_id' => 'integer',
        'production_plan_id' => 'integer',
        'print_order_line_id' => 'integer',
        'tanjek_count' => 'integer',
        'pcs_per_tanjek' => 'integer',
        'total_pcs' => 'integer',
        'is_category_anomaly' => 'boolean',
        'process_date_snapshot' => 'date',
        'final_scan_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Snapshot item dokumen Siap Oven bersifat immutable dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Snapshot item dokumen Siap Oven bersifat immutable dan tidak boleh dihapus.');
        });
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatch::class, 'batch_id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatchRevision::class, 'revision_id');
    }

    public function lcrReport(): BelongsTo
    {
        return $this->belongsTo(LostWaxLayerControlReport::class, 'lcr_report_id');
    }

    public function tree(): BelongsTo
    {
        return $this->belongsTo(LostWaxTree::class, 'lost_wax_tree_id');
    }
}

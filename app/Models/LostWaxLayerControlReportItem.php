<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LostWaxLayerControlReportItem extends Model
{
    protected $fillable = [
        'report_id',
        'lost_wax_tree_id',
        'barcode',
        'production_code_snapshot',
        'allocations_snapshot',
        'item_name_snapshot',
        'aisi_snapshot',
        'size_snapshot',
        'product_category',
        'original_qty',
        'total_defect_qty',
        'isi_qty',
        'layer_1_qty',
        'layer_2_qty',
        'layer_3_qty',
        'layer_4_qty',
        'layer_5_qty',
        'layer_6_qty',
        'layer_7_qty',
        'layer_1_at',
    ];

    protected $casts = [
        'allocations_snapshot' => 'array',
        'original_qty' => 'integer',
        'total_defect_qty' => 'integer',
        'isi_qty' => 'integer',
        'layer_1_qty' => 'integer',
        'layer_2_qty' => 'integer',
        'layer_3_qty' => 'integer',
        'layer_4_qty' => 'integer',
        'layer_5_qty' => 'integer',
        'layer_6_qty' => 'integer',
        'layer_7_qty' => 'integer',
        'layer_1_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Snapshot item Layer Control Report bersifat immutable dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Snapshot item Layer Control Report bersifat immutable dan tidak boleh dihapus.');
        });
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(LostWaxLayerControlReport::class, 'report_id');
    }

    public function tree(): BelongsTo
    {
        return $this->belongsTo(LostWaxTree::class, 'lost_wax_tree_id');
    }
}

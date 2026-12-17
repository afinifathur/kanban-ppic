<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LostWaxOvenBatchItemTransfer extends Model
{
    public const STATUS_COMPLETED = 'COMPLETED';

    protected $fillable = [
        'lost_wax_tree_id',
        'barcode',
        'source_batch_id',
        'destination_batch_id',
        'source_revision_id',
        'destination_revision_id',
        'source_lcr_report_id',
        'destination_lcr_report_id',
        'transfer_reason',
        'transferred_by',
        'transferred_at',
        'transfer_status',
        'idempotency_key',
    ];

    protected $casts = [
        'lost_wax_tree_id' => 'integer',
        'source_batch_id' => 'integer',
        'destination_batch_id' => 'integer',
        'source_revision_id' => 'integer',
        'destination_revision_id' => 'integer',
        'source_lcr_report_id' => 'integer',
        'destination_lcr_report_id' => 'integer',
        'transferred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Audit log transfer barcode Siap Oven bersifat immutable dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Audit log transfer barcode Siap Oven tidak boleh dihapus.');
        });
    }

    public function tree(): BelongsTo
    {
        return $this->belongsTo(LostWaxTree::class, 'lost_wax_tree_id');
    }

    public function sourceBatch(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatch::class, 'source_batch_id');
    }

    public function destinationBatch(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatch::class, 'destination_batch_id');
    }

    public function sourceRevision(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatchRevision::class, 'source_revision_id');
    }

    public function destinationRevision(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatchRevision::class, 'destination_revision_id');
    }

    public function sourceLcrReport(): BelongsTo
    {
        return $this->belongsTo(LostWaxLayerControlReport::class, 'source_lcr_report_id');
    }

    public function destinationLcrReport(): BelongsTo
    {
        return $this->belongsTo(LostWaxLayerControlReport::class, 'destination_lcr_report_id');
    }

    public function transferrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }
}

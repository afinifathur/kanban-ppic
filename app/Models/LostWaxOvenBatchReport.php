<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LostWaxOvenBatchReport extends Model
{
    protected $fillable = [
        'batch_id',
        'revision_id',
        'lcr_report_id',
        'active_lcr_report_id',
        'lcr_report_number_snapshot',
        'rack_label_snapshot',
        'process_date_snapshot',
        'tanjek_count',
        'pcs_count',
    ];

    protected $casts = [
        'batch_id' => 'integer',
        'revision_id' => 'integer',
        'lcr_report_id' => 'integer',
        'active_lcr_report_id' => 'integer',
        'process_date_snapshot' => 'date',
        'tanjek_count' => 'integer',
        'pcs_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $record) {
            $dirty = array_keys($record->getDirty());
            $allowed = ['active_lcr_report_id', 'updated_at'];
            $disallowed = array_diff($dirty, $allowed);

            if (! empty($disallowed) || $record->active_lcr_report_id !== null) {
                throw new LogicException('Relasi LCR pada dokumen Siap Oven bersifat immutable kecuali pelepasan saat pembatalan.');
            }
        });

        static::deleting(function () {
            throw new LogicException('Relasi LCR pada dokumen Siap Oven tidak boleh dihapus.');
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
}

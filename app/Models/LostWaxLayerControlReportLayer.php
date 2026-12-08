<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LostWaxLayerControlReportLayer extends Model
{
    protected $fillable = [
        'report_id',
        'layer_number',
        'layer_stage',
        'scan_date',
        'scan_started_at',
        'operator_name_snapshot',
    ];

    protected $casts = [
        'layer_number' => 'integer',
        'scan_date' => 'date',
        'scan_started_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Snapshot layer Layer Control Report bersifat immutable dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Snapshot layer Layer Control Report bersifat immutable dan tidak boleh dihapus.');
        });
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(LostWaxLayerControlReport::class, 'report_id');
    }
}

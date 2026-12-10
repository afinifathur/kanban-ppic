<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LostWaxLayerControlReportRevision extends Model
{
    public const SAND_ZIRCON = 'ZIRCON';

    public const SAND_AURORA = 'AURORA';

    public const SAND_MANUAL = 'MANUAL';

    public const SAND_LEGACY_UNSPECIFIED = 'LEGACY_UNSPECIFIED';

    protected $fillable = [
        'report_id',
        'revision_number',
        'previous_sand_option',
        'new_sand_option',
        'revision_reason',
        'revised_by',
        'revised_by_name_snapshot',
        'revised_at',
        'snapshot_payload',
        'idempotency_key',
    ];

    protected $casts = [
        'revision_number' => 'integer',
        'revised_at' => 'datetime',
        'snapshot_payload' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Revisi Layer Control Report bersifat append-only immutable dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Revisi Layer Control Report bersifat append-only immutable dan tidak boleh dihapus.');
        });
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(LostWaxLayerControlReport::class, 'report_id');
    }

    public function reviser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revised_by');
    }

    public function getRevisionCodeAttribute(): string
    {
        return 'Rev. '.str_pad((string) $this->revision_number, 2, '0', STR_PAD_LEFT);
    }
}

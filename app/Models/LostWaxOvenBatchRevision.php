<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class LostWaxOvenBatchRevision extends Model
{
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_CONFIRMED = 'CONFIRMED';

    public const STATUS_SUPERSEDED = 'SUPERSEDED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'batch_id',
        'revision_number',
        'status',
        'notes',
        'total_lcr',
        'total_tanjek',
        'total_pcs',
        'fitting_tanjek',
        'fitting_pcs',
        'flange_ss_tanjek',
        'flange_ss_pcs',
        'flange_besi_tanjek',
        'flange_besi_pcs',
        'process_date',
        'idempotency_key',
        'created_by',
        'confirmed_by',
        'confirmed_by_name_snapshot',
        'confirmed_at',
        'reopened_by',
        'reopened_at',
        'reopen_reason',
        'superseded_at',
        'superseded_by_revision_id',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'batch_id' => 'integer',
        'revision_number' => 'integer',
        'total_lcr' => 'integer',
        'total_tanjek' => 'integer',
        'total_pcs' => 'integer',
        'fitting_tanjek' => 'integer',
        'fitting_pcs' => 'integer',
        'flange_ss_tanjek' => 'integer',
        'flange_ss_pcs' => 'integer',
        'flange_besi_tanjek' => 'integer',
        'flange_besi_pcs' => 'integer',
        'process_date' => 'date',
        'confirmed_at' => 'datetime',
        'reopened_at' => 'datetime',
        'superseded_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $revision) {
            $originalStatus = $revision->getOriginal('status');
            if ($originalStatus === self::STATUS_DRAFT) {
                return;
            }

            $dirty = array_keys($revision->getDirty());

            if ($originalStatus === self::STATUS_CONFIRMED) {
                $allowedSupersede = ['status', 'reopened_by', 'reopened_at', 'reopen_reason', 'superseded_at', 'superseded_by_revision_id', 'updated_at'];
                $allowedCancel = ['status', 'cancelled_by', 'cancelled_at', 'cancel_reason', 'updated_at'];

                if ($revision->status === self::STATUS_SUPERSEDED && empty(array_diff($dirty, $allowedSupersede))) {
                    return;
                }
                if ($revision->status === self::STATUS_CANCELLED && empty(array_diff($dirty, $allowedCancel))) {
                    return;
                }
                $allowedReopenMeta = ['reopened_by', 'reopened_at', 'reopen_reason', 'updated_at'];
                if ($revision->status === self::STATUS_CONFIRMED && empty(array_diff($dirty, $allowedReopenMeta))) {
                    return;
                }
            }

            throw new LogicException('Snapshot revisi dokumen Siap Oven yang sudah dikonfirmasi bersifat immutable.');
        });

        static::deleting(function () {
            throw new LogicException('Histori revisi dokumen Siap Oven tidak boleh dihapus.');
        });
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatch::class, 'batch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchItem::class, 'revision_id')->orderBy('id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchReport::class, 'revision_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_revision_id');
    }
}

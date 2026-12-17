<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class LostWaxOvenBatch extends Model
{
    public const STATUS_CONFIRMED = 'CONFIRMED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'batch_number',
        'status',
        'current_revision_id',
        'current_revision_number',
        'draft_revision_id',
        'notes',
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
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'current_revision_id' => 'integer',
        'current_revision_number' => 'integer',
        'draft_revision_id' => 'integer',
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
        'cancelled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $batch) {
            $dirty = array_keys($batch->getDirty());
            $allowedCancelFields = ['status', 'cancelled_by', 'cancelled_at', 'cancel_reason', 'updated_at'];
            $disallowed = array_diff($dirty, $allowedCancelFields);

            if (
                ! empty($disallowed)
                || $batch->getOriginal('status') !== self::STATUS_CONFIRMED
                || $batch->status !== self::STATUS_CANCELLED
            ) {
                throw new LogicException('Snapshot dokumen Daftar Produk Siap Oven bersifat immutable dan hanya dapat dibatalkan melalui alur resmi.');
            }
        });

        static::deleting(function () {
            throw new LogicException('Snapshot dokumen Daftar Produk Siap Oven bersifat immutable dan tidak boleh dihapus.');
        });
    }

    public function reports(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchReport::class, 'batch_id')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchItem::class, 'batch_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchRevision::class, 'batch_id')->orderBy('revision_number');
    }

    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatchRevision::class, 'current_revision_id');
    }

    public function draftRevision(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatchRevision::class, 'draft_revision_id');
    }

    public function treeClaims(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchTreeClaim::class, 'batch_id')->orderBy('id');
    }

    public function outgoingTransfers(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchItemTransfer::class, 'source_batch_id')->orderBy('id');
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(LostWaxOvenBatchItemTransfer::class, 'destination_batch_id')->orderBy('id');
    }
}

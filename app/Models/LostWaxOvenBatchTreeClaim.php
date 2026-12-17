<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LostWaxOvenBatchTreeClaim extends Model
{
    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_RELEASED = 'RELEASED';

    public const STATUS_TRANSFERRED = 'TRANSFERRED';

    protected $fillable = [
        'lost_wax_tree_id',
        'batch_id',
        'lcr_report_id',
        'initial_revision_id',
        'released_in_revision_id',
        'claim_status',
        'claimed_by',
        'claimed_at',
        'released_by',
        'released_at',
        'release_reason',
    ];

    protected $casts = [
        'lost_wax_tree_id' => 'integer',
        'batch_id' => 'integer',
        'lcr_report_id' => 'integer',
        'initial_revision_id' => 'integer',
        'released_in_revision_id' => 'integer',
        'active_tree_key' => 'integer',
        'claimed_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $claim) {
            if ($claim->getOriginal('claim_status') !== self::STATUS_ACTIVE) {
                throw new LogicException('Histori claim yang sudah ditutup bersifat immutable dan tidak dapat diubah.');
            }

            $dirty = array_keys($claim->getDirty());
            $allowedCloseFields = [
                'claim_status',
                'released_in_revision_id',
                'released_by',
                'released_at',
                'release_reason',
                'updated_at',
            ];
            $disallowed = array_diff($dirty, $allowedCloseFields);

            if (
                ! empty($disallowed)
                || ! in_array($claim->claim_status, [self::STATUS_RELEASED, self::STATUS_TRANSFERRED], true)
            ) {
                throw new LogicException('Claim aktif hanya boleh ditutup menjadi RELEASED atau TRANSFERRED tanpa mengubah identitas asal.');
            }
        });

        static::deleting(function () {
            throw new LogicException('Histori claim barcode Siap Oven tidak boleh dihapus.');
        });
    }

    public function tree(): BelongsTo
    {
        return $this->belongsTo(LostWaxTree::class, 'lost_wax_tree_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatch::class, 'batch_id');
    }

    public function lcrReport(): BelongsTo
    {
        return $this->belongsTo(LostWaxLayerControlReport::class, 'lcr_report_id');
    }

    public function initialRevision(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatchRevision::class, 'initial_revision_id');
    }

    public function releasedInRevision(): BelongsTo
    {
        return $this->belongsTo(LostWaxOvenBatchRevision::class, 'released_in_revision_id');
    }

    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}

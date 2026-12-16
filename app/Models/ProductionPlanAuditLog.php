<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ProductionPlanAuditLog extends Model
{
    public const ACTION_ADD_ITEM = 'ADD_ITEM';

    public const ACTION_TRANSFER = 'TRANSFER';

    public const ACTION_RENAME_GROUP = 'RENAME_GROUP';

    public const ACTION_DELETE_ITEM = 'DELETE_ITEM';

    public const ACTION_ARCHIVE_GROUP = 'ARCHIVE_GROUP';

    public const ACTION_RESTORE_GROUP = 'RESTORE_GROUP';

    protected $fillable = [
        'batch_uuid',
        'action',
        'production_plan_id',
        'code_snapshot',
        'qty_planned_snapshot',
        'from_group_id',
        'from_title_snapshot',
        'to_group_id',
        'to_title_snapshot',
        'reason',
        'metadata',
        'acted_by',
        'acted_by_name_snapshot',
        'acted_at',
    ];

    protected $casts = [
        'qty_planned_snapshot' => 'integer',
        'metadata' => 'array',
        'acted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Audit log rencana produksi bersifat immutable dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Audit log rencana produksi bersifat immutable dan tidak boleh dihapus.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}

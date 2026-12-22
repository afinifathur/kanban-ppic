<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FittingLegacyStock extends Model
{
    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'stock_number',
        'basket_code',
        'active_basket_code',
        'production_plan_id',
        'production_code',
        'item_code',
        'item_name',
        'aisi',
        'size',
        'heat_number',
        'qty',
        'line_number',
        'unit_weight',
        'opname_date',
        'actual_cast_date',
        'notes',
        'idempotency_key',
        'created_by',
        'status',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
    ];

    protected $casts = [
        'production_plan_id' => 'integer',
        'qty' => 'integer',
        'line_number' => 'integer',
        'unit_weight' => 'decimal:4',
        'opname_date' => 'date',
        'actual_cast_date' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function productionPlan(): BelongsTo
    {
        return $this->belongsTo(ProductionPlan::class, 'production_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function fittingItem(): HasOne
    {
        return $this->hasOne(FittingItem::class, 'legacy_stock_id')->latestOfMany('id');
    }

    public function activeFittingItem(): HasOne
    {
        return $this->hasOne(FittingItem::class, 'active_legacy_stock_id');
    }

    /**
     * Derive operational status bucket from actual FittingItem & FittingStageExecution state:
     * - CANCELLED
     * - COMPLETED (FittingItem current_stage === completed)
     * - IN_PROCESS (ACTIVE, not yet completed)
     */
    public function resolveOperationalBucket(): string
    {
        if ($this->status === self::STATUS_CANCELLED) {
            return 'CANCELLED';
        }

        $item = $this->relationLoaded('fittingItem') ? $this->fittingItem : $this->fittingItem()->first();
        if ($item && $item->current_stage === FittingItem::STAGE_COMPLETED) {
            return 'COMPLETED';
        }

        return 'IN_PROCESS';
    }
}

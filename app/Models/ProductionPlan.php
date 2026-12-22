<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionPlan extends Model
{
    public const DOMAIN_LOST_WAX = 'LOST_WAX';

    public const DOMAIN_SAND_CASTING = 'SAND_CASTING';

    public const ORIGIN_NORMAL = 'NORMAL';

    public const ORIGIN_LEGACY_STOCK = 'LEGACY_STOCK';

    protected $fillable = [
        'code',
        'title',
        'plan_group_id',
        'item_code',
        'item_name',
        'aisi',
        'size',
        'weight',
        'po_number',
        'po_quantity',
        'qty_planned',
        'qty_remaining',
        'line_number',
        'customer',
        'product_scope',
        'production_domain',
        'origin_type',
        'status',
        'is_closed',
        'closure_reason',
        'closed_by',
        'closed_at',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'po_quantity' => 'integer',
        'qty_planned' => 'integer',
        'qty_remaining' => 'integer',
        'line_number' => 'integer',
        'weight' => 'decimal:2',
        'is_closed' => 'boolean',
        'closed_at' => 'datetime',
    ];

    public static function determineProductScopeFromItem(string $itemName, ?string $aisi = null): ?string
    {
        $itemNameLower = strtolower($itemName);
        $aisiLower = $aisi ? strtolower($aisi) : '';

        // Check if it's fitting first
        if (str_contains($itemNameLower, 'fitting') || str_contains($itemNameLower, 'elbow') || str_contains($itemNameLower, 'tee') || str_contains($itemNameLower, 'reducer')) {
            return 'FITTING_STAINLESS';
        }

        // Check if it's flange
        if (str_contains($itemNameLower, 'flange') || str_contains($itemNameLower, 'blind')) {
            if (str_contains($itemNameLower, 'besi') || str_contains($itemNameLower, 'iron') || str_contains($itemNameLower, 'steel') && ! str_contains($itemNameLower, 'stainless') && ! str_contains($itemNameLower, 'ss')) {
                return 'FLANGE_BESI';
            }
            if (str_contains($itemNameLower, 'stainless') || str_contains($itemNameLower, 'ss') || str_contains($aisiLower, '304') || str_contains($aisiLower, '316') || str_contains($aisiLower, 'cf8') || str_contains($aisiLower, 'cf8m')) {
                return 'FLANGE_STAINLESS';
            }
        }

        return null;
    }

    public function scopeNormal($query)
    {
        return $query->where('origin_type', self::ORIGIN_NORMAL);
    }

    public function scopeLegacyStock($query)
    {
        return $query->where('origin_type', self::ORIGIN_LEGACY_STOCK);
    }

    public function planGroup()
    {
        return $this->belongsTo(ProductionPlanGroup::class, 'plan_group_id')->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(ProductionItem::class, 'plan_id');
    }

    public function printOrderLines()
    {
        return $this->hasMany(LostWaxPrintOrderLine::class, 'production_plan_id');
    }

    public function castingOrderLines()
    {
        return $this->hasMany(SandCastingCastingOrderLine::class, 'production_plan_id');
    }

    public function sandCastingResultLines()
    {
        return $this->hasMany(SandCastingCastingResultLine::class, 'production_plan_id');
    }

    public function fittingItems()
    {
        return $this->hasMany(FittingItem::class, 'production_plan_id');
    }

    public function fittingItemAllocations()
    {
        return $this->hasMany(FittingItemAllocation::class, 'production_plan_id');
    }

    public function getQtyCastingScheduledAttribute(): int
    {
        if (array_key_exists('qty_casting_scheduled', $this->attributes)) {
            return (int) $this->attributes['qty_casting_scheduled'];
        }

        $lines = $this->castingOrderLines()
            ->with(['castingOrder', 'resultLines'])
            ->whereHas('castingOrder', function ($query) {
                $query->whereIn('status', ['DRAFT', 'ISSUED', 'PARTIALLY_COMPLETED', 'COMPLETED']);
            })
            ->get();

        $totalCommitted = 0;
        foreach ($lines as $line) {
            $status = $line->castingOrder ? $line->castingOrder->status : null;
            $good = (int) $line->resultLines->sum('qty_good');
            $ordered = (int) $line->qty_ordered;

            if (in_array($status, ['DRAFT', 'ISSUED', 'PARTIALLY_COMPLETED', 'COMPLETED'], true)) {
                $totalCommitted += max($ordered, $good);
            }
        }

        return $totalCommitted;
    }

    public function getQtyRemainingCastingScheduledAttribute(): int
    {
        return max(0, $this->qty_planned - $this->qty_casting_scheduled);
    }

    public function getQtyScheduledAttribute(): int
    {
        if (array_key_exists('qty_scheduled', $this->attributes)) {
            return (int) $this->attributes['qty_scheduled'];
        }

        return (int) $this->printOrderLines()
            ->whereHas('printOrder', function ($query) {
                $query->whereIn('status', ['DRAFT', 'ISSUED']);
            })
            ->sum('qty_ordered');
    }

    public function getQtyRemainingScheduledAttribute(): int
    {
        return $this->qty_planned - $this->qty_scheduled;
    }

    public function getQtyProducedAttribute(): int
    {
        return (int) $this->printOrderLines()
            ->whereHas('printOrder', function ($query) {
                $query->where('status', '!=', 'CANCELLED');
            })
            ->sum('qty_executed_good');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function evaluateProductionStatus(int $usableQuantity): string
    {
        // 1. PO shortage priority: customer requirement not met
        if ($this->po_quantity !== null && $usableQuantity < $this->po_quantity) {
            return 'KURANG';
        }

        // 2. Target internal (Plan) exceeded
        if ($usableQuantity > $this->qty_planned) {
            return 'NORMAL';
        }

        // 3. Customer safe (TOTAL >= PO), but internal Plan not exceeded
        return 'WATCH';
    }

    public function getQtyRemainingToProduceAttribute(): int
    {
        return max(0, $this->qty_planned - $this->qty_produced);
    }

    public function isLostWax(): bool
    {
        return ($this->production_domain ?? self::DOMAIN_LOST_WAX) === self::DOMAIN_LOST_WAX;
    }

    public function isSandCasting(): bool
    {
        return $this->production_domain === self::DOMAIN_SAND_CASTING;
    }
}

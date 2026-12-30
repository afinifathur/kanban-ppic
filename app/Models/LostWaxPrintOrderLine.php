<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LostWaxPrintOrderLine extends Model
{
    protected $fillable = [
        'lost_wax_print_order_id',
        'production_plan_id',
        'qty_ordered',
        'isi_per_tanjek',
        'perkiraan_rak',
        'code',
        'customer',
        'item_name',
        'size',
        'aisi',
        'qty_actual_good',
        'qty_actual_defect',
        'standard_tree_capacity',
        'actual_recorded_at',
        'actual_recorded_by',
        'execution_status',
        'require_layer_7',
        'qty_executed_good',
        'qty_executed_defect',
        'qty_excess_closed',
        'excess_closure_reason',
        'excess_closed_by',
        'excess_closed_at',
    ];

    protected $casts = [
        'qty_ordered' => 'integer',
        'isi_per_tanjek' => 'integer',
        'qty_actual_good' => 'integer',
        'qty_actual_defect' => 'integer',
        'standard_tree_capacity' => 'integer',
        'actual_recorded_at' => 'datetime',
        'require_layer_7' => 'boolean',
        'qty_executed_good' => 'integer',
        'qty_executed_defect' => 'integer',
        'qty_excess_closed' => 'integer',
        'excess_closed_at' => 'datetime',
    ];

    public function excessCloser()
    {
        return $this->belongsTo(User::class, 'excess_closed_by');
    }

    public function printOrder()
    {
        return $this->belongsTo(LostWaxPrintOrder::class, 'lost_wax_print_order_id');
    }

    public function productionPlan()
    {
        return $this->belongsTo(ProductionPlan::class, 'production_plan_id');
    }

    public function trees()
    {
        return $this->hasMany(LostWaxTree::class, 'lost_wax_print_order_line_id');
    }

    public function treeAllocations()
    {
        return $this->hasMany(LostWaxTreeAllocation::class, 'lost_wax_print_order_line_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'actual_recorded_by');
    }

    public function executions()
    {
        return $this->hasMany(LostWaxPrintExecution::class, 'lost_wax_print_order_line_id');
    }

    public function rangkaiWorkOrder()
    {
        return $this->hasOne(LostWaxRangkaiWorkOrder::class, 'lost_wax_print_order_line_id');
    }

    public function rangkaiWorkOrders()
    {
        return $this->hasMany(LostWaxRangkaiWorkOrder::class, 'lost_wax_print_order_line_id');
    }

    public function rackAllocations()
    {
        return $this->hasMany(LostWaxPrintOrderLineRackAllocation::class, 'lost_wax_print_order_line_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function hasExecutionHistory(): bool
    {
        $hasExec = $this->relationLoaded('executions')
            ? $this->executions->isNotEmpty()
            : $this->executions()->exists();

        return $hasExec
            || $this->qty_actual_good !== null
            || $this->qty_actual_defect !== null
            || (int) ($this->qty_executed_good ?? 0) > 0
            || (int) ($this->qty_executed_defect ?? 0) > 0;
    }

    public function getQtyAvailableForRangkaiAttribute(): int
    {
        // Source of truth: finalized print execution good pcs (fallback to legacy qty_actual_good for compatibility)
        $good = $this->qty_executed_good !== null && $this->qty_executed_good > 0
            ? (int) $this->qty_executed_good
            : (int) ($this->qty_actual_good ?? 0);

        $excessClosed = (int) ($this->qty_excess_closed ?? 0);

        // 1. Allocation from new ledger (active trees)
        if ($this->relationLoaded('treeAllocations')) {
            $allocatedNew = (int) $this->treeAllocations
                ->filter(function ($alloc) {
                    return $alloc->tree && $alloc->tree->status !== 'cancelled';
                })
                ->sum('allocated_qty');
        } else {
            $allocatedNew = (int) $this->treeAllocations()
                ->whereHas('tree', function ($q) {
                    $q->where('status', '!=', 'cancelled');
                })
                ->sum('allocated_qty');
        }

        // 2. Allocation from legacy trees (without allocation ledger records)
        if ($this->relationLoaded('trees')) {
            $allocatedLegacy = (int) $this->trees
                ->filter(function ($tree) {
                    if ($tree->status === 'cancelled') {
                        return false;
                    }
                    if ($tree->relationLoaded('allocations')) {
                        return $tree->allocations->isEmpty();
                    }

                    return $tree->allocations()->doesntExist();
                })
                ->sum('quantity');
        } else {
            $allocatedLegacy = (int) $this->trees()
                ->where('status', '!=', 'cancelled')
                ->whereDoesntHave('allocations')
                ->sum('quantity');
        }

        return max(0, $good - $allocatedNew - $allocatedLegacy - $excessClosed);
    }

    public function getIsOutcomeRecordedAttribute(): bool
    {
        return $this->qty_actual_good !== null || $this->executions()->exists();
    }

    public function getQtyOutstandingAttribute(): int
    {
        $good = (int) ($this->qty_executed_good ?? 0);
        $defect = (int) ($this->qty_executed_defect ?? 0);

        return max(0, $this->qty_ordered - $good - $defect);
    }
}

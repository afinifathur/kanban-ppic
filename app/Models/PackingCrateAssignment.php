<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackingCrateAssignment extends Model
{
    protected $table = 'packing_crate_assignments';

    protected $fillable = [
        'plan_group_id',
        'production_plan_id',
        'casting_result_id',
        'production_code',
        'heat_number',
        'crate_number',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'plan_group_id' => 'integer',
        'production_plan_id' => 'integer',
        'casting_result_id' => 'integer',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    /**
     * Build canonical composite key for Code + Heat matching.
     */
    public static function makeCodeHeatKey(string $productionCode, string $heatNumber): string
    {
        return trim($productionCode).'|||'.trim($heatNumber);
    }

    public function planGroup(): BelongsTo
    {
        return $this->belongsTo(ProductionPlanGroup::class, 'plan_group_id')->withTrashed();
    }

    public function productionPlan(): BelongsTo
    {
        return $this->belongsTo(ProductionPlan::class, 'production_plan_id');
    }

    public function castingResult(): BelongsTo
    {
        return $this->belongsTo(SandCastingCastingResult::class, 'casting_result_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Scope assignments for a given Plan Group.
     */
    public function scopeForPlanGroup(Builder $query, int $planGroupId): Builder
    {
        return $query->where('plan_group_id', $planGroupId);
    }

    /**
     * Determine whether this assignment is stale because its Code+Heat is no longer valid
     * in the Plan Group or its linked ProductionPlan was moved to a different Plan Group.
     *
     * @param  array<string, true>  $validCodeHeatKeysMap  Map keyed by makeCodeHeatKey()
     */
    public function isStaleInPlanGroup(array $validCodeHeatKeysMap): bool
    {
        if ($this->relationLoaded('productionPlan') && $this->productionPlan !== null) {
            if ((int) $this->productionPlan->plan_group_id !== (int) $this->plan_group_id) {
                return true;
            }
        }

        return ! isset($validCodeHeatKeysMap[self::makeCodeHeatKey($this->production_code, $this->heat_number)]);
    }
}

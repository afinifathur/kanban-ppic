<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductionPlanGroup extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'plan_date',
        'production_domain',
        'product_scope',
        'origin_type',
        'target_delivery_date',
        'notes',
        'active_group_key',
        'created_by',
        'updated_by',
        'archived_by',
        'archived_reason',
    ];

    protected $casts = [
        'plan_date' => 'date',
        'target_delivery_date' => 'date',
        'deleted_at' => 'datetime',
    ];

    /**
     * Compute unambiguous SHA-256 identity key distinguishing NULL vs "__NULL__" vs "".
     */
    public static function computeActiveGroupKey(
        string $planDate,
        string $title,
        string $productionDomain,
        ?string $productScope,
        string $originType = ProductionPlan::ORIGIN_NORMAL
    ): string {
        $payload = [
            $planDate,
            $title,
            $productionDomain,
            $productScope === null ? null : (string) $productScope,
        ];

        if ($originType !== ProductionPlan::ORIGIN_NORMAL) {
            $payload[] = $originType;
        }

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductionPlan::class, 'plan_group_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }
}

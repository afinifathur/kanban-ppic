<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LostWaxCastingResultTree extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_REMOVED = 'REMOVED';

    protected $fillable = [
        'lost_wax_casting_result_id',
        'lost_wax_tree_id',
        'active_tree_id',
        'barcode',
        'production_code',
        'customer',
        'item_name',
        'quantity_pcs',
        'gross_pcs',
        'defect_pcs',
        'status',
        'removed_at',
        'removed_by',
    ];

    protected $casts = [
        'quantity_pcs' => 'integer',
        'gross_pcs' => 'integer',
        'defect_pcs' => 'integer',
        'removed_at' => 'datetime',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Parent casting result header.
     */
    public function castingResult()
    {
        return $this->belongsTo(\App\Models\LostWaxCastingResult::class, 'lost_wax_casting_result_id');
    }

    /**
     * Associated physical tree.
     */
    public function tree()
    {
        return $this->belongsTo(\App\Models\LostWaxTree::class, 'lost_wax_tree_id');
    }

    /**
     * User who removed this tree during Heat Number correction.
     */
    public function remover()
    {
        return $this->belongsTo(\App\Models\User::class, 'removed_by');
    }
}

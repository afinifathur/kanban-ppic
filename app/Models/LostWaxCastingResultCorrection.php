<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LostWaxCastingResultCorrection extends Model
{
    use HasFactory;

    public const ACTION_APPEND = 'APPEND';

    public const ACTION_REMOVE = 'REMOVE';

    public const ACTION_TRANSFER = 'TRANSFER';

    protected $fillable = [
        'action',
        'batch_id',
        'lost_wax_tree_id',
        'barcode',
        'from_casting_result_id',
        'to_casting_result_id',
        'production_code',
        'quantity_pcs',
        'reason',
        'corrected_by',
        'corrected_at',
        'idempotency_key',
    ];

    protected $casts = [
        'quantity_pcs' => 'integer',
        'corrected_at' => 'datetime',
    ];

    public function tree()
    {
        return $this->belongsTo(\App\Models\LostWaxTree::class, 'lost_wax_tree_id');
    }

    public function fromCastingResult()
    {
        return $this->belongsTo(\App\Models\LostWaxCastingResult::class, 'from_casting_result_id');
    }

    public function toCastingResult()
    {
        return $this->belongsTo(\App\Models\LostWaxCastingResult::class, 'to_casting_result_id');
    }

    public function corrector()
    {
        return $this->belongsTo(\App\Models\User::class, 'corrected_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LostWaxCastingResultLegacyMapping extends Model
{
    use HasFactory;

    public const STATUS_PENDING_REVIEW = 'PENDING_REVIEW';

    public const STATUS_APPROVED = 'APPROVED';

    public const CLASSIFICATION_OPERATIONAL_SPLIT = 'OPERATIONAL_SAME_DATE_SPLIT';

    public const CLASSIFICATION_OPERATIONAL_FURNACE_MISMATCH = 'OPERATIONAL_FURNACE_MISMATCH';

    public const CLASSIFICATION_HISTORICAL_DIFF_DATE = 'HISTORICAL_DIFF_DATE_DUPLICATE';

    protected $fillable = [
        'secondary_casting_result_id',
        'primary_casting_result_id',
        'normalized_heat_number',
        'classification',
        'reason',
        'resolution_status',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];

    public function secondaryCastingResult()
    {
        return $this->belongsTo(\App\Models\LostWaxCastingResult::class, 'secondary_casting_result_id');
    }

    public function primaryCastingResult()
    {
        return $this->belongsTo(\App\Models\LostWaxCastingResult::class, 'primary_casting_result_id');
    }

    public function approver()
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }
}

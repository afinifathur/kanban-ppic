<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class LostWaxLayerControlReport extends Model
{
    public const STATUS_CONFIRMED = 'CONFIRMED';

    protected $fillable = [
        'report_number',
        'rack_id',
        'rack_label_snapshot',
        'entry_date',
        'status',
        'sand_formula_option',
        'total_tanjek',
        'total_pcs',
        'fitting_tanjek',
        'fitting_pcs',
        'flange_tanjek',
        'flange_pcs',
        'idempotency_key',
        'created_by',
        'confirmed_by',
        'confirmed_by_name_snapshot',
        'confirmed_at',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'confirmed_at' => 'datetime',
        'total_tanjek' => 'integer',
        'total_pcs' => 'integer',
        'fitting_tanjek' => 'integer',
        'fitting_pcs' => 'integer',
        'flange_tanjek' => 'integer',
        'flange_pcs' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Snapshot header Layer Control Report bersifat immutable dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Snapshot header Layer Control Report bersifat immutable dan tidak boleh dihapus.');
        });
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(LostWaxCoatingRack::class, 'rack_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LostWaxLayerControlReportItem::class, 'report_id');
    }

    public function layers(): HasMany
    {
        return $this->hasMany(LostWaxLayerControlReportLayer::class, 'report_id')->orderBy('layer_number');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(LostWaxLayerControlReportRevision::class, 'report_id')->orderBy('revision_number');
    }

    public function latestRevision(): HasOne
    {
        return $this->hasOne(LostWaxLayerControlReportRevision::class, 'report_id')->ofMany('revision_number', 'max');
    }
}

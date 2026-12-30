<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LostWaxPrintOrderLineRackAllocation extends Model
{
    protected $table = 'lost_wax_print_order_line_rack_allocations';

    protected $fillable = [
        'lost_wax_print_order_line_id',
        'perkiraan_rak',
        'qty_allocated',
        'sort_order',
    ];

    protected $casts = [
        'lost_wax_print_order_line_id' => 'integer',
        'qty_allocated' => 'integer',
        'sort_order' => 'integer',
    ];

    public function printOrderLine(): BelongsTo
    {
        return $this->belongsTo(LostWaxPrintOrderLine::class, 'lost_wax_print_order_line_id');
    }
}

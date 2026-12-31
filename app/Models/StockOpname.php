<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockOpname extends Model
{
    protected $fillable = [
        'medicine_batch_id', 'medicine_id', 'user_id', 'medicine_name',
        'medicine_code', 'user_name', 'received_date', 'expiry_date',
        'expected_quantity', 'counted_quantity', 'difference', 'notes',
        'counted_at', 'request_token',
    ];

    protected function casts(): array
    {
        return ['received_date' => 'date', 'expiry_date' => 'date', 'counted_at' => 'datetime',
            'expected_quantity' => 'integer', 'counted_quantity' => 'integer', 'difference' => 'integer'];
    }
}

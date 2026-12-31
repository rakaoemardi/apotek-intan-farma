<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use SoftDeletes;

    // Distinguish cash entered on the current sale form from legacy payment data.
    public const CASH_RECEIPT_METHOD = 'tunai_nota';

    protected $fillable = [
        'invoice_number',
        'user_id',
        'subtotal',
        'discount',
        'total',
        'paid_amount',
        'change_amount',
        'payment_method',
        'status',
        'sold_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
        ];
    }

    public function hasReceiptCash(): bool
    {
        return $this->payment_method === self::CASH_RECEIPT_METHOD
            || (float) $this->paid_amount != 0
            || (float) $this->change_amount != 0;
    }

    public function hasEditableReceiptCash(): bool
    {
        $paid = (int) round((float) $this->paid_amount * 100);
        $change = (int) round((float) $this->change_amount * 100);
        $total = (int) round((float) $this->total * 100);

        return $this->payment_method === self::CASH_RECEIPT_METHOD
            && $paid >= 0 && $change >= 0 && $total >= 0
            && $paid - $change === $total;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function details(): HasMany
    {
        return $this->hasMany(SaleDetail::class);
    }
}

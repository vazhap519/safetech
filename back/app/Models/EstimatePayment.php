<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EstimatePayment extends Model
{
    public const METHODS = [
        'bank_transfer' => 'საბანკო გადარიცხვა',
        'cash' => 'ნაღდი',
        'card' => 'ბარათი',
        'other' => 'სხვა',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        static::saved(fn (EstimatePayment $payment) => $payment->estimate?->syncPaymentStatus());
        static::deleted(fn (EstimatePayment $payment) => $payment->estimate?->syncPaymentStatus());
    }
}

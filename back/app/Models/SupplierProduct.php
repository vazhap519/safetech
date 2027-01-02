<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierProduct extends Model
{
    protected $fillable = [
        'supplier_id', 'external_code', 'name', 'brand', 'model', 'description', 'image', 'gallery',
        'product_url', 'purchase_price', 'retail_price', 'currency', 'stock_quantity', 'stock_label',
        'stock_is_lower_bound', 'in_stock', 'by_order', 'warehouse_stock', 'category_ids',
        'warranty_days', 'pack_quantity', 'is_active', 'source_present', 'last_synced_at',
    ];

    protected $hidden = ['purchase_price', 'warehouse_stock'];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'retail_price' => 'decimal:2',
            'stock_quantity' => 'decimal:2',
            'stock_is_lower_bound' => 'boolean',
            'in_stock' => 'boolean',
            'by_order' => 'boolean',
            'warehouse_stock' => 'array',
            'category_ids' => 'array',
            'gallery' => 'array',
            'warranty_days' => 'integer',
            'is_active' => 'boolean',
            'source_present' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function hasCurrentSource(): bool
    {
        $at = now()->startOfSecond();

        return $this->source_present && $this->is_active && $this->supplier?->is_active
            && $this->last_synced_at?->between($at->copy()->subHour(), $at->copy()->addMinutes(5));
    }

    public function scopeAvailable(Builder $query): Builder
    {
        $at = now();

        return $query
            ->where('is_active', true)
            ->where('source_present', true)
            ->where('in_stock', true)
            ->where('by_order', false)
            ->where('pack_quantity', '>', 0)
            ->whereColumn('stock_quantity', '>=', 'pack_quantity')
            ->whereBetween('last_synced_at', [$at->copy()->subHour(), $at->copy()->addMinutes(5)])
            ->whereHas('supplier', fn (Builder $supplier) => $supplier->where('is_active', true));
    }
}

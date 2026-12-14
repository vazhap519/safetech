<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'exchange_rate' => 'decimal:6',
            'stock_quantity' => 'decimal:2',
            'minimum_order_quantity' => 'decimal:2',
            'lead_time_days' => 'integer',
            'valid_until' => 'date',
            'is_preferred' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(QuoteCatalogItem::class, 'quote_catalog_item_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))
            ->where(fn (Builder $query): Builder => $query->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0));
    }

    public function costInGel(): float
    {
        return round((float) $this->purchase_price * max(0.000001, (float) $this->exchange_rate), 2);
    }

    public function promoteToCatalog(): void
    {
        $this->getConnection()->transaction(function (): void {
            self::query()->where('quote_catalog_item_id', $this->quote_catalog_item_id)
                ->where('id', '<>', $this->getKey())->update(['is_preferred' => false]);
            $this->forceFill(['is_preferred' => true])->saveQuietly();
            $catalogItem = $this->catalogItem()->firstOrFail();
            $catalogItem->update([
                'supplier_id' => $this->supplier_id,
                'supplier_url' => $this->product_url ?: $catalogItem->supplier_url,
                'purchase_price' => $this->purchase_price,
                'currency' => $this->currency,
                'exchange_rate' => $this->exchange_rate,
                'stock_quantity' => $this->stock_quantity,
            ]);
        });
    }
}

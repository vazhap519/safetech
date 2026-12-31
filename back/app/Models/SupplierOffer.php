<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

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
            ->whereHas('supplier', fn (Builder $query): Builder => $query->where('is_active', true))
            ->where('purchase_price', '>', 0)
            ->where('exchange_rate', '>', 0)
            ->where('stock_quantity', '>', 0)
            ->whereColumn('stock_quantity', '>=', 'minimum_order_quantity');
    }

    public function costInGel(): float
    {
        return round((float) $this->purchase_price * max(0.000001, (float) $this->exchange_rate), 2);
    }

    public function promoteToCatalog(): void
    {
        $this->getConnection()->transaction(function (): void {
            $current = self::query()->available()->whereKey($this->getKey())->lockForUpdate()->first();
            if (! $current || $current->quote_catalog_item_id !== $this->quote_catalog_item_id) {
                throw ValidationException::withMessages([
                    'offer_id' => 'გადაამოწმეთ ფასი, მინიმალური შეკვეთა და მარაგი. შეთავაზება ვერ შეირჩა.',
                ]);
            }
            $this->setRawAttributes($current->getAttributes(), true);
            self::query()->where('quote_catalog_item_id', $this->quote_catalog_item_id)
                ->where('id', '<>', $this->getKey())->update(['is_preferred' => false]);
            $this->forceFill(['is_preferred' => true])->saveQuietly();
            $catalogItem = $this->catalogItem()->firstOrFail();
            $catalogItem->update([
                'supplier_id' => $this->supplier_id,
                'supplier_url' => $this->product_url ?: ($catalogItem->supplier_id === $this->supplier_id ? $catalogItem->supplier_url : null),
                'purchase_price' => $this->purchase_price,
                'currency' => $this->currency,
                'exchange_rate' => $this->exchange_rate,
                'stock_quantity' => $this->stock_quantity,
            ]);
        });
    }
}

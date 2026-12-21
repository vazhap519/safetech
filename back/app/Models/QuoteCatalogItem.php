<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuoteCatalogItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'exchange_rate' => 'decimal:6',
            'markup_percentage' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'stock_quantity' => 'decimal:2',
            'warranty_months' => 'integer',
            'technical_specs' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(QuoteCatalogPriceHistory::class)->latest('effective_at');
    }

    public function supplierRelation(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function packageItems(): HasMany
    {
        return $this->hasMany(ServicePackageItem::class);
    }

    public function supplierOffers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class);
    }

    public function bestAvailableSupplierOffer(): ?SupplierOffer
    {
        return $this->supplierOffers()->available()
            ->orderByRaw('(purchase_price * exchange_rate) asc')
            ->orderByRaw('lead_time_days is null')
            ->orderBy('lead_time_days')
            ->first();
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            if ($item->isDirty('supplier_id')) {
                $item->supplier = $item->supplier_id
                    ? Supplier::query()->whereKey($item->supplier_id)->value('name')
                    : null;
            }
            $item->currency = strtoupper($item->currency ?: 'GEL');
            $item->exchange_rate = max(0.000001, (float) ($item->exchange_rate ?: 1));
        });

        static::saved(function (self $item): void {
            if (! $item->wasRecentlyCreated && ! $item->wasChanged(['supplier_id', 'supplier', 'purchase_price', 'currency', 'exchange_rate', 'markup_percentage', 'sale_price', 'stock_quantity'])) {
                return;
            }

            $item->priceHistory()->create([
                'changed_by' => auth()->id(),
                'supplier' => $item->supplier,
                'supplier_id' => $item->supplier_id,
                'purchase_price' => $item->purchase_price,
                'currency' => $item->currency ?: 'GEL',
                'exchange_rate' => $item->exchange_rate ?: 1,
                'markup_percentage' => $item->markup_percentage ?? 0,
                'sale_price' => $item->sale_price,
                'stock_quantity' => $item->stock_quantity,
                'effective_at' => now(),
            ]);

            $item->packageItems()->with('package')->get()->each(
                fn (ServicePackageItem $packageItem) => $packageItem->package?->recalculatePrice(),
            );
        });
    }

    public function effectiveSalePrice(float $fallback = 0): float
    {
        if (is_numeric($this->sale_price) && (float) $this->sale_price > 0) {
            return round((float) $this->sale_price, 2);
        }

        if (is_numeric($this->purchase_price) && (float) $this->purchase_price > 0) {
            $cost = (float) $this->purchase_price * max(0.000001, (float) ($this->exchange_rate ?: 1));
            $retail = round($cost * (1 + max(0, (float) $this->markup_percentage) / 100), 2);

            // Never turn an unpriced supplier offer into a public price.
            return $retail > round($cost, 2) ? $retail : 0.0;
        }

        return round(max(0, $fallback), 2);
    }
}

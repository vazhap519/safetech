<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContentCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ServicePackage extends Model
{
    use FlushesPublicContentCache;

    public const PRICE_FIXED = 'fixed';

    public const PRICE_FROM = 'from';

    public const PRICE_QUOTE = 'quote';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (ServicePackage $package): void {
            if (filled($package->slug)) {
                return;
            }

            $base = Str::slug((string) ($package->title ?: 'package')) ?: 'package';
            $candidate = $base;
            $suffix = 2;

            while (self::query()->where('slug', $candidate)->exists()) {
                $candidate = "{$base}-{$suffix}";
                $suffix++;
            }

            $package->slug = $candidate;
        });
    }

    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'display_price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'discount_percent' => 'integer',
            'calculated_price' => 'decimal:2',
            'price_complete' => 'boolean',
            'price_calculated_at' => 'datetime',
            'inclusions' => 'array',
            'is_published' => 'boolean',
            'noindex' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServicePackageItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->whereHas(
            'service',
            fn (Builder $service): Builder => $service->where('is_published', true),
        );
    }

    public function localized(string $field, string $locale): string
    {
        $translations = is_array($this->translations) ? $this->translations : [];

        return trim((string) data_get($translations, "fields.{$field}.{$locale}", $this->{$field} ?? ''));
    }

    /**
     * @return array{
     *     equipmentTotal: float,
     *     laborTotal: float,
     *     hasLaborItems: bool,
     *     equipmentComplete: bool,
     *     laborComplete: bool
     * }
     */
    public function pricingBreakdown(): array
    {
        $this->loadMissing('items.catalogItem');

        $equipmentTotal = 0.0;
        $laborTotal = 0.0;
        $hasLaborItems = false;
        $hasEquipmentItems = false;
        $equipmentComplete = true;
        $laborComplete = true;

        foreach ($this->items as $item) {
            $catalogItem = $item->catalogItem;
            $isLabor = $catalogItem && strtolower(trim((string) $catalogItem->category)) === 'labor';
            $unitPrice = $catalogItem ? $catalogItem->effectiveSalePrice() : 0.0;

            if ($isLabor) {
                $hasLaborItems = true;
                if ($unitPrice > 0) {
                    $laborTotal += $unitPrice * (float) $item->quantity;
                } else {
                    $laborComplete = false;
                }
            } else {
                $hasEquipmentItems = true;
                if ($unitPrice > 0) {
                    $equipmentTotal += $unitPrice * (float) $item->quantity;
                } else {
                    $equipmentComplete = false;
                }
            }
        }

        return [
            'equipmentTotal' => round($equipmentTotal, 2),
            'laborTotal' => round($laborTotal, 2),
            'hasLaborItems' => $hasLaborItems,
            'equipmentComplete' => $hasEquipmentItems && $equipmentComplete,
            'laborComplete' => ! $hasLaborItems || $laborComplete,
        ];
    }

    public function effectiveDiscountPercent(): ?int
    {
        $explicit = $this->discount_percent !== null ? (int) $this->discount_percent : 0;
        if ($explicit >= 1 && $explicit <= 90) {
            return $explicit;
        }

        if ($this->price_status === self::PRICE_QUOTE) {
            return null;
        }

        $display = $this->display_price !== null ? (float) $this->display_price : 0.0;
        $compare = $this->compare_at_price !== null ? (float) $this->compare_at_price : 0.0;

        if ($compare > $display && $display > 0) {
            $computed = (int) round((1 - ($display / $compare)) * 100);

            return $computed >= 1 && $computed <= 90 ? $computed : null;
        }

        return null;
    }

    /** @return array{total: float|null, complete: bool, missing: array<int, string>} */
    public function pricingSummary(): array
    {
        $this->loadMissing('items.catalogItem');
        if ($this->items->isEmpty()) {
            return ['total' => null, 'complete' => false, 'missing' => ['კომპონენტები არ არის დამატებული']];
        }

        $missing = [];
        $total = 0.0;

        foreach ($this->items as $item) {
            $catalogItem = $item->catalogItem;
            if (! $catalogItem) {
                $missing[] = 'წაშლილი კომპონენტი';

                continue;
            }

            $price = $catalogItem->effectiveSalePrice();
            if ($price <= 0) {
                $missing[] = $catalogItem->name;

                continue;
            }
            $total += $price * (float) $item->quantity;
        }

        return [
            'total' => $missing === [] ? round($total, 2) : null,
            'complete' => $missing === [],
            'missing' => array_values(array_unique($missing)),
        ];
    }

    public function recalculatePrice(): void
    {
        $summary = $this->pricingSummary();
        $this->forceFill([
            'calculated_price' => $summary['total'],
            // A fixed public price is a commercial decision and must not be
            // overwritten by component changes. "From" prices follow the
            // live catalog total automatically.
            'display_price' => $this->price_status === self::PRICE_FROM ? $summary['total'] : $this->display_price,
            'price_complete' => $summary['complete'],
            'price_calculated_at' => now(),
        ])->saveQuietly();

        self::refreshPublicContent();
    }
}

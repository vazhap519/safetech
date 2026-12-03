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

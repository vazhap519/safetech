<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContentCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServicePackage extends Model
{
    use FlushesPublicContentCache;

    public const PRICE_FIXED = 'fixed';

    public const PRICE_FROM = 'from';

    public const PRICE_QUOTE = 'quote';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'display_price' => 'decimal:2',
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
}

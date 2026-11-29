<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContentCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePackageItem extends Model
{
    use FlushesPublicContentCache;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'sort_order' => 'integer'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class, 'service_package_id');
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(QuoteCatalogItem::class, 'quote_catalog_item_id');
    }

    protected static function booted(): void
    {
        $refresh = fn (self $item) => $item->package()->first()?->recalculatePrice();
        static::saved($refresh);
        static::deleted($refresh);
    }
}

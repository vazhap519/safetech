<?php

namespace App\Http\Resources;

use App\Models\ServicePackage;
use App\Support\MultilingualContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServicePackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = $request->string('locale')->toString();
        $locale = in_array($locale, MultilingualContent::LOCALES, true) ? $locale : 'ka';
        /** @var ServicePackage $package */
        $package = $this->resource;
        $amount = $package->price_status === ServicePackage::PRICE_QUOTE
            ? null
            : ($package->display_price !== null ? (float) $package->display_price : null);
        $compareAt = $package->compare_at_price !== null && $amount !== null && (float) $package->compare_at_price > $amount
            ? (float) $package->compare_at_price
            : null;
        $breakdown = $package->pricingBreakdown();

        return [
            'id' => $package->getKey(),
            'slug' => $package->slug,
            'title' => $package->localized('title', $locale),
            'description' => $package->localized('description', $locale),
            'service' => [
                'slug' => $package->service->slug,
                'name' => MultilingualContent::valuesForField(
                    $package->service,
                    'name',
                    $package->service->name,
                )[$locale] ?: $package->service->name,
            ],
            'price' => [
                'status' => $package->price_status,
                'amount' => $amount,
                'compareAtAmount' => $compareAt,
                'discountPercent' => $package->effectiveDiscountPercent(),
                'promoBadge' => $package->localized('promo_badge', $locale),
                'equipmentAmount' => $breakdown['equipmentTotal'] > 0 ? round($breakdown['equipmentTotal'], 2) : null,
                'laborAmount' => $breakdown['laborTotal'] > 0 ? round($breakdown['laborTotal'], 2) : null,
                'hasLaborItems' => $breakdown['hasLaborItems'],
                'equipmentComplete' => $breakdown['equipmentComplete'],
                'currency' => strtoupper($package->currency ?: 'GEL'),
                'complete' => (bool) $package->price_complete,
            ],
            'inclusions' => $this->inclusions($package->inclusions),
            'warranty' => $package->localized('warranty', $locale),
            'availability' => $package->localized('availability', $locale),
            'items' => $package->items->map(function ($item): array {
                $catalog = $item->catalogItem;
                $unitPrice = $catalog->effectiveSalePrice();

                return [
                    'key' => $catalog->component_key,
                    'name' => $catalog->name,
                    'brand' => $catalog->brand,
                    'model' => $catalog->model,
                    'category' => $catalog->category,
                    'quantity' => (float) $item->quantity,
                    'unit' => $item->unit,
                    'unitPrice' => $unitPrice > 0 ? $unitPrice : null,
                    'lineTotal' => $unitPrice > 0 ? round($unitPrice * (float) $item->quantity, 2) : null,
                    'warrantyMonths' => $catalog->warranty_months,
                ];
            })->values(),
            'seo' => [
                'title' => $package->localized('seo_title', $locale),
                'description' => $package->localized('seo_description', $locale),
                'noindex' => (bool) $package->noindex,
            ],
        ];
    }

    private function inclusions(mixed $inclusions): array
    {
        $values = is_array($inclusions) ? $inclusions : [];

        return collect(['installation', 'cabling', 'transport', 'tax'])
            ->mapWithKeys(fn (string $key): array => [$key => (bool) ($values[$key] ?? false)])
            ->all();
    }
}

<?php

namespace Database\Seeders\Concerns;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\ServicePackage;

/**
 * Shared idempotent seeding logic for ready-made service packages.
 *
 * Preserves administrator edits (prices, titles, descriptions, visibility)
 * across repeated production deploys while automatically keeping component
 * links and complete catalog price calculations in sync.
 */
trait SeedsServicePackages
{
    /**
     * @param  array<int, array<string, mixed>>  $definitions
     */
    protected function seedPackages(array $definitions): void
    {
        foreach ($definitions as $definition) {
            $service = Service::query()->where('slug', $definition['service'])->first();
            if (! $service) {
                continue;
            }

            $items = collect($definition['items'])->map(function (array $item) use ($service): ?array {
                $catalog = QuoteCatalogItem::query()
                    ->where('service_id', $service->getKey())
                    ->where('component_key', $item[0])
                    ->where('is_active', true)
                    ->first();

                if (! $catalog) {
                    return null;
                }

                return [
                    'catalog' => $catalog,
                    'quantity' => $item[1],
                    'unit' => $item[2] ?? 'ც',
                ];
            })->filter();

            if ($items->isEmpty()) {
                continue;
            }

            $calculatedPrice = round($items->sum(
                fn (array $item): float => $item['catalog']->effectiveSalePrice() * (float) $item['quantity'],
            ), 2);

            $warranty = $definition['warranty'] ?? [
                'ka' => 'გარანტია განისაზღვრება შერჩეული მოწყობილობებისა და შესრულებული სამუშაოს მიხედვით.',
                'en' => 'Warranty depends on the selected equipment and completed work.',
                'ru' => 'Гарантия зависит от выбранного оборудования и выполненных работ.',
            ];

            $availability = $definition['availability'] ?? [
                'ka' => 'ხელმისაწვდომობა და ვადები დასტურდება შეთავაზების მომზადებისას.',
                'en' => 'Availability and schedule are confirmed when the quote is prepared.',
                'ru' => 'Наличие и сроки подтверждаются при подготовке предложения.',
            ];

            $package = ServicePackage::query()->firstOrCreate(
                ['slug' => $definition['slug']],
                [
                    'service_id' => $service->getKey(),
                    'title' => $definition['title']['ka'],
                    'description' => $definition['description']['ka'],
                    'translations' => [
                        'fields' => [
                            'title' => $definition['title'],
                            'description' => $definition['description'],
                            'warranty' => $warranty,
                            'availability' => $availability,
                        ],
                    ],
                    'price_status' => $definition['price_status'] ?? ServicePackage::PRICE_FROM,
                    'display_price' => $calculatedPrice > 0 ? $calculatedPrice : null,
                    'currency' => 'GEL',
                    'inclusions' => $definition['inclusions'],
                    'warranty' => $warranty['ka'],
                    'availability' => $availability['ka'],
                    'is_published' => $definition['is_published'] ?? true,
                    'noindex' => false,
                    'sort_order' => $definition['sort'],
                    'seo_title' => $definition['title']['ka'].' | SafeTech',
                    'seo_description' => $definition['description']['ka'],
                ],
            );

            foreach ($items->values() as $position => $item) {
                $package->items()->firstOrCreate(
                    ['quote_catalog_item_id' => $item['catalog']->getKey()],
                    [
                        'quantity' => $item['quantity'],
                        'unit' => $item['unit'],
                        'sort_order' => $position + 1,
                    ],
                );
            }

            $package->refresh();
            $summary = $package->pricingSummary();

            // Recalculate automatically for newly seeded packages or when all
            // catalog prices are filled. Never wipe a manually entered admin
            // display_price back to null when catalog prices are still empty.
            if ($package->wasRecentlyCreated || $summary['complete'] || $package->display_price === null) {
                $package->recalculatePrice();
            }
        }
    }
}

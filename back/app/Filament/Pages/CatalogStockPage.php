<?php

namespace App\Filament\Pages;

use App\Filament\Resources\QuoteCatalogItemResource;
use App\Filament\Support\NavigationGroup;
use App\Models\CatalogPriceImport;
use App\Models\QuoteCatalogItem;
use App\Models\Supplier;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class CatalogStockPage extends Page
{
    protected static ?string $title = 'კრიტიკული მარაგი და მომწოდებლის ფასები';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected string $view = 'filament.pages.catalog-stock';

    public string $itemId = '';

    public static function canAccess(): bool
    {
        return QuoteCatalogItemResource::canViewAny();
    }

    protected function getViewData(): array
    {
        $items = QuoteCatalogItem::query()->orderBy('name')->get(['id', 'name', 'sku', 'is_active', 'stock_quantity']);
        $critical = $items->filter(fn (QuoteCatalogItem $item): bool => $item->is_active
            && $item->stock_quantity !== null && (float) $item->stock_quantity <= 5)->sortBy('stock_quantity');
        $item = $items->find((int) $this->itemId);

        return [
            'items' => $items,
            'critical' => $critical,
            'depleted' => $critical->where('stock_quantity', '<=', 0)->count(),
            'history' => $item ? $this->priceHistory($item) : collect(),
        ];
    }

    private function priceHistory(QuoteCatalogItem $item): Collection
    {
        $points = collect();
        $imports = CatalogPriceImport::query()->where('created_at', '>=', now()->subDays(90))->oldest('id')->lazyById();
        foreach ($imports as $batch) {
            foreach ((array) $batch->snapshot as $entry) {
                if ((int) $entry['item_id'] !== $item->getKey()) {
                    continue;
                }

                foreach ($entry['offers_after'] ?? [] as $offer) {
                    $points->push([
                        'supplier_id' => $offer['supplier_id'],
                        'date' => $batch->created_at->format('Y-m-d H:i'),
                        'cost' => round((float) $offer['purchase_price'] * (float) $offer['exchange_rate'], 2),
                        'rolled_back' => $batch->rolled_back_at !== null,
                    ]);
                }
            }
        }

        $names = Supplier::query()->whereKey($points->pluck('supplier_id')->unique()->all())->pluck('name', 'id');

        return $points->groupBy('supplier_id')->mapWithKeys(fn (Collection $rows, int $id): array => [
            $id => ['name' => $names->get($id, "#{$id}"), 'points' => $rows->take(-30)],
        ]);
    }
}

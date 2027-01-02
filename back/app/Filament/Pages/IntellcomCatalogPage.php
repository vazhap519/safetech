<?php

namespace App\Filament\Pages;

use App\Filament\Resources\QuoteCatalogItemResource;
use App\Filament\Support\NavigationGroup;
use App\Models\User;
use App\Support\Catalog\IntellcomCatalog;
use Filament\Facades\Filament;
use Filament\Pages\Page;

class IntellcomCatalogPage extends Page
{
    protected static ?string $title = 'Intellcom • შიდა კატალოგი';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected string $view = 'filament.pages.intellcom-catalog';

    public string $search = '';

    public string $warehouse = '';

    public string $category = '';

    public bool $onlyAvailable = false;

    public int $pageNumber = 1;

    public function clearCatalogFilters(): void
    {
        $this->reset('search', 'warehouse', 'category', 'onlyAvailable', 'pageNumber');
    }

    public function updated(string $field): void
    {
        if ($field !== 'pageNumber') {
            $this->pageNumber = 1;
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return app(IntellcomCatalog::class)->configured()
            && $user instanceof User
            && $user->canAccessPanel(Filament::getPanel('admin'))
            && QuoteCatalogItemResource::canViewAny();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $snapshot = app(IntellcomCatalog::class)->snapshot();
        $stamp = $snapshot['generated_at'] ?? 0;
        $fresh = $stamp >= now()->timestamp - 3600 && $stamp <= now()->timestamp + 300;
        $term = mb_strtolower(trim($this->search));
        $items = collect($snapshot['products'] ?? [])->filter(function (array $item) use ($term, $fresh, $snapshot): bool {
            $stock = $this->warehouse === '' ? $item : ($item['stock'][$this->warehouse] ?? null);

            return $stock !== null
                && (! $this->onlyAvailable || ($fresh && $stock['available'] && ! $item['by_order']
                    && IntellcomCatalog::hasFullPack($stock, $item['pack'])
                    && ! IntellcomCatalog::stockConflict($item, $snapshot['locations'] ?? [])))
                && ($this->category === '' || in_array((int) $this->category, $item['categories'], true))
                && ($term === '' || str_contains(mb_strtolower(implode(' ', [
                    $item['code'], $item['brand'], $item['model'], $item['name'],
                ])), $term));
        });

        $pages = max(1, (int) ceil($items->count() / 12));
        $current = max(1, min($this->pageNumber, $pages));

        return [
            'total' => count($snapshot['products'] ?? []),
            'pages' => $pages,
            'current' => $current,
            'fresh' => $fresh,
            'checked' => $stamp ? now()->setTimestamp($stamp)->timezone('Asia/Tbilisi')->format('d.m.Y H:i') : null,
            'locations' => $snapshot['locations'] ?? [],
            'groups' => $snapshot['groups'] ?? [],
            'count' => $items->count(),
            'items' => $items->forPage($current, 12),
        ];
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\CatalogStockPage;
use App\Models\CatalogPriceImport;
use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogStockPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_shows_critical_stock_and_selected_supplier_history(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        $this->actingAs($owner);
        config(['cms.admin.email' => 'another@example.test']);
        $this->assertFalse(CatalogStockPage::canAccess());
        config(['cms.admin.email' => $owner->email]);
        $service = Service::query()->create([
            'name' => 'CCTV', 'title' => 'CCTV', 'slug' => 'stock-page-test',
            'description' => 'CCTV', 'is_published' => true,
        ]);
        $item = QuoteCatalogItem::query()->create([
            'service_id' => $service->id, 'component_key' => 'stock-camera',
            'name' => 'Stock Camera', 'category' => 'camera', 'markup_percentage' => 20,
            'stock_quantity' => 0, 'is_active' => true,
        ]);
        $supplier = Supplier::query()->create(['name' => 'History Supplier']);
        CatalogPriceImport::query()->create([
            'row_count' => 1,
            'rolled_back_at' => now(),
            'snapshot' => [[
                'item_id' => $item->id,
                'offers_after' => [[
                    'supplier_id' => $supplier->id,
                    'purchase_price' => '100.00',
                    'exchange_rate' => '2.700000',
                ]],
            ]],
        ]);

        QuoteCatalogItem::create(['service_id' => $service->id, 'name' => 'Cable A', 'component_key' => 'cable-a',
            'category' => 'cable', 'supplier' => 'Supply A', 'stock_quantity' => 15, 'purchase_price' => 21, 'currency' => 'USD',
            'sale_price' => 85, 'is_active' => true]);
        Livewire::test(CatalogStockPage::class)
            ->assertSee('Cable A')->assertSee('21.00 USD')->assertSee('85.00 ₾')->assertSee('Supply A')
            ->set('search', 'Supply A')->assertViewHas('products', fn ($rows) => $rows->total() === 1)->assertSee('85.00 ₾')
            ->set('search', '')->set('category', 'camera')->assertDontSee('85.00 ₾')
            ->set('category', '')->set('criticalOnly', true)->assertDontSee('85.00 ₾')
            ->assertSee('Stock Camera')
            ->assertDontSee('History Supplier')
            ->set('itemId', (string) $item->id)
            ->assertSee('History Supplier')
            ->assertSee('270.00')
            ->assertSee('იმპორტი გაუქმებულია')
            ->set('itemId', '')
            ->assertDontSee('History Supplier');
    }
}

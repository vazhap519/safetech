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
        $this->actingAs(User::factory()->create(['is_admin' => true]));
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

        Livewire::test(CatalogStockPage::class)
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

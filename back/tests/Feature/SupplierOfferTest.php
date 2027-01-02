<?php

namespace Tests\Feature;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Support\Calculators\CctvSupplierDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SupplierOfferTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_does_not_revive_expired_or_disabled_prices_from_the_catalog(): void
    {
        $item = $this->catalogItem();
        $supplier = Supplier::create(['name' => 'QA Partner', 'is_active' => true]);
        $item->update(['supplier_id' => $supplier->id, 'supplier_url' => 'https://example.test/item', 'purchase_price' => 99]);
        $offer = $item->supplierOffers()->create([
            'supplier_id' => $supplier->id, 'purchase_price' => 42, 'currency' => 'EUR',
            'stock_quantity' => 10, 'valid_until' => today()->subDay(), 'is_preferred' => true,
        ]);
        $links = fn () => CctvSupplierDirectory::linksForCatalogItem($item->fresh());
        $this->assertNull($links()[0]['price']);
        $this->assertFalse($links()[0]['is_preferred']);
        $offer->update(['valid_until' => today()]);
        $this->assertSame('QA Partner (42.00 EUR)', CctvSupplierDirectory::linkLabel($links()[0]));
        $offer->update(['is_active' => false]);
        $this->assertNull($links()[0]['price']);
        $offer->update(['is_active' => true, 'product_url' => 'https://example.test/offer']);
        $supplier->update(['is_active' => false]);
        $this->assertSame([], $links());
    }

    public function test_promotion_rechecks_stock_after_an_offer_was_selected(): void
    {
        $item = $this->catalogItem();
        $supplier = Supplier::query()->create(['name' => 'Test', 'is_active' => true]);
        $offer = SupplierOffer::query()->create([
            'quote_catalog_item_id' => $item->getKey(), 'supplier_id' => $supplier->getKey(),
            'purchase_price' => 10, 'currency' => 'GEL', 'exchange_rate' => 1,
            'stock_quantity' => 4, 'minimum_order_quantity' => 4, 'is_active' => true,
        ]);
        $this->assertTrue($offer->is($item->bestAvailableSupplierOffer()));
        $offer->fresh()->update(['stock_quantity' => 3]);
        $before = $item->fresh()->getAttributes();
        try {
            $offer->promoteToCatalog();
            $this->fail('Insufficient stock must stop promotion.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('offer_id', $exception->errors());
        }
        $this->assertSame($before, $item->fresh()->getAttributes());
    }

    public function test_best_available_offer_compares_gel_cost_and_can_be_promoted(): void
    {
        $item = $this->catalogItem();
        $supplierA = Supplier::query()->create(['name' => 'Supplier A', 'is_active' => true]);
        $supplierB = Supplier::query()->create(['name' => 'Supplier B', 'is_active' => true]);
        SupplierOffer::query()->create([
            'quote_catalog_item_id' => $item->getKey(), 'supplier_id' => $supplierA->getKey(),
            'purchase_price' => 100, 'currency' => 'USD', 'exchange_rate' => 2.70,
            'stock_quantity' => 10, 'minimum_order_quantity' => 1, 'is_active' => true,
        ]);
        $best = SupplierOffer::query()->create([
            'quote_catalog_item_id' => $item->getKey(), 'supplier_id' => $supplierB->getKey(),
            'purchase_price' => 250, 'currency' => 'GEL', 'exchange_rate' => 1,
            'stock_quantity' => 4, 'minimum_order_quantity' => 1, 'is_active' => true,
        ]);

        $item->update(['supplier_id' => $supplierA->id, 'supplier_url' => 'https://a.example.test/product']);
        $this->assertTrue($best->is($item->bestAvailableSupplierOffer()));
        $best->promoteToCatalog();
        $item->refresh();
        $this->assertSame($supplierB->getKey(), $item->supplier_id);
        $this->assertNull($item->supplier_url);
        $item->update(['supplier_url' => 'https://b.example.test/product']);
        $best->promoteToCatalog();
        $this->assertSame('https://b.example.test/product', $item->refresh()->supplier_url);
        $this->assertSame(250.0, (float) $item->purchase_price);
        $this->assertSame('GEL', $item->currency);
        $this->assertSame(4.0, (float) $item->stock_quantity);
        $this->assertTrue($best->fresh()->is_preferred);
    }

    public function test_expired_and_out_of_stock_offers_are_not_selected(): void
    {
        $item = $this->catalogItem();
        foreach ([
            ['name' => 'Expired', 'valid_until' => today()->subDay(), 'stock_quantity' => 10],
            ['name' => 'Unknown', 'valid_until' => null, 'stock_quantity' => null],
            ['name' => 'Insufficient', 'valid_until' => null, 'stock_quantity' => 0.5],
            ['name' => 'Empty', 'valid_until' => null, 'stock_quantity' => 0],
        ] as $index => $data) {
            $supplier = Supplier::query()->create(['name' => $data['name'], 'is_active' => true]);
            SupplierOffer::query()->create([
                'quote_catalog_item_id' => $item->getKey(), 'supplier_id' => $supplier->getKey(),
                'purchase_price' => 10 + $index, 'currency' => 'GEL', 'exchange_rate' => 1,
                'stock_quantity' => $data['stock_quantity'], 'minimum_order_quantity' => 1,
                'valid_until' => $data['valid_until'], 'is_active' => true,
            ]);
        }

        $this->assertNull($item->bestAvailableSupplierOffer());
    }

    private function catalogItem(): QuoteCatalogItem
    {
        $service = Service::query()->create([
            'name' => 'CCTV', 'title' => 'CCTV', 'slug' => 'supplier-offer-test',
            'description' => 'CCTV', 'is_published' => true,
        ]);

        return QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'camera-offer-test',
            'name' => 'Camera', 'category' => 'camera', 'markup_percentage' => 50, 'is_active' => true,
        ]);
    }
}

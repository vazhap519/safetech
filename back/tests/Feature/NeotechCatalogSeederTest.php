<?php

namespace Tests\Feature;

use App\Filament\Pages\CatalogPriceImportPage;
use App\Filament\Resources\QuoteCatalogItemResource;
use App\Models\QuoteCatalogItem;
use App\Models\ServicePackage;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Support\Catalog\CatalogPriceImporter;
use Database\Seeders\IntercomConfiguratorSeeder;
use Database\Seeders\NeotechCatalogPriceSeeder;
use Database\Seeders\QuoteCatalogSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Database\Seeders\ServicePackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class NeotechCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedAll(): void
    {
        $this->seed([
            ServiceCatalogSeeder::class,
            IntercomConfiguratorSeeder::class,
            QuoteCatalogSeeder::class,
            ServicePackageSeeder::class,
        ]);
    }

    public function test_neotech_seed_prices_are_flagged_and_unknown_stock_is_not_a_confirmed_offer(): void
    {
        $this->seedAll();
        $supplier = Supplier::query()->where('name', NeotechCatalogPriceSeeder::SUPPLIER_NAME)->firstOrFail();
        $items = QuoteCatalogItem::query()->where('supplier_id', $supplier->getKey())->get();
        $this->assertGreaterThanOrEqual(64, $items->count());
        $equal = $items->filter(fn ($item) => (float) $item->purchase_price > 0 && $item->sale_price === $item->purchase_price);
        $this->assertNotEmpty($equal);
        foreach ($equal as $item) {
            $this->assertSame('ფასები ემთხვევა', QuoteCatalogItemResource::priceReview($item));
        }
        $this->assertSame(0, SupplierOffer::query()->where('supplier_id', $supplier->getKey())
            ->whereNull('stock_quantity')->available()->count());
    }

    public function test_neotech_seeder_populates_verified_supplier_offers_and_ready_kits(): void
    {
        $this->seedAll();

        $supplier = Supplier::query()->where('name', NeotechCatalogPriceSeeder::SUPPLIER_NAME)->first();
        $this->assertNotNull($supplier);
        $this->assertSame('https://shop.neotech.ge/', $supplier->website);

        $seeder = app(NeotechCatalogPriceSeeder::class);
        $expectedEntries = array_merge($seeder->kitCatalogItems(), $seeder->componentEntries());

        $this->assertCount(8, $seeder->kitCatalogItems());
        $this->assertCount(56, $seeder->componentEntries());

        foreach ($expectedEntries as $entry) {
            $item = QuoteCatalogItem::query()
                ->whereHas('service', fn ($q) => $q->where('slug', $entry['service']))
                ->where('component_key', $entry['component_key'])
                ->first();

            $this->assertNotNull($item, "Missing QuoteCatalogItem {$entry['service']}:{$entry['component_key']}");
            $this->assertTrue($item->is_active, "Item {$entry['component_key']} should stay active.");
            $this->assertSame((float) $entry['price'], $item->effectiveSalePrice());
            $this->assertSame($supplier->getKey(), $item->supplier_id);

            $offer = SupplierOffer::query()
                ->where('quote_catalog_item_id', $item->getKey())
                ->where('supplier_id', $supplier->getKey())
                ->first();

            $this->assertNotNull($offer, "Missing NeoTech SupplierOffer for {$entry['component_key']}");
            $this->assertSame((float) $entry['price'], (float) $offer->purchase_price);
            $this->assertSame('GEL', $offer->currency);
        }

        // All 8 factory ready kits from shop.neotech.ge must be complete and publicly priced.
        $expectedKitPrices = [
            'hikvision-wifi-2cam-4mp-nvs-kit' => 575.0,
            'hikvision-4cam-outdoor-hdtvi-kit' => 661.0,
            'hikvision-4cam-hybrid-acusense-kit' => 661.0,
            'hikvision-8cam-hybrid-hdtvi-kit' => 1062.0,
            'hikvision-8cam-outdoor-hdtvi-kit' => 1081.0,
            'hikvision-ds-kis203t-analog-intercom-kit' => 391.0,
            'hikvision-ds-kis605-pc-ip-intercom-kit' => 608.0,
            'hikvision-ds-kis602b-modular-ip-intercom-kit' => 1085.0,
        ];

        foreach ($expectedKitPrices as $slug => $price) {
            $package = ServicePackage::query()->where('slug', $slug)->first();
            $this->assertNotNull($package, "Missing NeoTech kit package: {$slug}");
            $this->assertTrue($package->price_complete, "Kit package {$slug} should be price_complete.");
            $this->assertSame($price, (float) $package->calculated_price);
            $this->assertSame($price, (float) $package->display_price);
        }

        // Installation labor and unpriced 8TB HDD must remain unpriced (never fabricated).
        $labor = QuoteCatalogItem::query()->where('component_key', 'camera-installation')->firstOrFail();
        $this->assertNull($labor->purchase_price);
        $this->assertNull($labor->sale_price);

        $storage = QuoteCatalogItem::query()->where('component_key', 'storage')->firstOrFail();
        $this->assertNull($storage->purchase_price);
        $this->assertNull($storage->sale_price);
    }

    public function test_re_running_seeders_never_overwrites_admin_or_excel_prices_and_preserves_kits(): void
    {
        $this->seedAll();

        $camera = QuoteCatalogItem::query()
            ->whereHas('service', fn ($q) => $q->where('slug', 'security-camera-installation'))
            ->where('component_key', 'ip-camera-4mp')
            ->firstOrFail();

        $customSupplier = Supplier::query()->create(['name' => 'Custom Distributor']);
        $camera->update([
            'supplier_id' => $customSupplier->getKey(),
            'brand' => 'Dahua',
            'model' => 'IPC-HFW2449S-S-IL',
            'sku' => 'DH-2449',
            'purchase_price' => 190.00,
            'markup_percentage' => 25,
            'sale_price' => 240.00,
        ]);

        // Re-run both deploy seeders (syncCatalog + NeotechCatalogPriceSeeder + ServicePackageSeeder).
        $this->seed([
            QuoteCatalogSeeder::class,
            ServicePackageSeeder::class,
        ]);

        $camera->refresh();
        $this->assertSame('Dahua', $camera->brand);
        $this->assertSame('IPC-HFW2449S-S-IL', $camera->model);
        $this->assertSame(190.0, (float) $camera->purchase_price);
        $this->assertSame(240.0, (float) $camera->sale_price);
        $this->assertSame($customSupplier->getKey(), $camera->supplier_id);

        // Kit catalog items must still be active after syncCatalog().
        $this->assertSame(8, QuoteCatalogItem::query()->where('category', 'kit')->where('is_active', true)->count());
    }

    public function test_catalog_excel_export_round_trips_cleanly_through_price_importer(): void
    {
        $this->seedAll();

        $owner = User::factory()->create(['is_admin' => true]);
        $this->actingAs($owner);
        config(['cms.admin.email' => $owner->email]);
        $item = QuoteCatalogItem::where('is_active', true)->firstOrFail();
        $supplier = Supplier::create(['name' => 'Roundtrip QA']);
        $item->update(['supplier_id' => $supplier->id, 'purchase_price' => 50]);
        $offer = $item->supplierOffers()->create([
            'supplier_id' => $supplier->id, 'purchase_price' => 42,
            'minimum_order_quantity' => 12, 'lead_time_days' => 7,
            'valid_until' => '2025-01-01', 'is_active' => false,
        ]);
        $before = $offer->refresh()->getAttributes();
        $page = new CatalogPriceImportPage;
        $response = $page->exportCatalogXlsx();

        if ($response instanceof BinaryFileResponse) {
            $path = $response->getFile()->getPathname();
            $preview = app(CatalogPriceImporter::class)->preview($path, 'xlsx');
            @unlink($path);
        } else {
            $path = tempnam(sys_get_temp_dir(), 'catalog-export-csv-');
            file_put_contents($path, (string) $response->getContent());
            $preview = app(CatalogPriceImporter::class)->preview($path, 'csv');
            @unlink($path);
        }

        $activeCount = QuoteCatalogItem::query()->where('is_active', true)->count();
        $this->assertSame($activeCount, $preview['valid']);
        $this->assertSame(0, $preview['invalid']);
        $row = collect($preview['rows'])->firstWhere('item_id', $item->id);
        $row['data']['sale_price'] = '99';
        app(CatalogPriceImporter::class)->import([$row]);
        $this->assertSame('99.00', $item->refresh()->sale_price);
        $this->assertSame($before, $offer->refresh()->getAttributes());

        $file = tempnam(sys_get_temp_dir(), 'qa-offer-');
        try {
            file_put_contents($file, "component_key,service_slug,supplier,purchase_price,offer_only,catalog_only\n".$item->component_key.','.$item->service->slug.',Roundtrip QA,50,1,0');
            $row = app(CatalogPriceImporter::class)->preview($file, 'csv')['rows'][0];
        } finally {
            unlink($file);
        }
        app(CatalogPriceImporter::class)->import([$row]);
        $this->assertSame('50.00', $offer->refresh()->purchase_price);
        $this->assertFalse($offer->is_active);

        $row['data']['catalog_only'] = '1';
        $this->expectException(\RuntimeException::class);
        app(CatalogPriceImporter::class)->import([$row]);
    }
}

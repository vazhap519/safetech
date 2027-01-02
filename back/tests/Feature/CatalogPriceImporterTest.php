<?php

namespace Tests\Feature;

use App\Models\CatalogPriceImport;
use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Support\Catalog\CatalogPriceImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

class CatalogPriceImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_switch_cannot_carry_over_old_cost_currency_or_stock(): void
    {
        $service = Service::create(['name' => 'QA', 'title' => 'QA', 'slug' => 'switch', 'description' => 'QA', 'is_published' => true]);
        $supplier = Supplier::create(['name' => 'Original']);
        $item = QuoteCatalogItem::create(['service_id' => $service->id, 'component_key' => 'switch', 'category' => 'network',
            'name' => 'Switch', 'supplier_id' => $supplier->id, 'purchase_price' => 20, 'currency' => 'USD',
            'exchange_rate' => 2.7, 'stock_quantity' => 9, 'is_active' => true]);
        $path = tempnam(sys_get_temp_dir(), 'supplier-');
        $importer = app(CatalogPriceImporter::class);
        try {
            foreach ([
                "component_key,supplier,purchase_price,stock\nswitch,New,25,8",
                "component_key,supplier,purchase_price,currency\nswitch,New,25,GEL",
                "component_key,supplier,currency,stock\nswitch,New,GEL,8",
            ] as $csv) {
                file_put_contents($path, $csv);
                $preview = $importer->preview($path, 'csv');
                $this->assertSame(1, $preview['invalid']);
                try {
                    $importer->import($preview['rows']);
                    $this->fail('Incomplete supplier switch was accepted');
                } catch (\RuntimeException $exception) {
                    $this->assertStringContainsString('იმპორტამდე', $exception->getMessage());
                }
            }
            $this->assertSame($supplier->id, $item->refresh()->supplier_id);
            $this->assertDatabaseCount('suppliers', 1);
            file_put_contents($path, "component_key,supplier,purchase_price,currency,stock\nswitch,New,25,GEL,0");
            $importer->import($importer->preview($path, 'csv')['rows']);
            $this->assertSame('New', $item->refresh()->supplier);
            $this->assertSame('0.00', $item->stock_quantity);
            $this->assertSame('1.000000', $item->exchange_rate);
            $this->assertSame('25.00', $item->purchase_price);
        } finally {
            unlink($path);
        }
    }

    public function test_stale_preview_rolls_back_the_whole_file_after_price_or_offer_edits(): void
    {
        $service = Service::create(['name' => 'QA', 'title' => 'QA', 'slug' => 'stale', 'description' => 'QA', 'is_published' => true]);
        foreach (['first', 'second'] as $key) {
            $items[$key] = QuoteCatalogItem::create(['service_id' => $service->id, 'component_key' => $key, 'category' => 'network',
                'name' => $key, 'sale_price' => 75, 'is_active' => true]);
        }
        $supplier = Supplier::create(['name' => 'QA Supplier']);
        $offer = $items['second']->supplierOffers()->create(['supplier_id' => $supplier->id, 'purchase_price' => 10]);
        $path = tempnam(sys_get_temp_dir(), 'stale-');
        $importer = app(CatalogPriceImporter::class);
        try {
            file_put_contents($path, "component_key,sale_price,supplier,purchase_price\nfirst,90,QA Supplier,12\nsecond,90,QA Supplier,12\n");
            foreach ([$items['second'], $offer] as $record) {
                $preview = $importer->preview($path, 'csv');
                $record->update($record instanceof SupplierOffer ? ['purchase_price' => 15] : ['sale_price' => 95]);
                try {
                    $importer->import($preview['rows']);
                    $this->fail('Stale import accepted');
                } catch (\RuntimeException $error) {
                    $this->assertStringContainsString('ხელახლა', $error->getMessage());
                }
                $this->assertSame('75.00', $items['first']->refresh()->sale_price);
                $this->assertSame('95.00', $items['second']->refresh()->sale_price);
                $this->assertDatabaseCount('supplier_offers', 1);
                $this->assertDatabaseCount('catalog_price_imports', 0);
            }
            $this->assertSame('15.00', $offer->refresh()->purchase_price);
        } finally {
            unlink($path);
        }
    }

    public function test_currency_changes_cannot_reuse_an_unrelated_exchange_rate(): void
    {
        $service = Service::create(['name' => 'FX', 'title' => 'FX', 'slug' => 'fx', 'description' => 'FX', 'is_published' => true]);
        $item = QuoteCatalogItem::create(['service_id' => $service->id, 'component_key' => 'fx', 'category' => 'network',
            'name' => 'FX', 'currency' => 'USD', 'exchange_rate' => 2.7, 'purchase_price' => 100, 'markup_percentage' => 20, 'is_active' => true]);
        $importer = app(CatalogPriceImporter::class);
        $path = tempnam(sys_get_temp_dir(), 'currency-');
        try {
            file_put_contents($path, "component_key,currency,purchase_price\nfx,GEL,100\nfx,EUR,100\n");
            $preview = $importer->preview($path, 'csv');
            $batch = $importer->importWithHistory([$preview['rows'][0]]);
            $this->assertSame(120.0, $item->refresh()->effectiveSalePrice());
            $this->assertSame('1.000000', $item->exchange_rate);
            $this->assertSame(1, $preview['invalid']);
            $importer->rollback($batch);
            $this->assertSame(324.0, $item->refresh()->effectiveSalePrice());
            file_put_contents($path, "component_key,exchange_rate\nfx,3.1\n");
            $this->assertSame(1, $importer->preview($path, 'csv')['invalid']);

            file_put_contents($path, "component_key,currency,exchange_rate\nfx,EUR,\nfx,GEL,2.7\nfx,EUR,3.1\n");
            $preview = $importer->preview($path, 'csv');
            $this->assertSame(2, $preview['invalid']);
            $this->expectException(\RuntimeException::class);
            $importer->import([$preview['rows'][0]]);
        } finally {
            unlink($path);
        }
    }

    public function test_partial_files_preserve_omitted_catalog_and_offer_fields(): void
    {
        $service = Service::create(['name' => 'QA', 'title' => 'QA', 'slug' => 'partial', 'description' => 'QA', 'is_published' => true]);
        $supplier = Supplier::create(['name' => 'QA Partner']);
        $prices = ['purchase_price' => 20, 'currency' => 'USD', 'exchange_rate' => 2.7, 'stock_quantity' => 7];
        $item = QuoteCatalogItem::create($prices + ['service_id' => $service->id, 'component_key' => 'partial', 'category' => 'network',
            'name' => 'Test', 'supplier_id' => $supplier->id, 'sale_price' => 80, 'markup_percentage' => 30, 'is_active' => true]);
        $offer = $item->supplierOffers()->create($prices + ['supplier_id' => $supplier->id, 'minimum_order_quantity' => 5,
            'lead_time_days' => 10, 'valid_until' => '2028-01-01']);
        $importer = app(CatalogPriceImporter::class);
        $path = tempnam(sys_get_temp_dir(), 'partial-');
        try {
            file_put_contents($path, "component_key,stock\npartial,0\n");
            $importer->import($importer->preview($path, 'csv')['rows']);
            $this->assertSame('0.00', $item->refresh()->stock_quantity);
            $this->assertSame($supplier->id, $item->supplier_id);
            $this->assertSame('80.00', $item->sale_price);
            $this->assertSame('20.00', $item->purchase_price);
            $this->assertSame('30.00', $item->markup_percentage);
            $this->assertSame('USD', $item->currency);
            $this->assertSame('2.700000', $item->exchange_rate);

            file_put_contents($path, "component_key,supplier,purchase_price,offer_only\npartial,QA Partner,21,1\n");
            $importer->import($importer->preview($path, 'csv')['rows']);
            $this->assertSame('21.00', $offer->refresh()->purchase_price);
            $this->assertSame('USD', $offer->currency);
            $this->assertSame('2.700000', $offer->exchange_rate);
            $this->assertSame('7.00', $offer->stock_quantity);
            $this->assertSame('5.00', $offer->minimum_order_quantity);
            $this->assertSame(10, $offer->lead_time_days);
            $this->assertSame('2028-01-01', $offer->valid_until->toDateString());
        } finally {
            unlink($path);
        }
    }

    public function test_explicit_zero_markup_and_stock_are_not_missing_values(): void
    {
        $service = Service::create(['name' => 'QA', 'title' => 'QA', 'slug' => 'zero-import', 'description' => 'QA', 'is_published' => true]);
        $item = QuoteCatalogItem::create(['service_id' => $service->id, 'component_key' => 'zero-test', 'category' => 'network',
            'name' => 'Test', 'sale_price' => 75, 'stock_quantity' => 8, 'is_active' => true]);
        $path = tempnam(sys_get_temp_dir(), 'zero-');
        $importer = app(CatalogPriceImporter::class);
        try {
            file_put_contents($path, implode("\n", [
                "\xEF\xBB\xBFcomponent_key,purchase_price,exchange_rate,markup_percentage,stock_quantity,minimum_order_quantity,valid_until,sale_price,currency",
                'zero-test,100,1,0,0,1,2028-02-29,',
                'zero-test,100,0,20,1,1,',
                'zero-test,100,1,20,1,0,',
                'zero-test,100,1,20,1,1,2027-02-29',
                'zero-test,100,,,1,,',
                'zero-test,1e999,1,1,1,1,',
                'zero-test,100,0.0000001,1,1,1,,,USD',
                'zero-test,100,1,10000,1,1,',
                'zero-test,100,1,1,10000000000,1,',
                'zero-test,100,1,1,1,0.001,',
                'zero-test,100.001,1,1,1,1,',
                'zero-test,9999999999.99,1e-6,9999.99,0.01,0.01,,,USD',
            ]));
            $preview = $importer->preview($path, 'csv');
        } finally {
            unlink($path);
        }
        $this->assertSame('0', $preview['rows'][0]['data']['markup_percentage']);
        $this->assertSame(9, $preview['invalid']);
        $this->assertSame([], $preview['rows'][11]['errors']);
        $this->assertSame('60', $preview['rows'][4]['data']['markup_percentage']);
        $batch = $importer->importWithHistory([$preview['rows'][0]]);
        $this->assertSame('0.00', $item->refresh()->markup_percentage);
        $this->assertSame('0.00', $item->stock_quantity);
        $this->assertSame(0.0, $item->effectiveSalePrice());
        $this->assertSame(0, $importer->changeSummary($batch)['price_increased']);
        $this->assertSame(1, $importer->rollback($batch));
        $this->assertSame(75.0, $item->refresh()->effectiveSalePrice());
    }

    public function test_csv_preview_and_import_updates_supplier_currency_stock_and_effective_price(): void
    {
        $service = Service::query()->create([
            'name' => 'CCTV', 'title' => 'CCTV', 'slug' => 'security-camera-installation',
            'description' => 'CCTV', 'is_published' => true,
        ]);
        $item = QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'camera-test',
            'name' => 'Camera', 'category' => 'camera', 'markup_percentage' => 60, 'is_active' => true,
        ]);
        $path = tempnam(sys_get_temp_dir(), 'catalog-import-');
        file_put_contents($path, implode("\n", [
            'component_key,service_slug,supplier,brand,model,sku,purchase_price,currency,exchange_rate,markup_percentage,sale_price,stock_quantity',
            'camera-test,security-camera-installation,Vendor One,Hikvision,Model X,SKU-X,100,USD,2.70,50,,12',
        ]));

        $importer = app(CatalogPriceImporter::class);
        $preview = $importer->preview($path, 'csv');
        $this->assertSame(1, $preview['valid']);
        $this->assertSame(0, $preview['invalid']);
        $this->assertSame(1, $importer->import($preview['rows']));

        $item->refresh();
        $this->assertSame('Vendor One', $item->supplierRelation->name);
        $this->assertSame('SKU-X', $item->sku);
        $this->assertSame('USD', $item->currency);
        $this->assertSame(12.0, (float) $item->stock_quantity);
        $this->assertSame(405.0, $item->effectiveSalePrice());
        $this->assertDatabaseHas('quote_catalog_price_histories', ['quote_catalog_item_id' => $item->getKey(), 'currency' => 'USD']);
        $this->assertDatabaseHas('suppliers', ['name' => 'Vendor One']);
        @unlink($path);
    }

    public function test_preview_blocks_ambiguous_component_key_without_service_slug(): void
    {
        foreach (['service-one', 'service-two'] as $slug) {
            $service = Service::query()->create([
                'name' => $slug, 'title' => $slug, 'slug' => $slug,
                'description' => $slug, 'is_published' => true,
            ]);
            QuoteCatalogItem::query()->create([
                'service_id' => $service->getKey(), 'component_key' => 'shared-key',
                'name' => 'Shared', 'category' => 'other', 'markup_percentage' => 60, 'is_active' => true,
            ]);
        }
        $path = tempnam(sys_get_temp_dir(), 'catalog-import-');
        file_put_contents($path, "component_key,purchase_price,currency,exchange_rate,markup_percentage\nshared-key,10,GEL,1,60\n");

        $preview = app(CatalogPriceImporter::class)->preview($path, 'csv');
        $this->assertSame(0, $preview['valid']);
        $this->assertSame(1, $preview['invalid']);
        $this->assertStringContainsString('service_slug', implode(' ', $preview['rows'][0]['errors']));
        $this->assertSame(0, Supplier::query()->count());
        @unlink($path);
    }

    public function test_price_alias_cannot_replace_another_sale_price(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'price-');
        try {
            file_put_contents($path, "component_key,sale_price,price\ncamera,120,10\n");
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('sale_price');
            app(CatalogPriceImporter::class)->preview($path, 'csv');
        } finally {
            unlink($path);
        }
    }

    public function test_xlsx_shared_strings_are_read_with_excel_namespaces(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('PHP Zip extension is not installed.');
        }

        $service = Service::query()->create([
            'name' => 'CCTV', 'title' => 'CCTV', 'slug' => 'xlsx-service',
            'description' => 'CCTV', 'is_published' => true,
        ]);
        QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'xlsx-camera',
            'name' => 'Camera', 'category' => 'camera', 'markup_percentage' => 60, 'is_active' => true,
        ]);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'catalog-xlsx-');
        $path = $temporaryPath.'.xlsx';
        @unlink($temporaryPath);
        $headers = ['component_key', 'service_slug', 'purchase_price', 'currency', 'exchange_rate', 'markup_percentage', 'valid_until'];
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($headers));
        $writer->addRow(Row::fromValuesWithStyles(['xlsx-camera', 'xlsx-service', '100', 'USD', '2.70', '50', new \DateTimeImmutable('2028-02-29')], columnStyles: [6 => (new Style)->setFormat('yyyy-mm-dd')]));
        $writer->close();

        $preview = app(CatalogPriceImporter::class)->preview($path, 'xlsx');
        $this->assertSame(1, $preview['valid']);
        $this->assertSame('USD', $preview['rows'][0]['data']['currency']);
        $this->assertSame('2028-02-29', $preview['rows'][0]['data']['valid_until']);
        @unlink($path);
    }

    public function test_rollback_preserves_offer_identity_and_links_and_blocks_later_edits(): void
    {
        $service = Service::create(['name' => 'QA', 'title' => 'QA', 'slug' => 'rollback-qa', 'description' => 'QA', 'is_published' => true]);
        $supplier = Supplier::create(['name' => 'Vendor A', 'is_active' => true]);
        $url = 'https://supplier.example.test/product';
        $item = QuoteCatalogItem::create(['service_id' => $service->id, 'component_key' => 'qa-item', 'name' => 'QA',
            'category' => 'network', 'supplier_id' => $supplier->id, 'supplier_url' => $url, 'is_active' => true]);
        $offer = $item->supplierOffers()->create(['supplier_id' => $supplier->id, 'product_url' => $url,
            'purchase_price' => 100, 'stock_quantity' => 5, 'currency' => 'GEL', 'exchange_rate' => 1]);
        $file = tempnam(sys_get_temp_dir(), 'qa-');
        $importer = app(CatalogPriceImporter::class);
        try {
            file_put_contents($file, "component_key,service_slug,supplier,purchase_price,currency,exchange_rate,stock_quantity\nqa-item,rollback-qa,Vendor B,120,GEL,1,7\n");
            $batch = $importer->importWithHistory($importer->preview($file, 'csv')['rows'], 'qa.csv');
        } finally {
            unlink($file);
        }
        $offer->update(['product_url' => $url.'-changed']);
        $this->assertNotNull($importer->rollbackBlocker($batch));
        $offer->update(['product_url' => $url]);
        $this->assertNull($item->refresh()->supplier_url);
        $item->update(['supplier_url' => 'https://vendor-b.example.test']);
        $this->assertNotNull($importer->rollbackBlocker($batch));
        $item->update(['supplier_url' => null]);
        $this->assertSame(1, $importer->rollback($batch));
        $this->assertSame($url, $item->refresh()->supplier_url);
        $this->assertSame($url, $offer->refresh()->product_url);
        $this->assertSame($offer->id, $item->supplierOffers()->sole()->id);
    }

    public function test_import_history_can_safely_restore_previous_catalog_values(): void
    {
        $service = Service::query()->create([
            'name' => 'Network', 'title' => 'Network', 'slug' => 'network-test',
            'description' => 'Network', 'is_published' => true,
        ]);
        $item = QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'switch-test',
            'name' => 'Switch', 'category' => 'network', 'purchase_price' => 100,
            'currency' => 'GEL', 'exchange_rate' => 1, 'markup_percentage' => 50,
            'stock_quantity' => 5, 'is_active' => true,
        ]);
        $path = tempnam(sys_get_temp_dir(), 'catalog-import-');
        file_put_contents($path, "component_key,service_slug,purchase_price,currency,exchange_rate,markup_percentage,stock_quantity\nswitch-test,network-test,150,USD,2.7,60,12\n");

        $importer = app(CatalogPriceImporter::class);
        $preview = $importer->preview($path, 'csv');
        $batch = $importer->importWithHistory($preview['rows'], 'prices.csv');
        $this->assertSame('prices.csv', $batch->file_name);
        $this->assertSame(150.0, (float) $item->fresh()->purchase_price);
        $this->assertNull($importer->rollbackBlocker($batch));
        $this->assertSame(['items' => 1, 'offers' => 0], $importer->rollbackSummary($batch));
        $this->assertSame([
            'price_increased' => 1,
            'price_decreased' => 0,
            'stock_increased' => 1,
            'stock_decreased' => 0,
        ], $importer->changeSummary($batch));

        $this->assertSame(1, $importer->rollback($batch));
        $item->refresh();
        $this->assertSame(100.0, (float) $item->purchase_price);
        $this->assertSame('GEL', $item->currency);
        $this->assertSame(5.0, (float) $item->stock_quantity);
        $this->assertNotNull($batch->fresh()->rolled_back_at);
        $this->assertSame('ეს იმპორტი უკვე გაუქმებულია.', $importer->rollbackBlocker($batch->fresh()));
        $this->assertSame(1, CatalogPriceImport::query()->count());
        @unlink($path);
    }

    public function test_rollback_stops_when_catalog_was_changed_after_import(): void
    {
        $service = Service::query()->create([
            'name' => 'Network', 'title' => 'Network', 'slug' => 'network-change-test',
            'description' => 'Network', 'is_published' => true,
        ]);
        $item = QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'router-test',
            'name' => 'Router', 'category' => 'network', 'purchase_price' => 100,
            'currency' => 'GEL', 'exchange_rate' => 1, 'markup_percentage' => 50, 'is_active' => true,
        ]);
        $path = tempnam(sys_get_temp_dir(), 'catalog-import-');
        file_put_contents($path, "component_key,service_slug,purchase_price,currency,exchange_rate,markup_percentage\nrouter-test,network-change-test,120,GEL,1,50\n");
        $importer = app(CatalogPriceImporter::class);
        $batch = $importer->importWithHistory($importer->preview($path, 'csv')['rows']);
        $item->update(['purchase_price' => 130]);
        $this->assertStringContainsString('ხელით შეიცვალა', (string) $importer->rollbackBlocker($batch));

        try {
            $importer->rollback($batch);
            $this->fail('Rollback should reject a manually changed catalog row.');
        } catch (\RuntimeException) {
            $this->assertSame(130.0, (float) $item->fresh()->purchase_price);
            $this->assertNull($batch->fresh()->rolled_back_at);
        } finally {
            @unlink($path);
        }
    }

    public function test_multi_supplier_offer_rows_select_best_price_and_rollback_offers(): void
    {
        $service = Service::query()->create([
            'name' => 'CCTV', 'title' => 'CCTV', 'slug' => 'offer-import-test',
            'description' => 'CCTV', 'is_published' => true,
        ]);
        $item = QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'camera-offer-import',
            'name' => 'Camera', 'category' => 'camera', 'purchase_price' => 300,
            'currency' => 'GEL', 'exchange_rate' => 1, 'markup_percentage' => 50, 'is_active' => true,
        ]);
        $path = tempnam(sys_get_temp_dir(), 'catalog-offers-');
        file_put_contents($path, implode("\n", [
            'component_key,service_slug,supplier,purchase_price,currency,exchange_rate,stock_quantity,offer_only,select_best,minimum_order_quantity,lead_time_days,valid_until',
            'camera-offer-import,offer-import-test,Vendor USD,100,USD,2.70,10,1,1,1,3,2027-12-31',
            'camera-offer-import,offer-import-test,Vendor GEL,250,GEL,1,5,1,1,2,1,2027-12-31',
        ]));

        $importer = app(CatalogPriceImporter::class);
        $preview = $importer->preview($path, 'csv');
        $this->assertSame(2, $preview['valid']);
        file_put_contents($path, "\ncamera-offer-import,offer-import-test,vendor usd,80,USD,2.70,20,1,1,1,3,2027-12-31", FILE_APPEND);
        $duplicate = $importer->preview($path, 'csv');
        $this->assertSame(2, $duplicate['invalid']);
        $this->assertSame([], $duplicate['rows'][1]['errors']);
        $this->assertStringContainsString('2, 4', implode(' ', $duplicate['rows'][0]['errors']));
        try {
            $importer->import($duplicate['rows']);
            $this->fail('Duplicate supplier quote was accepted');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('იმპორტამდე', $exception->getMessage());
        }
        $this->assertDatabaseCount('supplier_offers', 0);
        $batch = $importer->importWithHistory($preview['rows'], 'supplier-offers.csv');

        $this->assertSame(2, SupplierOffer::query()->count());
        $item->refresh();
        $this->assertSame('Vendor GEL', $item->supplierRelation?->name);
        $this->assertSame(250.0, (float) $item->purchase_price);
        $this->assertSame(5.0, (float) $item->stock_quantity);
        $this->assertTrue($item->supplierOffers()->where('supplier_id', $item->supplier_id)->firstOrFail()->is_preferred);

        $this->assertSame(1, $importer->rollback($batch));
        $this->assertSame(0, SupplierOffer::query()->count());
        $this->assertSame(300.0, (float) $item->fresh()->purchase_price);
        @unlink($path);
    }
}

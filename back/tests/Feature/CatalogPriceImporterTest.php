<?php

namespace Tests\Feature;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Support\Catalog\CatalogPriceImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

class CatalogPriceImporterTest extends TestCase
{
    use RefreshDatabase;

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
        $headers = ['component_key', 'service_slug', 'purchase_price', 'currency', 'exchange_rate', 'markup_percentage'];
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($headers));
        $writer->addRow(Row::fromValues(['xlsx-camera', 'xlsx-service', '100', 'USD', '2.70', '50']));
        $writer->close();

        $preview = app(CatalogPriceImporter::class)->preview($path, 'xlsx');
        $this->assertSame(1, $preview['valid']);
        $this->assertSame('USD', $preview['rows'][0]['data']['currency']);
        @unlink($path);
    }
}

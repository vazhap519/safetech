<?php

namespace Tests\Feature;

use App\Models\ContactLead;
use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\ServicePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServicePackageApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_package_api_exposes_sale_information_without_cost_supplier_or_margin(): void
    {
        [$service, $package, $catalog] = $this->records();

        $response = $this->getJson('/api/service-packages?locale=en');

        $response->assertOk()
            ->assertJsonPath('data.0.slug', $package->slug)
            ->assertJsonPath('data.0.items.0.unitPrice', 250)
            ->assertJsonMissing(['purchase_price' => 100])
            ->assertJsonMissing(['supplier' => 'Private supplier'])
            ->assertJsonMissing(['markup_percentage' => 150]);
    }

    public function test_lead_stores_package_id_and_immutable_public_price_snapshot(): void
    {
        [$service, $package] = $this->records();

        $response = $this->postJson('/api/contact-leads', [
            'firstName' => 'Test', 'lastName' => 'Customer', 'phone' => '+995555111222',
            'email' => 'test@example.com', 'address' => 'Tbilisi',
            'serviceSlug' => $service->slug, 'servicePackageSlug' => $package->slug,
            'message' => 'Please prepare this package quote.', 'source' => 'package-catalog',
            'locale' => 'en', 'privacy' => true, 'website' => '',
        ], ['Idempotency-Key' => 'package-test-1234567890']);

        $response->assertSuccessful();
        $lead = ContactLead::query()->latest('id')->firstOrFail();
        $this->assertSame($package->getKey(), $lead->service_package_id);
        $this->assertSame($package->slug, $lead->package_snapshot['slug']);
        $this->assertSame(250.0, (float) $lead->package_snapshot['items'][0]['unit_price']);
        $this->assertArrayNotHasKey('purchase_price', $lead->package_snapshot['items'][0]);
        $this->assertArrayNotHasKey('supplier', $lead->package_snapshot['items'][0]);
    }

    public function test_package_must_belong_to_selected_service(): void
    {
        [, $package] = $this->records();
        $other = Service::query()->create(['name' => 'Other', 'title' => 'Other', 'slug' => 'other-service', 'description' => 'Other service', 'is_published' => true]);

        $this->postJson('/api/contact-leads', [
            'firstName' => 'Test', 'lastName' => 'Customer', 'phone' => '+995555111222',
            'email' => 'test@example.com', 'address' => 'Tbilisi',
            'serviceSlug' => $other->slug, 'servicePackageSlug' => $package->slug,
            'message' => 'Please prepare this package quote.', 'source' => 'package-catalog',
            'locale' => 'en', 'privacy' => true, 'website' => '',
        ])->assertUnprocessable()->assertJsonValidationErrors('service_package_slug');
    }

    public function test_package_total_recalculates_when_catalog_price_changes(): void
    {
        [, $package, $catalog] = $this->records();

        $package->refresh();
        $this->assertTrue($package->price_complete);
        $this->assertSame(1000.0, (float) $package->calculated_price);

        $catalog->update(['sale_price' => 300]);

        $package->refresh();
        $this->assertSame(1200.0, (float) $package->calculated_price);
        $this->assertSame(1200.0, (float) $package->display_price);
    }

    public function test_multistep_lead_stores_calculation_package_and_photo_snapshots(): void
    {
        Storage::fake('local');
        [$service, $package] = $this->records();

        $response = $this->withHeader('Idempotency-Key', 'wizard-test-1234567890')->post('/api/contact-leads', [
            'firstName' => 'Test', 'lastName' => 'Customer', 'phone' => '+995555111222',
            'email' => 'test@example.com', 'address' => 'Tbilisi',
            'serviceSlug' => $service->slug, 'servicePackageSlug' => $package->slug,
            'propertyType' => 'office', 'projectSize' => '120',
            'details' => [[
                'key' => 'camera_count', 'label' => 'Cameras', 'type' => 'number', 'value' => '8',
            ]],
            'message' => 'Please prepare a detailed installation quote.', 'source' => 'package-wizard',
            'locale' => 'en', 'privacy' => true, 'website' => '',
            'photos' => [UploadedFile::fake()->image('site.webp')],
        ]);

        $response->assertCreated();
        $lead = ContactLead::query()->latest('id')->firstOrFail();
        $this->assertSame('office', $lead->calculation_snapshot['property_type']);
        $this->assertSame('8', $lead->calculation_snapshot['parameters'][0]['value']);
        $this->assertSame($package->slug, $lead->package_snapshot['slug']);
        $this->assertCount(1, $lead->attachments);
        Storage::disk('local')->assertExists($lead->attachments->first()->path);
    }

    private function records(): array
    {
        $service = Service::query()->create(['name' => 'CCTV', 'title' => 'CCTV', 'slug' => 'security-camera-installation', 'description' => 'Camera service', 'is_published' => true]);
        $catalog = QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'camera', 'name' => '4MP Camera',
            'category' => 'camera', 'supplier' => 'Private supplier', 'purchase_price' => 100,
            'markup_percentage' => 150, 'sale_price' => 250, 'is_active' => true,
        ]);
        $package = ServicePackage::query()->create([
            'service_id' => $service->getKey(), 'slug' => 'four-camera-package', 'title' => 'ოთხი კამერა',
            'description' => 'Description', 'translations' => ['fields' => ['title' => ['en' => 'Four cameras'], 'description' => ['en' => 'Description']]],
            'price_status' => 'from', 'display_price' => 1000, 'currency' => 'GEL',
            'inclusions' => ['installation' => true], 'is_published' => true,
        ]);
        $package->items()->create(['quote_catalog_item_id' => $catalog->getKey(), 'quantity' => 4, 'unit' => 'pcs']);

        return [$service, $package, $catalog];
    }

    public function test_public_package_api_exposes_promo_fields_and_equipment_labor_breakdown(): void
    {
        [$service, $package] = $this->records();

        $labor = QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(),
            'component_key' => 'installation_labor',
            'name' => 'კამერების მონტაჟი და კონფიგურაცია',
            'category' => 'labor',
            'purchase_price' => 120,
            'markup_percentage' => 150,
            'sale_price' => 300,
            'is_active' => true,
        ]);

        $package->items()->create([
            'quote_catalog_item_id' => $labor->getKey(),
            'quantity' => 1,
            'unit' => 'სერვისი',
            'sort_order' => 2,
        ]);

        $package->forceFill([
            'display_price' => 1105,
            'compare_at_price' => 1300,
            'discount_percent' => 15,
            'promo_badge' => 'აქცია',
            'translations' => [
                'fields' => [
                    'title' => ['en' => 'Four cameras'],
                    'description' => ['en' => 'Description'],
                    'promo_badge' => ['en' => 'Promo', 'ru' => 'Акция'],
                ],
            ],
        ])->save();

        $kaResponse = $this->getJson('/api/service-packages?locale=ka')->assertOk();
        $kaResponse
            ->assertJsonPath('data.0.price.amount', 1105)
            ->assertJsonPath('data.0.price.compareAtAmount', 1300)
            ->assertJsonPath('data.0.price.discountPercent', 15)
            ->assertJsonPath('data.0.price.promoBadge', 'აქცია')
            ->assertJsonPath('data.0.price.equipmentAmount', 1000)
            ->assertJsonPath('data.0.price.laborAmount', 300)
            ->assertJsonPath('data.0.price.hasLaborItems', true)
            ->assertJsonPath('data.0.price.equipmentComplete', true);

        $enResponse = $this->getJson('/api/service-packages?locale=en')->assertOk();
        $enResponse->assertJsonPath('data.0.price.promoBadge', 'Promo');
    }

    public function test_public_package_pdf_renders_valid_pdf_and_blocks_unpublished_packages(): void
    {
        [$service, $package] = $this->records();

        $labor = QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(),
            'component_key' => 'installation_labor',
            'name' => 'მონტაჟი',
            'category' => 'labor',
            'purchase_price' => 100,
            'markup_percentage' => 100,
            'sale_price' => 200,
            'is_active' => true,
        ]);
        $package->items()->create([
            'quote_catalog_item_id' => $labor->getKey(),
            'quantity' => 1,
            'unit' => 'სერვისი',
            'sort_order' => 2,
        ]);
        $package->recalculatePrice();

        $inlinePdf = $this->get("/api/service-packages/{$package->slug}/pdf?locale=ka&installation=1");
        $inlinePdf->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringStartsWith('%PDF-', $inlinePdf->getContent());
        $this->assertStringNotContainsString('Private supplier', $inlinePdf->getContent());

        $equipmentOnlyDownload = $this->get("/api/service-packages/{$package->slug}/pdf?locale=en&installation=0&download=1");
        $equipmentOnlyDownload->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment;', (string) $equipmentOnlyDownload->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $equipmentOnlyDownload->getContent());

        $unpublished = ServicePackage::query()->create([
            'service_id' => $service->getKey(),
            'slug' => 'hidden-draft-package',
            'title' => 'Hidden Package',
            'is_published' => false,
        ]);

        $this->get("/api/service-packages/{$unpublished->slug}/pdf")->assertNotFound();
    }
}

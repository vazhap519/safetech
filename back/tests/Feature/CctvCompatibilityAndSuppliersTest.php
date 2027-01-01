<?php

namespace Tests\Feature;

use App\Filament\Pages\CctvEngineeringPage;
use App\Filament\Pages\QuoteEnginePage;
use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Calculators\CctvCompatibilityService;
use App\Support\Calculators\CctvEngineeringCalculator;
use App\Support\Estimators\ServiceQuoteCalculator;
use Database\Seeders\IntercomConfiguratorSeeder;
use Database\Seeders\QuoteCatalogSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Database\Seeders\ServicePackageSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CctvCompatibilityAndSuppliersTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): Service
    {
        $this->seed([
            ServiceCatalogSeeder::class,
            IntercomConfiguratorSeeder::class,
            QuoteCatalogSeeder::class,
            ServicePackageSeeder::class,
        ]);

        return Service::query()
            ->where('slug', 'security-camera-installation')
            ->firstOrFail();
    }

    public function test_four_ip_cameras_exclude_analog_and_dvrs_and_select_four_channel_nvr(): void
    {
        $service = $this->seedCatalog();

        $engineering = app(CctvEngineeringCalculator::class)->calculate([
            'system_type' => 'ip',
            'days' => 14,
            'reserve_percent' => 20,
            'raid' => 'none',
            'runtime_hours' => 0,
            'groups' => [[
                'count' => 4,
                'megapixels' => 4,
                'fps' => 15,
                'codec' => 'h265',
                'camera_watts' => 8,
                'power_type' => 'poe',
            ]],
        ]);

        $compat = app(CctvCompatibilityService::class)->evaluate($engineering, [
            'system_type' => 'ip',
            'raid' => 'none',
            'codec' => 'h265',
            'max_camera_mp' => 4,
        ]);

        $recKeys = collect($compat['compatible_recorders'])->pluck('component_key');
        $camKeys = collect($compat['compatible_cameras'])->pluck('component_key');
        $netKeys = collect($compat['compatible_power_network'])->pluck('component_key');

        $this->assertSame('nvr-4ch-40mbps', $compat['optimal_recorder']['component_key']);
        $this->assertTrue($recKeys->contains('nvr-4ch-40mbps'));
        $this->assertTrue($recKeys->every(fn (string $k): bool => str_starts_with($k, 'nvr-')));
        $this->assertFalse($recKeys->contains('dvr-4ch'));
        $this->assertFalse($recKeys->contains('dvr-8ch'));
        $this->assertTrue($camKeys->every(fn (string $k): bool => str_starts_with($k, 'ip-camera-')));
        $this->assertFalse($camKeys->contains('analog-camera'));
        $this->assertTrue($netKeys->every(fn (string $k): bool => str_starts_with($k, 'poe-switch-')));
        $this->assertFalse($netKeys->contains('analog-psu-12v'));

        $quote = app(ServiceQuoteCalculator::class)->calculate($service, ['values' => [
            'camera_technology' => 'ip',
            'camera_count' => 4,
            'resolution' => '4mp',
        ]]);
        $quoteKeys = collect($quote['components'])->pluck('key');
        $this->assertTrue($quoteKeys->contains('ip-camera-4mp'));
        $this->assertTrue($quoteKeys->contains('nvr-4ch-40mbps'));
        $this->assertTrue($quoteKeys->contains('poe-switch-4'));
        $this->assertFalse($quoteKeys->contains('dvr-4ch'));
        $this->assertFalse($quoteKeys->contains('analog-psu-12v'));
    }

    public function test_twenty_five_ip_cameras_exclude_under_sized_nvrs_and_all_dvrs(): void
    {
        $service = $this->seedCatalog();

        $engineering = app(CctvEngineeringCalculator::class)->calculate([
            'system_type' => 'ip',
            'days' => 14,
            'reserve_percent' => 20,
            'raid' => 'none',
            'runtime_hours' => 0,
            'groups' => [[
                'count' => 25,
                'megapixels' => 4,
                'fps' => 15,
                'codec' => 'h265',
                'camera_watts' => 8,
                'power_type' => 'poe',
            ]],
        ]);

        $compat = app(CctvCompatibilityService::class)->evaluate($engineering, [
            'system_type' => 'ip',
            'raid' => 'none',
            'codec' => 'h265',
            'max_camera_mp' => 4,
        ]);

        $recKeys = collect($compat['compatible_recorders'])->pluck('component_key');
        $this->assertSame('nvr-32ch-256mbps', $compat['optimal_recorder']['component_key']);
        $this->assertEqualsCanonicalizing(['nvr-32ch-256mbps', 'nvr-64ch-320mbps'], $recKeys->all());
        $this->assertFalse($recKeys->contains('nvr-4ch-40mbps'));
        $this->assertFalse($recKeys->contains('nvr-8ch-80mbps'));
        $this->assertFalse($recKeys->contains('nvr-16ch-160mbps'));

        $quote = app(ServiceQuoteCalculator::class)->calculate($service, ['values' => [
            'camera_technology' => 'ip',
            'camera_count' => 25,
            'resolution' => '4mp',
        ]]);
        $quoteKeys = collect($quote['components'])->pluck('key');
        $this->assertTrue($quoteKeys->contains('nvr-32ch-256mbps'));
        $this->assertTrue($quoteKeys->contains('poe-switch-24'));
        $poeSwitch = collect($quote['components'])->firstWhere('key', 'poe-switch-24');
        $this->assertSame(2.0, $poeSwitch['quantity']);
    }

    public function test_four_and_twenty_five_analog_cameras_return_only_compatible_dvrs_and_analog_hardware(): void
    {
        $service = $this->seedCatalog();

        // 4 Analog cameras
        $eng4 = app(CctvEngineeringCalculator::class)->calculate([
            'system_type' => 'analog',
            'days' => 14,
            'reserve_percent' => 20,
            'groups' => [[
                'count' => 4,
                'megapixels' => 4,
                'fps' => 15,
                'codec' => 'h265',
                'camera_watts' => 5.5,
                'power_type' => 'dc',
                'voltage' => 12,
            ]],
        ]);
        $compat4 = app(CctvCompatibilityService::class)->evaluate($eng4, [
            'system_type' => 'analog',
            'raid' => 'none',
            'codec' => 'h265',
            'max_camera_mp' => 4,
        ]);

        $recKeys4 = collect($compat4['compatible_recorders'])->pluck('component_key');
        $camKeys4 = collect($compat4['compatible_cameras'])->pluck('component_key');
        $this->assertSame('dvr-4ch', $compat4['optimal_recorder']['component_key']);
        $this->assertTrue($recKeys4->every(fn (string $k): bool => str_starts_with($k, 'dvr-')));
        $this->assertTrue($camKeys4->every(fn (string $k): bool => str_starts_with($k, 'analog-camera')));
        $this->assertSame(['analog-psu-12v'], collect($compat4['compatible_power_network'])->pluck('component_key')->all());

        // 25 Analog cameras -> ONLY dvr-32ch (never 4/8/16ch DVR, never NVR, never PoE)
        $eng25 = app(CctvEngineeringCalculator::class)->calculate([
            'system_type' => 'analog',
            'days' => 14,
            'reserve_percent' => 20,
            'groups' => [[
                'count' => 25,
                'megapixels' => 4,
                'fps' => 15,
                'codec' => 'h265',
                'camera_watts' => 5.5,
                'power_type' => 'dc',
                'voltage' => 12,
            ]],
        ]);
        $compat25 = app(CctvCompatibilityService::class)->evaluate($eng25, [
            'system_type' => 'analog',
            'raid' => 'none',
            'codec' => 'h265',
            'max_camera_mp' => 4,
        ]);

        $this->assertSame(['dvr-32ch'], collect($compat25['compatible_recorders'])->pluck('component_key')->all());

        $quote25 = app(ServiceQuoteCalculator::class)->calculate($service, ['values' => [
            'camera_technology' => 'analog',
            'camera_count' => 25,
            'resolution' => '4mp',
        ]]);
        $quoteKeys25 = collect($quote25['components'])->pluck('key');
        $this->assertTrue($quoteKeys25->contains('analog-camera-5mp'));
        $this->assertTrue($quoteKeys25->contains('dvr-32ch'));
        $this->assertTrue($quoteKeys25->contains('analog-psu-12v'));
        $this->assertTrue($quoteKeys25->contains('coaxial-cable'));
        $this->assertFalse($quoteKeys25->contains('nvr-32ch-256mbps'));
        $this->assertFalse($quoteKeys25->contains('poe-switch-24'));
    }

    public function test_raid_one_automatically_skips_one_bay_nvrs_and_selects_two_bay_nvr(): void
    {
        $service = $this->seedCatalog();

        $quote = app(ServiceQuoteCalculator::class)->calculate($service, ['values' => [
            'camera_technology' => 'ip',
            'camera_count' => 4,
            'resolution' => '4mp',
            'storage_raid' => 'raid1',
        ]]);

        $keys = collect($quote['components'])->pluck('key');
        $this->assertTrue($keys->contains('nvr-16ch-160mbps'));
        $this->assertFalse($keys->contains('nvr-4ch-40mbps'));
        $this->assertFalse($keys->contains('nvr-8ch-80mbps'));
    }

    public function test_five_cameras_four_hours_ups_selects_external_battery_system_and_excludes_internal_ups(): void
    {
        $service = $this->seedCatalog();

        $quote = app(ServiceQuoteCalculator::class)->calculate($service, ['values' => [
            'camera_technology' => 'ip',
            'camera_count' => 5,
            'resolution' => '4mp',
            'backup_runtime_hours' => 4,
        ]]);

        $keys = collect($quote['components'])->pluck('key');
        $this->assertTrue($keys->contains('ups-long-runtime-inverter'));
        $this->assertTrue($keys->contains('ups-external-battery'));
        $this->assertFalse($keys->contains('ups-line-interactive-1000va'));

        $engineering = app(CctvEngineeringCalculator::class)->calculate([
            'system_type' => 'ip',
            'runtime_hours' => 4,
            'nvr_watts' => 25,
            'switch_watts' => 10,
            'groups' => [[
                'count' => 5,
                'megapixels' => 4,
                'camera_watts' => 8,
                'power_type' => 'poe',
            ]],
        ]);
        $compat = app(CctvCompatibilityService::class)->evaluate($engineering, ['system_type' => 'ip']);

        $compatibleUpsKeys = collect($compat['compatible_ups'])->pluck('component_key');
        $excludedUpsKeys = collect($compat['excluded_ups'])->pluck('component_key');

        $this->assertTrue($compatibleUpsKeys->contains('ups-long-runtime-inverter'));
        $this->assertTrue($compatibleUpsKeys->contains('ups-external-battery'));
        $this->assertTrue($excludedUpsKeys->contains('ups-line-interactive-1000va'));
    }

    public function test_admin_pages_display_neotech_and_intellcom_links_while_client_text_hides_them(): void
    {
        $service = $this->seedCatalog();
        $supplier = Supplier::create(['name' => 'QA Partner', 'is_active' => true]);
        foreach (QuoteCatalogItem::where('service_id', $service->id)->where('component_key', 'like', 'ip-camera-%')->get() as $item) {
            $item->supplierOffers()->create([
                'supplier_id' => $supplier->id, 'product_url' => 'https://qa.example.test/camera',
                'purchase_price' => 123.45, 'currency' => 'USD', 'exchange_rate' => 2.70,
                'stock_quantity' => 10, 'is_active' => true,
            ]);
        }

        $admin = User::factory()->create(['is_admin' => true]);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CctvEngineeringPage::class)
            ->assertSee('QA Partner (123.45 USD)')
            ->assertDontSee('123.45₾')
            ->assertSee('https://shop.neotech.ge/', false)
            ->assertSee('https://www.intellcom.ge/', false)
            ->assertSee('გრძელვადიანი Online UPS', false)
            ->assertSee('12V 40Ah', false)
            ->assertSee('8-არხიანი NVR', false)
            ->set('settings.system_type', 'analog')
            ->assertSee('8-არხიანი DVR / XVR', false);

        $quotePage = Livewire::withQueryParams([
            'cctv_tech' => 'ip',
            'cctv_cameras' => 5,
            'cctv_runtime' => 4,
        ])->test(QuoteEnginePage::class)
            ->assertSee('QA Partner (123.45 USD)')
            ->assertDontSee('123.45₾')
            ->assertSee('https://shop.neotech.ge/', false)
            ->assertSee('https://www.intellcom.ge/', false)
            ->assertSee('CCTV საინჟინრო კონტროლი', false);

        $quotePage->set('manualItems', [[
            'label' => 'QA cable', 'quantity' => '3.004', 'unit' => 'm',
            'purchase_price' => '10.005', 'markup_percentage' => '20',
        ]]);
        $this->assertSame(['cost' => 30.03, 'sale' => 36.03, 'profit' => 6.0], $quotePage->instance()->manualTotals());
        $quotePage->assertSeeHtml('<strong>36.03 ₾</strong>')->assertDontSee('36.08 ₾');
        $clientText = $quotePage->instance()->clientText();
        $this->assertStringNotContainsString('QA Partner', $clientText);
        $this->assertStringNotContainsString('123.45 USD', $clientText);
        $this->assertStringNotContainsString('neotech.ge', mb_strtolower($clientText));
        $this->assertStringNotContainsString('intellcom.ge', mb_strtolower($clientText));
    }

    public function test_public_apis_never_leak_supplier_links_or_purchase_pricing(): void
    {
        $this->seedCatalog();

        $endpoints = [
            '/api/service-calculator/profiles?locale=ka',
            '/api/service-calculator/profiles?locale=en',
            '/api/service-packages?locale=ka',
            '/api/content?locale=ka',
        ];

        $forbidden = [
            'intellcom',
            'neotech.ge',
            'supplier_url',
            'product_url',
            'supplier_links',
            'purchase_price',
            'markup_percentage',
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->getJson($endpoint)->assertOk();
            $body = mb_strtolower((string) $response->getContent());

            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsString(
                    $needle,
                    $body,
                    "Public endpoint {$endpoint} leaked forbidden supplier/pricing data: {$needle}",
                );
            }
        }
    }
}

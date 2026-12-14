<?php

namespace Tests\Feature;

use App\Filament\Pages\QuoteEnginePage;
use App\Models\Service;
use App\Models\User;
use App\Support\Calculators\ServiceCompatibilityEvaluator;
use App\Support\Estimators\ServiceQuoteCalculator;
use Database\Seeders\IntercomConfiguratorSeeder;
use Database\Seeders\QuoteCatalogSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Database\Seeders\ServicePackageSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AllServicesCompatibilityAndAddonsTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): void
    {
        $this->seed([
            ServiceCatalogSeeder::class,
            IntercomConfiguratorSeeder::class,
            QuoteCatalogSeeder::class,
            ServicePackageSeeder::class,
        ]);
    }

    private function service(string $slug): Service
    {
        return Service::query()->where('slug', $slug)->firstOrFail();
    }

    public function test_low_voltage_copper_recommends_rj45_and_patch_cords_while_fiber_switches_to_sfp_and_odf(): void
    {
        $this->seedCatalog();
        $service = $this->service('low-voltage-cabling');
        $calculator = app(ServiceQuoteCalculator::class);
        $evaluator = app(ServiceCompatibilityEvaluator::class);

        $copperQuote = $calculator->calculate($service, [
            'values' => [
                'area_sqm' => 250,
                'network_points' => 20,
                'cable_estimation_mode' => 'auto',
                'cable_type' => 'cat6',
            ],
        ]);

        $copperMap = collect($copperQuote['components'])->keyBy('key');
        $this->assertTrue($copperMap->has('low-voltage-cat6'));
        $this->assertTrue($copperMap->has('low-voltage-point'));
        $this->assertTrue($copperMap->has('patch-panel'));
        $this->assertTrue($copperMap->has('rj45-connectors'));
        $this->assertSame(50.0, $copperMap->get('rj45-connectors')['quantity']);
        $this->assertTrue($copperMap->get('rj45-connectors')['recommended']);
        $this->assertFalse($copperMap->get('rj45-connectors')['required']);
        $this->assertSame(40.0, $copperMap->get('cat6-patch-cords')['quantity']);
        $this->assertFalse($copperMap->has('low-voltage-fiber'));
        $this->assertFalse($copperMap->has('fiber-sfp-modules'));
        $this->assertFalse($copperMap->has('fiber-odf-box'));

        $copperEval = $evaluator->evaluate($service, $copperQuote);
        $this->assertTrue($copperEval['all_passed']);
        $this->assertSame('PASS', collect($copperEval['tests'])->firstWhere('key', 'media_termination_match')['status']);
        $this->assertSame('PASS', collect($copperEval['tests'])->firstWhere('key', 'recommended_connectors')['status']);

        $fiberQuote = $calculator->calculate($service, [
            'values' => [
                'area_sqm' => 400,
                'network_points' => 12,
                'cable_estimation_mode' => 'auto',
                'cable_type' => 'fiber',
            ],
        ]);

        $fiberMap = collect($fiberQuote['components'])->keyBy('key');
        $this->assertTrue($fiberMap->has('low-voltage-fiber'));
        $this->assertTrue($fiberMap->has('fiber-odf-box'));
        $this->assertTrue($fiberMap->has('fiber-sfp-modules'));
        $this->assertSame(2.0, $fiberMap->get('fiber-sfp-modules')['quantity']);
        $this->assertTrue($fiberMap->has('fiber-patch-cords'));
        $this->assertFalse($fiberMap->has('low-voltage-cat6'));
        $this->assertFalse($fiberMap->has('rj45-connectors'));
        $this->assertFalse($fiberMap->has('patch-panel'));

        $fiberEval = $evaluator->evaluate($service, $fiberQuote);
        $this->assertTrue($fiberEval['all_passed']);
        $this->assertSame('PASS', collect($fiberEval['tests'])->firstWhere('key', 'media_termination_match')['status']);

        $longCopperQuote = $calculator->calculate($service, [
            'values' => [
                'area_sqm' => 9000,
                'network_points' => 20,
                'cable_type' => 'cat6',
            ],
        ]);
        $longEval = $evaluator->evaluate($service, array_merge($longCopperQuote, [
            'values' => array_merge($longCopperQuote['values'], ['estimated_average_run_m' => 115]),
        ]));
        $this->assertFalse($longEval['all_passed']);
        $this->assertSame('FAIL', collect($longEval['tests'])->firstWhere('key', 'tia_distance_limit')['status']);
    }

    public function test_networking_sizes_switch_ports_wifi_density_and_recommended_addons(): void
    {
        $this->seedCatalog();
        $service = $this->service('network-installation-configuration');

        $quote = app(ServiceQuoteCalculator::class)->calculate($service, [
            'values' => [
                'area_sqm' => 500,
                'network_points' => 12,
                'access_points' => 3,
                'cable_type' => 'cat6',
            ],
        ]);

        $this->assertSame(16, $quote['values']['total_network_endpoints']);
        $compMap = collect($quote['components'])->keyBy('key');
        $this->assertTrue($compMap->has('network-rj45-connectors'));
        $this->assertSame(34.0, $compMap->get('network-rj45-connectors')['quantity']);
        $this->assertTrue($compMap->has('network-patch-cords'));
        $this->assertSame(24.0, $compMap->get('network-patch-cords')['quantity']);
        $this->assertTrue($compMap->has('network-router'));
        $this->assertTrue($compMap->has('network-poe-injector'));
        $this->assertSame(3.0, $compMap->get('network-poe-injector')['quantity']);
        $this->assertTrue($compMap->has('network-core-ups'));

        $eval = app(ServiceCompatibilityEvaluator::class)->evaluate($service, $quote);
        $this->assertTrue($eval['all_passed']);
        $this->assertSame('PASS', collect($eval['tests'])->firstWhere('key', 'switch_port_budget')['status']);
        // 500 m² / 3 APs = 166.7 m²/AP > 120 m² threshold -> WARN suggesting extra AP
        $this->assertSame('WARN', collect($eval['tests'])->firstWhere('key', 'wifi_coverage_density')['status']);
    }

    public function test_barrier_normalizes_boom_length_and_recommends_boom_rest_beacon_and_lpr_rj45(): void
    {
        $this->seedCatalog();
        $service = $this->service('barrier-gate-installation');
        $calculator = app(ServiceQuoteCalculator::class);
        $evaluator = app(ServiceCompatibilityEvaluator::class);

        $lpr6m = $calculator->calculate($service, [
            'values' => [
                'lanes' => 2,
                'boom_length' => 6,
                'boom_type' => 'straight',
                'barrier_id' => 'hikvision-tmg4b0-3m',
                'access_mode' => 'lpr',
                'lpr_camera_id' => 'hikvision-tcg406-e',
            ],
        ]);

        $this->assertNotSame('hikvision-tmg4b0-3m', $lpr6m['values']['barrier_id']);
        $lprMap = collect($lpr6m['components'])->keyBy('key');
        $this->assertTrue($lprMap->has('barrier-boom-rest'));
        $this->assertSame(2.0, $lprMap->get('barrier-boom-rest')['quantity']);
        $this->assertTrue($lprMap->has('barrier-warning-light'));
        $this->assertTrue($lprMap->has('barrier-rj45-connectors'));
        $this->assertSame(8.0, $lprMap->get('barrier-rj45-connectors')['quantity']);

        $eval = $evaluator->evaluate($service, $lpr6m);
        $this->assertTrue($eval['all_passed']);
        $this->assertSame('PASS', collect($eval['tests'])->firstWhere('key', 'boom_model_compatibility')['status']);
        $this->assertSame('PASS', collect($eval['tests'])->firstWhere('key', 'boom_support_stand')['status']);

        $remote3m = $calculator->calculate($service, [
            'values' => [
                'lanes' => 1,
                'boom_length' => 3,
                'boom_type' => 'straight',
                'barrier_id' => 'hikvision-tmg4b0-3m',
                'access_mode' => 'remote',
            ],
        ]);
        $remoteMap = collect($remote3m['components'])->keyBy('key');
        $this->assertFalse($remoteMap->has('barrier-boom-rest'));
        $this->assertFalse($remoteMap->has('barrier-rj45-connectors'));
        $this->assertTrue($remoteMap->has('barrier-warning-light'));
    }

    public function test_intercom_it_support_os_install_and_cctv_include_compatible_recommended_addons(): void
    {
        $this->seedCatalog();
        $calculator = app(ServiceQuoteCalculator::class);
        $evaluator = app(ServiceCompatibilityEvaluator::class);

        $intercomService = $this->service('intercom-access-control-installation');
        $intercomQuote = $calculator->calculate($intercomService, [
            'values' => ['apartments' => 12, 'doors' => 2],
        ]);
        $intercomKeys = collect($intercomQuote['components'])->pluck('key');
        $this->assertTrue($intercomKeys->contains('intercom-rain-shield'));
        $this->assertTrue($intercomKeys->contains('intercom-door-loop'));
        $this->assertTrue($evaluator->evaluate($intercomService, $intercomQuote)['all_passed']);

        $itService = $this->service('business-it-support');
        $itQuote = $calculator->calculate($itService, [
            'project_size' => 'medium',
            'values' => ['devices' => 10, 'onsite_hours' => 4, 'remote_hours' => 8],
        ]);
        $itKeys = collect($itQuote['components'])->pluck('key');
        $this->assertTrue($itKeys->contains('it-endpoint-security'));
        $this->assertTrue($itKeys->contains('it-cloud-backup'));
        $this->assertTrue($evaluator->evaluate($itService, $itQuote)['all_passed']);

        $osService = $this->service('operating-system-installation');
        $osQuote = $calculator->calculate($osService, [
            'values' => ['devices' => 4],
        ]);
        $osKeys = collect($osQuote['components'])->pluck('key');
        $this->assertTrue($osKeys->contains('data-migration'));
        $this->assertTrue($osKeys->contains('os-antivirus-license'));
        $this->assertTrue($osKeys->contains('os-peripheral-setup'));
        $this->assertTrue($osKeys->contains('os-ssd-upgrade'));
        $this->assertTrue($evaluator->evaluate($osService, $osQuote)['all_passed']);

        $cctvService = $this->service('security-camera-installation');
        $ipCctv = $calculator->calculate($cctvService, [
            'values' => ['camera_technology' => 'ip', 'camera_count' => 6, 'resolution' => '4mp'],
        ]);
        $ipMap = collect($ipCctv['components'])->keyBy('key');
        $this->assertTrue($ipMap->has('cctv-rj45-connectors'));
        $this->assertSame(16.0, $ipMap->get('cctv-rj45-connectors')['quantity']);
        $this->assertTrue($ipMap->has('cctv-junction-box'));
        $this->assertFalse($ipMap->has('cctv-bnc-dc-connectors'));

        $analogCctv = $calculator->calculate($cctvService, [
            'values' => ['camera_technology' => 'analog', 'camera_count' => 6, 'resolution' => '4mp'],
        ]);
        $analogKeys = collect($analogCctv['components'])->pluck('key');
        $this->assertTrue($analogKeys->contains('cctv-bnc-dc-connectors'));
        $this->assertTrue($analogKeys->contains('cctv-junction-box'));
        $this->assertFalse($analogKeys->contains('cctv-rj45-connectors'));
    }

    public function test_admin_quote_engine_shows_compatibility_and_supplier_links_across_services_without_public_leaks(): void
    {
        $this->seedCatalog();

        // Public profiles endpoint must expose barrierCatalog & all 7 services while hiding all supplier data
        $publicResponse = $this->getJson('/api/service-calculator/profiles?locale=ka')->assertOk();
        $profiles = collect($publicResponse->json('data'));
        $this->assertCount(7, $profiles);
        $this->assertNotNull($profiles->firstWhere('slug', 'barrier-gate-installation')['barrierCatalog'] ?? null);

        $publicBody = mb_strtolower((string) $publicResponse->getContent());
        foreach (['neotech.ge', 'intellcom', 'supplier_url', 'product_url', 'supplier_links', 'purchase_price', 'markup_percentage'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $publicBody);
        }

        $admin = User::factory()->create(['is_admin' => true]);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $lowVoltage = $this->service('low-voltage-cabling');
        $lvPage = Livewire::test(QuoteEnginePage::class)
            ->set('serviceId', $lowVoltage->getKey())
            ->assertSee('საინჟინრო და თავსებადობის კონტროლი', false)
            ->assertSee('https://shop.neotech.ge/', false)
            ->assertSee('https://www.intellcom.ge/', false);

        $lvClientText = mb_strtolower($lvPage->instance()->clientText());
        $this->assertStringNotContainsString('neotech.ge', $lvClientText);
        $this->assertStringNotContainsString('intellcom.ge', $lvClientText);

        $barrier = $this->service('barrier-gate-installation');
        Livewire::test(QuoteEnginePage::class)
            ->set('serviceId', $barrier->getKey())
            ->assertSee('საინჟინრო და თავსებადობის კონტროლი', false)
            ->assertSee('https://shop.neotech.ge/', false)
            ->assertSee('https://www.intellcom.ge/', false);
    }
}

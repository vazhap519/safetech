<?php

namespace Tests\Feature;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\ServicePackage;
use Database\Seeders\CameraPackageSeeder;
use Database\Seeders\IntercomConfiguratorSeeder;
use Database\Seeders\NeotechKitPackageSeeder;
use Database\Seeders\QuoteCatalogSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Database\Seeders\ServicePackageSeeder;
use Database\Seeders\ServiceTierPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServicePackageSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogAndPackages(): void
    {
        $this->seed([
            ServiceCatalogSeeder::class,
            IntercomConfiguratorSeeder::class,
            QuoteCatalogSeeder::class,
            ServicePackageSeeder::class,
        ]);
    }

    public function test_camera_and_service_tier_seeders_create_all_packages_with_exact_catalog_components(): void
    {
        $this->seedCatalogAndPackages();

        $neotechDefs = app(NeotechKitPackageSeeder::class)->definitions();
        $cameraDefs = app(CameraPackageSeeder::class)->definitions();
        $tierDefs = app(ServiceTierPackageSeeder::class)->definitions();
        $allDefs = array_merge($neotechDefs, $cameraDefs, $tierDefs);

        $this->assertCount(8, $neotechDefs);
        $this->assertCount(11, $cameraDefs);
        $this->assertCount(18, $tierDefs);
        $this->assertSame(count($allDefs), ServicePackage::query()->count());

        // Every canonical service must have at least 3 ready-made packages.
        foreach (Service::query()->published()->get() as $service) {
            $count = ServicePackage::query()->where('service_id', $service->getKey())->count();
            $this->assertGreaterThanOrEqual(
                3,
                $count,
                "Service {$service->slug} should have at least Starter/Standard/Premium packages.",
            );
        }

        // Every declared item in every seeder definition must resolve to an active QuoteCatalogItem.
        foreach ($allDefs as $definition) {
            $package = ServicePackage::query()
                ->with('items.catalogItem')
                ->where('slug', $definition['slug'])
                ->first();

            $this->assertNotNull($package, "Package {$definition['slug']} was not seeded.");
            $this->assertCount(
                count($definition['items']),
                $package->items,
                "Package {$definition['slug']} has missing or unmatched catalog component keys.",
            );

            foreach (['ka', 'en', 'ru'] as $locale) {
                $this->assertNotSame('', $package->localized('title', $locale));
                $this->assertNotSame('', $package->localized('description', $locale));
            }
        }
    }

    public function test_updating_catalog_prices_automatically_prices_every_seeded_package(): void
    {
        $this->seedCatalogAndPackages();

        // Simulate administrator entering prices ONLY in QuoteCatalogItem.
        QuoteCatalogItem::query()->where('is_active', true)->each(function (QuoteCatalogItem $item): void {
            $item->update(['sale_price' => 100]);
        });

        $packages = ServicePackage::query()->with('items.catalogItem')->get();
        $this->assertNotEmpty($packages);

        foreach ($packages as $package) {
            $this->assertTrue(
                $package->price_complete,
                "Package {$package->slug} should be price_complete once catalog prices are set.",
            );
            $this->assertGreaterThan(
                0,
                (float) $package->calculated_price,
                "Package {$package->slug} should have a calculated price > 0.",
            );
            $this->assertSame(
                (float) $package->calculated_price,
                (float) $package->display_price,
                "Package {$package->slug} display_price should follow calculated_price.",
            );
        }
    }

    public function test_re_running_service_package_seeder_is_idempotent_and_preserves_admin_price_edits(): void
    {
        $this->seedCatalogAndPackages();

        $package = ServicePackage::query()->where('slug', 'cctv-4-camera-package')->firstOrFail();
        $package->update([
            'title' => '4 კამერის აქციური კომპლექტი',
            'display_price' => 1850,
            'is_published' => false,
        ]);

        $initialCount = ServicePackage::query()->count();

        // Re-running the seeder (as happens on every deploy) must not duplicate
        // packages or wipe an administrator's manually entered display_price.
        $this->seed(ServicePackageSeeder::class);

        $this->assertSame($initialCount, ServicePackage::query()->count());

        $package->refresh();
        $this->assertSame('4 კამერის აქციური კომპლექტი', $package->title);
        $this->assertSame(1850.0, (float) $package->display_price);
        $this->assertFalse($package->is_published);
    }
}

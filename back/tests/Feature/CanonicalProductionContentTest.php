<?php

namespace Tests\Feature;

use App\Models\CategoryForService;
use App\Models\LocalServiceLanding;
use App\Models\Service;
use Database\Seeders\CanonicalLocalSeoSeeder;
use Database\Seeders\GoogleBusinessServiceDefinitions;
use Database\Seeders\PriorityLocalSeoCopy;
use Database\Seeders\ProductionContentSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanonicalProductionContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_seed_has_one_canonical_service_catalog_and_complete_locales(): void
    {
        $this->seed(ProductionContentSeeder::class);

        $canonicalSlugs = ServiceCatalogSeeder::canonicalServiceSlugs();
        $services = Service::query()->publiclyVisible()->get();

        $this->assertCount(count($canonicalSlugs), $services);
        $this->assertEqualsCanonicalizing($canonicalSlugs, $services->pluck('slug')->all());

        foreach (array_keys(GoogleBusinessServiceDefinitions::CANONICAL_ALIASES) as $alias) {
            $this->assertDatabaseMissing('services', ['slug' => $alias]);
        }

        foreach (PriorityLocalSeoCopy::CITY_ORDER as $city) {
            $this->assertSame(
                count($canonicalSlugs),
                LocalServiceLanding::query()
                    ->where('location_slug', $city)
                    ->where('is_published', true)
                    ->where('noindex', false)
                    ->count(),
                $city,
            );
        }

        LocalServiceLanding::query()
            ->where('is_published', true)
            ->where('noindex', false)
            ->get()
            ->each(function (LocalServiceLanding $landing): void {
                foreach (['en', 'ru'] as $locale) {
                    foreach (['title', 'content', 'seoTitle', 'seoDescription'] as $field) {
                        $this->assertNotEmpty(
                            data_get($landing->translations, "fields.{$field}.{$locale}"),
                            "{$landing->location_slug} {$field}.{$locale}",
                        );
                    }
                }
            });

        $computer = CategoryForService::query()
            ->where('slug', 'computer-services')
            ->sole();

        $this->assertSame(
            'კომპიუტერის გამართვა, აწყობა და პროგრამული მომსახურება',
            $computer->seo_title,
        );
        $this->assertSame(
            'Computer Setup, Assembly & Software Services',
            data_get($computer->translations, 'fields.seo_title.en'),
        );
    }

    public function test_gudauri_priority_landings_are_localized_and_preserve_editorial_content(): void
    {
        $this->seed(ProductionContentSeeder::class);

        $landings = LocalServiceLanding::query()
            ->canonical()
            ->where('location_slug', 'gudauri')
            ->where('is_published', true)
            ->where('noindex', false)
            ->with('service')
            ->get();

        $this->assertEqualsCanonicalizing(
            CanonicalLocalSeoSeeder::GUDAURI_SERVICES,
            $landings->pluck('service.slug')->all(),
        );

        foreach ($landings as $landing) {
            $this->assertStringContainsString('გუდაურში', $landing->seo_title);
            foreach (['en', 'ru'] as $locale) {
                $this->assertNotEmpty(data_get($landing->translations, "fields.seoDescription.{$locale}"));
                $this->assertDoesNotMatchRegularExpression('/[\x{10A0}-\x{10FF}]/u', data_get($landing->translations, "fields.content.{$locale}"));
                $this->getJson("/api/local-service-landings/{$landing->service->slug}/gudauri?locale={$locale}")
                    ->assertOk()
                    ->assertJsonPath('data.locationSlug', 'gudauri')
                    ->assertJsonPath('data.seo.noindex', false);
            }
        }

        $landing = $landings->first();
        $landing->content = 'Verified editorial content.';
        $landing->save();
        $count = LocalServiceLanding::query()->count();

        $migration = require database_path('migrations/2026_12_21_000001_create_gudauri_priority_service_landings.php');
        $migration->up();
        $this->assertDatabaseCount('local_service_landings', $count);
        $this->assertSame('Verified editorial content.', $landing->fresh()->content);
    }

    public function test_canonical_local_seeder_is_idempotent(): void
    {
        $this->seed(ProductionContentSeeder::class);
        $count = LocalServiceLanding::query()->count();

        $this->seed(CanonicalLocalSeoSeeder::class);

        $this->assertDatabaseCount('local_service_landings', $count);
    }

    public function test_tbilisi_cctv_copy_is_specific_and_existing_landing_migration_preserves_data(): void
    {
        $this->seed(ProductionContentSeeder::class);

        $landing = LocalServiceLanding::query()
            ->where('location_slug', 'tbilisi')
            ->whereHas('service', fn ($query) => $query->where('slug', 'security-camera-installation'))
            ->sole();

        $city = PriorityLocalSeoCopy::cities()['tbilisi'];
        $old = $city['use']['security-access-automation']['ka'];
        $new = $city['use']['tbilisi-cctv']['ka'];
        $this->assertStringContainsString($new, $landing->content);
        $this->assertStringNotContainsString($old, $landing->content);
        $this->assertStringContainsString($city['use']['tbilisi-cctv']['en'], data_get($landing->translations, 'fields.content.en'));
        $this->assertStringContainsString($city['use']['tbilisi-cctv']['ru'], data_get($landing->translations, 'fields.content.ru'));

        $landing->content = 'Custom editorial paragraph. '.$old;
        $landing->save();
        $count = LocalServiceLanding::query()->count();
        $publication = [$landing->is_published, $landing->noindex, $landing->location_slug];
        $projectIds = $landing->projects()->pluck('projects.id')->all();

        $migration = require database_path('migrations/2026_11_28_053000_refresh_cctv_search_intent_copy.php');
        $migration->up();
        $landing->refresh();

        $this->assertSame('Custom editorial paragraph. '.$new, $landing->content);
        $this->assertSame($publication, [$landing->is_published, $landing->noindex, $landing->location_slug]);
        $this->assertSame($projectIds, $landing->projects()->pluck('projects.id')->all());
        $this->assertDatabaseCount('local_service_landings', $count);

        $migration->up();
        $this->assertSame('Custom editorial paragraph. '.$new, $landing->fresh()->content);
    }
}

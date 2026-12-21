<?php

namespace Tests\Feature;

use App\Filament\Resources\SeoPages\SeoPageResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Resources\SiteSettingResource;
use App\Models\AnalyticsEvent;
use App\Models\CategoryForService;
use App\Models\Estimate;
use App\Models\LocalServiceLanding;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\SeoPage;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Analytics\LocalLandingAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhaseOneSecurityAndReliabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_package_auto_generates_slug_when_created_without_explicit_slug(): void
    {
        $category = CategoryForService::query()->create([
            'name' => 'უსაფრთხოება',
            'slug' => 'security',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'name' => 'კამერების მონტაჟი',
            'slug' => 'security-camera-installation',
            'category_for_service_id' => $category->getKey(),
            'title' => 'კამერების მონტაჟი',
            'description' => 'აღწერა',
            'seo_description' => 'SEO აღწერა',
            'is_published' => true,
        ]);

        $package = ServicePackage::query()->create([
            'service_id' => $service->getKey(),
            'title' => 'სტანდარტული 4 კამერის კომპლექტი',
            'currency' => 'GEL',
            'is_published' => true,
        ]);

        $this->assertNotEmpty($package->slug);
        $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $package->slug);
    }

    public function test_estimate_pdf_rejects_guests_and_non_panel_admins_and_sanitizes_filename(): void
    {
        $this->get('/admin/estimates/999999/pdf')->assertForbidden();

        $admin = User::factory()->create(['is_admin' => true, 'email' => 'authorized-admin@example.com']);
        $otherAdmin = User::factory()->create(['is_admin' => true, 'email' => 'other-admin@example.com']);
        config()->set('cms.admin.email', $admin->email);

        $estimate = Estimate::query()->create([
            'estimate_number' => 'EST/2026"evil\r\nname',
            'client_name' => 'Test Client',
            'final_total' => 500,
        ]);

        $this->actingAs($otherAdmin)
            ->get(route('admin.estimates.pdf', $estimate))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.estimates.pdf', $estimate))
            ->assertStatus(422);

        $estimate->update(['calculation' => ['line_items' => [[
            'quantity' => 1, 'sell_unit' => 500, 'sell_total' => 500,
        ]]]]);

        $response = $this->actingAs($admin)
            ->get(route('admin.estimates.pdf', $estimate));

        $response->assertOk();
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertStringContainsString('attachment; filename="EST-2026-evil-r-nname.pdf"', $disposition);
    }

    public function test_camera_plan_vision_invalid_requests_do_not_consume_daily_global_budget(): void
    {
        config()->set('services.openai.planner_enabled', true);
        config()->set('services.openai.planner_model', 'gpt-4.1-mini');
        config()->set('services.openai.api_key', 'vision-test-key');
        config()->set('services.openai.planner_daily_limit', 1);

        Http::fake(['api.openai.com/v1/responses' => Http::response([
            'status' => 'completed',
            'output' => [[
                'type' => 'message',
                'content' => [[
                    'type' => 'output_text',
                    'text' => json_encode([
                        'image_type' => 'floor_plan',
                        'confidence' => 'medium',
                        'summary' => 'Test',
                        'caution' => 'Check on site',
                        'walls' => [['ax' => 100, 'ay' => 100, 'bx' => 500, 'by' => 100]],
                        'area' => [
                            ['x' => 100, 'y' => 100],
                            ['x' => 700, 'y' => 100],
                            ['x' => 700, 'y' => 500],
                            ['x' => 100, 'y' => 500],
                        ],
                        'rooms' => [],
                        'cameras' => [
                            ['x' => 250, 'y' => 250, 'direction' => 90, 'kind' => 'bullet', 'reason' => 'Entry'],
                        ],
                        'notes' => ['Test note'],
                    ]),
                ]],
            ]],
        ])]);

        // Invalid request (missing consent) from one IP must not consume daily global budget
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/api/camera-plans/vision', [
                'image' => UploadedFile::fake()->image('house.png', 900, 600),
                'width_meters' => '24',
                'scale_confirmed' => '0',
                'ai_consent' => '0',
                'locale' => 'ka',
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        // First valid request from another IP succeeds and consumes the 1 daily slot
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
            ->post('/api/camera-plans/vision', [
                'image' => UploadedFile::fake()->image('house.png', 900, 600),
                'width_meters' => '24',
                'scale_confirmed' => '0',
                'ai_consent' => '1',
                'locale' => 'ka',
            ], ['Accept' => 'application/json'])
            ->assertOk();

        // Second valid request from a third IP hits the global daily limit (429)
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.12'])
            ->post('/api/camera-plans/vision', [
                'image' => UploadedFile::fake()->image('house.png', 900, 600),
                'width_meters' => '24',
                'scale_confirmed' => '0',
                'ai_consent' => '1',
                'locale' => 'ka',
            ], ['Accept' => 'application/json'])
            ->assertStatus(429);
    }

    public function test_core_cms_records_are_protected_from_filament_deletion(): void
    {
        $coreSetting = SiteSetting::query()->updateOrCreate(
            ['key' => 'contact'],
            [
                'group' => 'general',
                'value' => ['email' => 'info@safetech.ge'],
                'is_public' => true,
            ],
        );
        $customSetting = SiteSetting::query()->updateOrCreate(
            ['key' => 'custom_banner'],
            [
                'group' => 'general',
                'value' => [],
                'is_public' => false,
            ],
        );

        $this->assertFalse(SiteSettingResource::canDelete($coreSetting));
        $this->assertTrue(SiteSettingResource::canDelete($customSetting));

        $coreSeo = SeoPage::query()->updateOrCreate(
            ['key' => 'home'],
            [
                'slug' => '/',
                'title' => 'SafeTech',
                'description' => 'Home',
            ],
        );
        $customSeo = SeoPage::query()->updateOrCreate(
            ['key' => 'promo-landing'],
            [
                'slug' => '/promo',
                'title' => 'Promo',
                'description' => 'Promo',
            ],
        );

        $this->assertFalse(SeoPageResource::canDelete($coreSeo));
        $this->assertTrue(SeoPageResource::canDelete($customSeo));

        $category = CategoryForService::query()->updateOrCreate(
            ['slug' => 'security-cat'],
            [
                'name' => 'უსაფრთხოება',
                'is_active' => true,
            ],
        );
        $canonicalService = Service::query()->updateOrCreate(
            ['slug' => 'security-camera-installation'],
            [
                'name' => 'კამერები',
                'category_for_service_id' => $category->getKey(),
                'title' => 'კამერები',
                'description' => 'აღწერა',
                'seo_description' => 'SEO',
                'is_published' => true,
            ],
        );
        $customService = Service::query()->updateOrCreate(
            ['slug' => 'custom-temp-service'],
            [
                'name' => 'Custom Service',
                'category_for_service_id' => $category->getKey(),
                'title' => 'Custom',
                'description' => 'Desc',
                'seo_description' => 'SEO',
                'is_published' => false,
            ],
        );

        $this->assertFalse(ServiceResource::canDelete($canonicalService));
        $this->assertTrue(ServiceResource::canDelete($customService));
    }

    public function test_projects_sitemap_view_includes_category_slug(): void
    {
        $category = ProjectCategory::query()->create([
            'name' => 'CCTV პროექტები',
            'slug' => 'cctv-projects',
            'is_active' => true,
        ]);

        Project::query()->create([
            'title' => 'საცდელი პროექტი',
            'slug' => 'sample-sitemap-project',
            'description' => 'პროექტის დეტალური აღწერა საიტმეპისთვის',
            'category_id' => $category->getKey(),
            'is_published' => true,
        ]);

        $response = $this->getJson('/api/projects?view=sitemap');

        $response->assertOk();
        $response->assertJsonPath('data.0.slug', 'sample-sitemap-project');
        $response->assertJsonPath('data.0.category', 'cctv-projects');
    }

    public function test_local_landing_analytics_summarize_many_matches_single_summary(): void
    {
        $category = CategoryForService::query()->create([
            'name' => 'უსაფრთხოება',
            'slug' => 'security',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'name' => 'კამერები',
            'slug' => 'security-camera-installation',
            'category_for_service_id' => $category->getKey(),
            'title' => 'კამერები',
            'description' => 'აღწერა',
            'seo_description' => 'SEO',
            'is_published' => true,
        ]);

        $tbilisi = LocalServiceLanding::query()->create([
            'service_id' => $service->getKey(),
            'location_slug' => 'tbilisi',
            'location_name' => 'თბილისი',
            'title' => 'კამერები თბილისში',
            'content' => 'ტექსტი',
            'is_published' => true,
        ]);

        $batumi = LocalServiceLanding::query()->create([
            'service_id' => $service->getKey(),
            'location_slug' => 'batumi',
            'location_name' => 'ბათუმი',
            'title' => 'კამერები ბათუმში',
            'content' => 'ტექსტი',
            'is_published' => true,
        ]);

        // Same visitor views KA and EN Tbilisi pages -> should count 2 views, 1 unique viewer
        AnalyticsEvent::query()->create([
            'event_type' => AnalyticsEvent::TYPE_SERVICE_VIEW,
            'page_path' => '/services/security-camera-installation/tbilisi',
            'visitor_hash' => 'visitor-1',
        ]);
        AnalyticsEvent::query()->create([
            'event_type' => AnalyticsEvent::TYPE_SERVICE_VIEW,
            'page_path' => '/en/services/security-camera-installation/tbilisi',
            'visitor_hash' => 'visitor-1',
        ]);
        AnalyticsEvent::query()->create([
            'event_type' => AnalyticsEvent::TYPE_LEAD_CREATED,
            'page_path' => '/services/security-camera-installation/tbilisi',
            'visitor_hash' => 'visitor-1',
        ]);

        $tbilisi->load('service');
        $batumi->load('service');

        $analytics = app(LocalLandingAnalytics::class);
        $batch = $analytics->summarizeMany([$tbilisi, $batumi]);

        $this->assertSame($analytics->summary($tbilisi), $batch[$tbilisi->id]);
        $this->assertSame($analytics->summary($batumi), $batch[$batumi->id]);
        $this->assertSame(2, $batch[$tbilisi->id]['views']);
        $this->assertSame(1, $batch[$tbilisi->id]['unique_viewers']);
        $this->assertSame(1, $batch[$tbilisi->id]['leads']);
        $this->assertSame(0, $batch[$batumi->id]['views']);
    }
}

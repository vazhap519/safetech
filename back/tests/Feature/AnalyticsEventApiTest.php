<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsEventApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_invitation_tokens_are_removed_from_analytics_paths(): void
    {
        foreach (['/review/', '/en/review/', 'https://example.test/ru/review/'] as $prefix) {
            $this->postJson('/api/analytics/events', [
                'event_type' => AnalyticsEvent::TYPE_PHONE_CLICK,
                'page_path' => $prefix.'synthetic-invitation?source=example',
            ])->assertCreated();
        }

        $this->assertSame(['/review', '/en/review', '/ru/review'], AnalyticsEvent::orderBy('id')->pluck('page_path')->all());
    }

    public function test_it_stores_a_service_view_event(): void
    {
        $service = Service::query()->create([
            'slug' => 'networking',
            'name' => 'Network Infrastructure',
            'title' => 'Network Infrastructure',
            'description' => 'Test description',
            'seo_description' => 'Test SEO description',
            'is_published' => true,
        ]);

        $response = $this
            ->withHeader('User-Agent', 'PHPUnit Analytics Test')
            ->postJson('/api/analytics/events', [
                'event_type' => AnalyticsEvent::TYPE_SERVICE_VIEW,
                'service_slug' => 'networking',
                'page_path' => '/services/networking?email=private@example.com',
                'visitor_id' => 'browser-123',
                'locale' => 'ka',
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.tracked', true)
            ->assertJsonPath('data.eventType', AnalyticsEvent::TYPE_SERVICE_VIEW);

        $this->assertDatabaseHas('analytics_events', [
            'event_type' => AnalyticsEvent::TYPE_SERVICE_VIEW,
            'service_id' => $service->id,
            'service_slug' => 'networking',
            'page_path' => '/services/networking',
            'locale' => 'ka',
        ]);

        $event = AnalyticsEvent::query()->latest('id')->firstOrFail();

        $this->assertNotSame('browser-123', $event->visitor_hash);
    }

    public function test_it_links_whatsapp_clicks_to_service_path(): void
    {
        $service = Service::query()->create([
            'slug' => 'cctv',
            'name' => 'CCTV',
            'title' => 'CCTV',
            'description' => 'Test description',
            'seo_description' => 'Test SEO description',
            'is_published' => true,
        ]);

        $response = $this->postJson('/api/analytics/events', [
            'event_type' => AnalyticsEvent::TYPE_WHATSAPP_CLICK,
            'page_path' => '/en/services/cctv?campaign=summer',
            'visitor_id' => 'browser-456',
            'locale' => 'en-US',
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('analytics_events', [
            'event_type' => AnalyticsEvent::TYPE_WHATSAPP_CLICK,
            'service_id' => $service->id,
            'service_slug' => 'cctv',
            'page_path' => '/en/services/cctv',
            'locale' => 'en',
        ]);
    }

    public function test_nested_local_landing_path_is_not_attributed_to_parent_service(): void
    {
        Service::query()->create([
            'slug' => 'cctv',
            'name' => 'CCTV',
            'title' => 'CCTV',
            'description' => 'Test description',
            'seo_description' => 'Test SEO description',
            'is_published' => true,
        ]);

        $this->postJson('/api/analytics/events', [
            'event_type' => AnalyticsEvent::TYPE_SERVICE_VIEW,
            'page_path' => '/ka/services/cctv/tbilisi',
            'visitor_id' => 'local-landing-browser',
        ])->assertCreated();

        $this->assertDatabaseHas('analytics_events', [
            'page_path' => '/ka/services/cctv/tbilisi',
            'service_id' => null,
            'service_slug' => null,
        ]);
    }

    public function test_service_page_with_trailing_slash_is_attributed_to_service(): void
    {
        $service = Service::query()->create([
            'slug' => 'cctv',
            'name' => 'CCTV',
            'title' => 'CCTV',
            'description' => 'Test description',
            'seo_description' => 'Test SEO description',
            'is_published' => true,
        ]);

        $this->postJson('/api/analytics/events', [
            'event_type' => AnalyticsEvent::TYPE_SERVICE_VIEW,
            'page_path' => '/en/services/cctv/',
            'visitor_id' => 'trailing-slash-browser',
        ])->assertCreated();

        $this->assertDatabaseHas('analytics_events', [
            'page_path' => '/en/services/cctv/',
            'service_id' => $service->id,
            'service_slug' => 'cctv',
        ]);
    }

    public function test_it_accepts_consultation_and_lead_conversion_events(): void
    {
        $this->postJson('/api/analytics/events', [
            'event_type' => AnalyticsEvent::TYPE_CONSULTATION_OPEN,
            'page_path' => '/services',
            'visitor_id' => 'conversion-browser',
            'locale' => 'ka-GE',
        ])->assertCreated();

        $this->postJson('/api/analytics/events', [
            'event_type' => AnalyticsEvent::TYPE_LEAD_CREATED,
            'page_path' => '/services',
            'visitor_id' => 'conversion-browser',
            'locale' => 'ka-GE',
            'meta' => ['source' => 'consultation-popup'],
        ])->assertCreated();

        $this->assertDatabaseHas('analytics_events', [
            'event_type' => AnalyticsEvent::TYPE_CONSULTATION_OPEN,
            'page_path' => '/services',
            'locale' => 'ka',
        ]);
        $this->assertDatabaseHas('analytics_events', [
            'event_type' => AnalyticsEvent::TYPE_LEAD_CREATED,
            'page_path' => '/services',
            'locale' => 'ka',
        ]);
    }

    public function test_it_accepts_privacy_safe_real_user_web_vitals(): void
    {
        $this->postJson('/api/analytics/events', [
            'event_type' => AnalyticsEvent::TYPE_WEB_VITAL,
            'page_path' => '/en/services/security-camera-installation',
            'locale' => 'en-US',
            'meta' => ['metric' => 'LCP', 'value' => '2410', 'rating' => 'good', 'delta' => '2410'],
        ])->assertCreated();

        $this->assertDatabaseHas('analytics_events', [
            'event_type' => AnalyticsEvent::TYPE_WEB_VITAL,
            'page_path' => '/en/services/security-camera-installation',
            'locale' => 'en',
        ]);
    }

    public function test_it_limits_repeated_events_even_when_the_ip_limit_is_not_reached(): void
    {
        $payload = [
            'event_type' => AnalyticsEvent::TYPE_SERVICE_VIEW,
            'page_path' => '/services/networking',
            'visitor_id' => 'repeated-browser',
        ];

        foreach (range(1, 30) as $attempt) {
            $this->postJson('/api/analytics/events', $payload)->assertCreated();
        }

        $this->postJson('/api/analytics/events', $payload)->assertTooManyRequests();
        $this->assertDatabaseCount('analytics_events', 30);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Widgets\SalesOperationsOverview;
use App\Models\B2bLead;
use App\Models\Estimate;
use App\Models\Partner;
use App\Models\QuoteCatalogItem;
use App\Models\ReviewInvitation;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class SalesOperationsOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_operations_overview_renders_live_metrics_for_admin(): void
    {
        Cache::forget('filament:dashboard:sales-operations:v1');

        $admin = User::factory()->create([
            'is_admin' => true,
            'email' => 'ops-admin@safetech.ge',
        ]);
        config()->set('cms.admin.email', $admin->email);

        $service = Service::query()->create([
            'slug' => 'security-camera-installation',
            'name' => 'კამერების მონტაჟი',
            'title' => 'კამერების მონტაჟი',
            'description' => 'CCTV მონტაჟი',
            'seo_description' => 'CCTV მონტაჟი',
            'is_published' => true,
        ]);

        ServicePackage::query()->create([
            'service_id' => $service->id,
            'slug' => 'kit-priced-promo',
            'title' => '4 კამერის კომპლექტი',
            'price_status' => ServicePackage::PRICE_FIXED,
            'display_price' => 650,
            'compare_at_price' => 790,
            'promo_badge' => 'აქცია',
            'is_published' => true,
        ]);

        ServicePackage::query()->create([
            'service_id' => $service->id,
            'slug' => 'kit-unpriced',
            'title' => '8 კამერის კომპლექტი',
            'is_published' => true,
        ]);

        QuoteCatalogItem::query()->create([
            'service_id' => $service->id,
            'component_key' => 'cam_4mp',
            'category' => 'camera',
            'name' => '4MP Camera',
            'sale_price' => 145,
            'is_active' => true,
        ]);

        Estimate::query()->create([
            'title' => 'საცდელი შეთავაზება',
            'currency' => 'GEL',
            'total_amount' => 1200,
        ]);

        B2bLead::query()->create([
            'company_name' => 'შპს ტესტი',
            'email' => 'lead@example.ge',
            'step' => 0,
            'status' => B2bLead::STATUS_ACTIVE,
        ]);

        B2bLead::query()->create([
            'company_name' => 'შპს პასუხი',
            'email' => 'replied@example.ge',
            'step' => 1,
            'status' => B2bLead::STATUS_REPLIED,
        ]);

        Testimonial::query()->create([
            'author' => 'გიორგი',
            'quote' => 'შესანიშნავი მომსახურება.',
            'company' => 'შპს ტესტი',
            'is_active' => true,
        ]);

        ReviewInvitation::query()->create([
            'client_name' => 'დავითი',
            'token' => 'test-invite-token-123',
            'is_active' => true,
        ]);

        Partner::query()->create([
            'name' => 'Hikvision',
            'is_active' => true,
        ]);

        $this->actingAs($admin);

        Livewire::test(SalesOperationsOverview::class)
            ->assertOk()
            ->assertSee('მზა კომპლექტაციები')
            ->assertSee('1 / 2')
            ->assertSee('1 აქტიური აქცია')
            ->assertSee('კატალოგის ფასები')
            ->assertSee('შეთავაზებები (Estimates)')
            ->assertSee('B2B Outreach ლიდები')
            ->assertSee('კლიენტების შეფასებები')
            ->assertSee('1 ღია მოწვევა')
            ->assertSee('პარტნიორი ბრენდები');
    }
}

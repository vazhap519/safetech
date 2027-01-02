<?php

namespace Tests\Feature;

use App\Filament\Resources\EstimateResource\Pages\EditEstimate;
use App\Filament\Resources\LocalServiceLandingResource\Pages\EditLocalServiceLanding;
use App\Filament\Resources\TeamMemberResource\Pages\EditTeamMember;
use App\Models\CategoryForService;
use App\Models\Estimate;
use App\Models\LocalServiceLanding;
use App\Models\Service;
use App\Models\TeamMember;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAdditionalRepeaterDeletionRuntimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cms.admin.email', 'more-repeater-admin@example.com');

        $admin = User::factory()->create([
            'email' => 'more-repeater-admin@example.com',
            'is_admin' => true,
        ]);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_team_member_social_rows_can_be_removed_and_stay_removed(): void
    {
        $member = TeamMember::query()->create([
            'first_name' => 'Test',
            'last_name' => 'Member',
            'position' => 'Technician',
            'socials' => [
                ['network' => 'facebook', 'href' => 'https://facebook.com/member'],
                ['network' => 'linkedin', 'href' => 'https://linkedin.com/in/member'],
            ],
            'is_active' => true,
        ]);

        Livewire::test(EditTeamMember::class, ['record' => $member->getRouteKey()])
            ->fillForm([
                'socials' => [
                    ['network' => 'linkedin', 'href' => 'https://linkedin.com/in/member'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([
            'linkedin' => 'https://linkedin.com/in/member',
        ], $member->refresh()->socials);
    }

    public function test_local_landing_benefit_and_faq_rows_can_be_removed_and_stay_removed(): void
    {
        $category = CategoryForService::query()->create([
            'name' => 'Local landing category',
            'slug' => 'local-landing-category',
        ]);
        $service = Service::query()->create([
            'category_for_service_id' => $category->id,
            'name' => 'Local landing service',
            'slug' => 'security-camera-installation',
            'icon' => 'settings',
            'title' => 'Local landing service',
            'description' => 'Local landing service description.',
            'seo_description' => 'Local landing service SEO description.',
            'is_published' => false,
        ]);
        $landing = LocalServiceLanding::query()->create([
            'service_id' => $service->id,
            'location_name' => 'Tbilisi',
            'location_slug' => 'tbilisi',
            'title' => 'Tbilisi service page',
            'content' => 'Unique local service page content.',
            'benefits' => [
                ['title' => 'Keep', 'description' => 'Keep this benefit.'],
                ['title' => 'Remove', 'description' => 'Remove this benefit.'],
            ],
            'faq' => [
                ['question' => 'Keep question?', 'answer' => 'Keep answer.'],
                ['question' => 'Remove question?', 'answer' => 'Remove answer.'],
            ],
            'is_published' => false,
            'noindex' => true,
        ]);

        $this->get("/admin/local-service-landings/{$landing->getRouteKey()}/edit")
            ->assertOk();

        Livewire::test(EditLocalServiceLanding::class, ['record' => $landing->getRouteKey()])
            ->fillForm([
                'benefits' => [
                    ['title' => 'Keep', 'description' => 'Keep this benefit.'],
                ],
                'faq' => [
                    ['question' => 'Keep question?', 'answer' => 'Keep answer.'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $landing->refresh();
        $this->assertSame(['Keep'], array_column($landing->benefits ?? [], 'title'));
        $this->assertSame(['Keep question?'], array_column($landing->faq ?? [], 'question'));
    }

    public function test_same_second_invoice_edits_cannot_erase_newer_prices_with_unchanged_status(): void
    {
        $this->freezeTime();
        $invoice = Estimate::create([
            'project_type' => 'cctv', 'camera_type' => 'ip', 'camera_count' => 4,
            'camera_megapixels' => 4, 'frames_per_second' => 15, 'recording_hours_per_day' => 24,
            'recording_days' => 30, 'markup_rate' => 0.6, 'final_total' => 100, 'payment_status' => 'unpaid',
        ])->refresh();
        $editor = Livewire::test(EditEstimate::class, ['record' => $invoice->getRouteKey()]);
        $invoice->update(['final_total' => 150, 'client_name' => 'New client']);
        $this->assertSame('unpaid', $invoice->refresh()->payment_status);
        $editor->fillForm(['client_name' => 'Old form'])->call('save');
        $this->assertSame('150.00', $invoice->refresh()->final_total);
        $this->assertSame('New client', $invoice->client_name);
        $editor->assertHasFormErrors(['payment_status']);

        $fresh = Livewire::test(EditEstimate::class, ['record' => $invoice->getRouteKey()]);
        foreach (['First save', 'Second save'] as $name) {
            $fresh->fillForm(['client_name' => $name])->call('save')->assertHasNoFormErrors();
            $this->assertSame($name, $invoice->refresh()->client_name);
        }
    }

    public function test_open_editor_cannot_reopen_a_cancelled_invoice(): void
    {
        $estimate = Estimate::create([
            'project_type' => 'cctv', 'camera_type' => 'ip', 'camera_count' => 4,
            'camera_megapixels' => 4, 'frames_per_second' => 15, 'recording_hours_per_day' => 24,
            'recording_days' => 30, 'markup_rate' => 0.6, 'final_total' => 100, 'payment_status' => 'unpaid',
        ]);
        $editor = Livewire::test(EditEstimate::class, ['record' => $estimate->getRouteKey()]);
        $estimate->cancelWithCreditNote('Cancelled while editing');
        $editor->fillForm(['client_name' => 'Stale change'])->call('save');
        $this->assertSame('cancelled', $estimate->refresh()->payment_status);
        $this->assertSame('100.00', $estimate->final_total);
        $this->assertSame(0.0, $estimate->balanceDue());
        $this->assertNotSame('Stale change', $estimate->client_name);
        $editor->assertHasFormErrors(['payment_status']);
    }

    public function test_estimate_manual_item_rows_can_be_removed_and_stay_removed(): void
    {
        $estimate = Estimate::query()->create([
            'project_type' => 'cctv',
            'camera_type' => 'ip',
            'camera_count' => 4,
            'camera_megapixels' => 4,
            'frames_per_second' => 15,
            'recording_hours_per_day' => 24,
            'recording_days' => 30,
            'markup_rate' => 0.6,
            'manual_items' => [
                ['label' => 'Keep item', 'quantity' => 1, 'unit' => 'pcs', 'unit_cost' => 10],
                ['label' => 'Remove item', 'quantity' => 1, 'unit' => 'pcs', 'unit_cost' => 20],
            ],
        ]);

        Livewire::test(EditEstimate::class, ['record' => $estimate->getRouteKey()])
            ->fillForm([
                'manual_items' => [
                    ['label' => 'Keep item', 'quantity' => 1, 'unit' => 'pcs', 'unit_cost' => 10],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(
            ['Keep item'],
            array_column($estimate->refresh()->manual_items ?? [], 'label'),
        );
    }
}

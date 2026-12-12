<?php

namespace Tests\Feature;

use App\Filament\Resources\ReviewInvitationResource;
use App\Filament\Resources\ReviewInvitationResource\Pages\ListReviewInvitations;
use App\Filament\Resources\TestimonialResource\Pages\ListTestimonials;
use App\Models\Partner;
use App\Models\ReviewInvitation;
use App\Models\Testimonial;
use App\Models\User;
use Database\Seeders\PartnerBrandSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerBrandAndReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_partner_brand_seeder_is_idempotent_preserves_admin_edits_and_respects_tombstones(): void
    {
        $this->seed(PartnerBrandSeeder::class);

        $this->assertCount(10, Partner::query()->get());
        $this->assertDatabaseHas('partners', ['name' => 'Hikvision', 'is_active' => true]);
        $this->assertDatabaseHas('partners', ['name' => 'TP-Link Omada', 'is_active' => true]);
        $this->assertDatabaseHas('partners', ['name' => 'NeoTech', 'is_active' => true]);

        $hikvision = Partner::query()->where('name', 'Hikvision')->firstOrFail();
        $hikvision->update([
            'category' => 'Custom Admin Category',
            'sort_order' => 999,
        ]);

        $finen = Partner::query()->where('name', 'Finen')->firstOrFail();
        $finen->delete();

        $this->seed(PartnerBrandSeeder::class);

        $this->assertSame(9, Partner::query()->count());
        $this->assertDatabaseMissing('partners', ['name' => 'Finen']);

        $hikvision->refresh();
        $this->assertSame('Custom Admin Category', $hikvision->category);
        $this->assertSame(999, $hikvision->sort_order);

        $response = $this->getJson('/api/content?locale=ka')->assertOk();
        $this->assertGreaterThanOrEqual(9, count((array) $response->json('data.partners')));
    }

    public function test_testimonial_toggle_publish_and_review_invitation_whatsapp_workflow(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'email' => 'admin@safetech.ge']);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);

        $testimonial = Testimonial::query()->create([
            'quote' => 'სწრაფი და აკურატული მონტაჟი.',
            'author' => 'ლევან ბ.',
            'company' => 'შპს მარკეტი',
            'is_active' => false,
            'sort_order' => 1,
        ]);

        $this->getJson('/api/content')
            ->assertOk()
            ->assertJsonCount(0, 'data.testimonials');

        Livewire::test(ListTestimonials::class)
            ->assertSee(ReviewInvitationResource::getUrl('create'))
            ->callTableAction('togglePublish', $testimonial);

        $this->assertTrue($testimonial->refresh()->is_active);

        $this->getJson('/api/content')
            ->assertOk()
            ->assertJsonCount(1, 'data.testimonials')
            ->assertJsonPath('data.testimonials.0.id', $testimonial->getKey());

        Livewire::test(ListTestimonials::class)
            ->callTableAction('togglePublish', $testimonial);

        $this->assertFalse($testimonial->refresh()->is_active);

        $pending = ReviewInvitation::query()->create([
            'recipient_name' => 'გიორგი',
            'token' => ReviewInvitation::generateToken(),
            'is_active' => true,
        ]);

        $submitted = ReviewInvitation::query()->create([
            'recipient_name' => 'ნინო',
            'token' => ReviewInvitation::generateToken(),
            'is_active' => true,
            'submitted_at' => now(),
        ]);

        Livewire::test(ListReviewInvitations::class)
            ->assertTableActionVisible('sendWhatsapp', $pending)
            ->assertTableActionHidden('sendWhatsapp', $submitted)
            ->assertTableActionHasUrl(
                'sendWhatsapp',
                'https://wa.me/?text='.rawurlencode("გამარჯობა გიორგი, მადლობა SafeTech-თან თანამშრომლობისთვის! თუ შეგიძლიათ, გაგვიზიარეთ თქვენი შეფასება ამ ბმულზე: {$pending->public_url}"),
                $pending,
            );
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Resources\SiteSettingResource\Pages\EditSiteSetting;
use App\Models\SiteSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContactDepartmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cms.admin.email', 'admin@example.com');

        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'is_admin' => true,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_contact_form_keeps_departments_and_replaces_the_primary_number(): void
    {
        $setting = SiteSetting::query()->updateOrCreate(['key' => 'contact'], [
            'group' => 'general',
            'value' => [
                'phone' => '500000001',
                'phones' => ['500000001', '500000002'],
                'email' => 'public@example.com',
            ],
            'is_public' => true,
        ]);

        $this->assertTrue($setting->value['packages_enabled']);

        Livewire::test(EditSiteSetting::class, ['record' => $setting->getRouteKey()])
            ->set('data.value.phone', '500000003')
            ->set('data.value.phone_label', 'გაყიდვები')
            ->set('data.value.phone_label_en', 'Sales')
            ->set('data.value.packages_enabled', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = $setting->refresh()->value;
        $this->assertFalse($saved['packages_enabled']);
        $this->assertSame(['500000003', '500000002'], $saved['phones']);
        $this->assertSame('გაყიდვები', $saved['phone_labels'][0]['label']);
        $this->assertSame('Sales', $saved['phone_labels'][0]['label_en']);

        Livewire::test(EditSiteSetting::class, ['record' => $setting->getRouteKey()])
            ->set('data.value.packages_enabled', true)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($setting->refresh()->value['packages_enabled']);
        $this->assertSame($saved['phone_labels'], $setting->value['phone_labels']);
    }
}

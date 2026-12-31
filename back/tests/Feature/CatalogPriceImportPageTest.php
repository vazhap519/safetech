<?php

namespace Tests\Feature;

use App\Filament\Pages\CatalogPriceImportPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CatalogPriceImportPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_can_export_prices(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        config(['cms.admin.email' => 'another@example.test']);
        $this->assertFalse(CatalogPriceImportPage::canAccess());
        $this->expectException(HttpException::class);
        (new CatalogPriceImportPage)->exportCatalogXlsx();
    }

    public function test_preview_is_server_managed(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        $this->actingAs($owner);
        config(['cms.admin.email' => $owner->email]);
        $this->assertTrue(CatalogPriceImportPage::canAccess());
        foreach (['previewRows' => [['price' => 5]], 'validRows' => 1, 'invalidRows' => 0] as $key => $value) {
            try {
                Livewire::test(CatalogPriceImportPage::class)->set($key, $value);
                $this->fail($key.' should be locked');
            } catch (CannotUpdateLockedPropertyException $exception) {
                $this->assertStringContainsString($key, $exception->getMessage());
            }
        }
    }
}

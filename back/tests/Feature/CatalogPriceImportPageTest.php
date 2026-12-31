<?php

namespace Tests\Feature;

use App\Filament\Pages\CatalogPriceImportPage;
use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    public function test_stock_only_preview_does_not_suggest_a_price_or_markup_change(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        $this->actingAs($owner);
        config(['cms.admin.email' => $owner->email]);
        $service = Service::create(['name' => 'QA', 'title' => 'QA', 'slug' => 'partial', 'description' => 'QA', 'is_published' => true]);
        $item = QuoteCatalogItem::create(['service_id' => $service->id, 'component_key' => 'partial',
            'name' => 'Partial', 'category' => 'network', 'stock_quantity' => 4, 'sale_price' => 85, 'markup_percentage' => 15, 'is_active' => true]);
        $file = UploadedFile::fake()->createWithContent('stock.csv', "component_key,stock\npartial,0\n");
        Livewire::test(CatalogPriceImportPage::class)
            ->set('upload', $file)->call('previewImport')->assertHasNoErrors()
            ->assertSet('validRows', 1)->assertSee('არ არის მითითებული')
            ->assertDontSee('60%')->assertDontSee('ავტომატური')->call('import')->assertHasNoErrors();
        $this->assertSame('0.00', $item->refresh()->stock_quantity);
        $this->assertSame('85.00', $item->sale_price);
        $this->assertSame('15.00', $item->markup_percentage);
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

<?php

namespace Tests\Feature;

use App\Filament\Pages\IntellcomCatalogPage;
use App\Filament\Resources\SupplierProducts\Pages\EditSupplierProduct;
use App\Filament\Resources\SupplierProducts\Pages\ListSupplierProducts;
use App\Filament\Resources\SupplierProducts\SupplierProductResource;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Support\Catalog\IntellcomCatalog;
use App\Support\Catalog\IntellcomProductDetails;
use App\Support\Catalog\IntellcomProductImporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class IntellcomCatalogTest extends TestCase
{
    use RefreshDatabase;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = Str::random(24);
        config(['intellcom.enabled' => true, 'intellcom.key' => $this->key, 'intellcom.contragent' => 'demo']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach (['demo', ''] as $partner) {
            File::delete(storage_path('app/intellcom/'.hash('sha256', $this->key.'|'.$partner).'.enc'));
        }

        parent::tearDown();
    }

    private function row(string $code): array
    {
        return [
            'code_id' => $code, 'title' => ['ka' => 'კაბელი'], 'name' => 'Demo', 'brand' => 'Test',
            'category_ids' => [16], 'price' => null, 'price_partner' => '0.67', 'qty' => '10+',
            'in_stock' => true, 'by_order' => false, 'pack_qty' => 5, 'images' => [['url' => 'temporary']],
            'description' => ['ka' => '<p>FTP cable</p>'],
            'features' => [['title' => ['en' => 'Length'], 'value' => ['ka' => '305 მ']]],
            'warehouses' => [['code' => 'tb', 'qty' => '10+', 'in_stock' => true]],
        ];
    }

    private function response(int $page, string $code): array
    {
        return [
            'data' => [$this->row($code)],
            'meta' => ['page' => $page, 'total' => 2, 'has_next' => $page === 1, 'generated_at' => now()->toIso8601String()],
        ];
    }

    private function sequence(): void
    {
        $time = now()->toIso8601String();
        $one = $this->response(1, '01407');
        $two = $this->response(2, '01408');
        $one['meta']['generated_at'] = $two['meta']['generated_at'] = $time;
        $two['data'][0]['price'] = '1.01';
        $two['data'][0]['by_order'] = true;
        Http::fakeSequence()
            ->push(['data' => [['code' => 'tb', 'name' => ['ka' => 'თბილისი']]]])
            ->push(['data' => [['id' => 16, 'name' => ['ka' => 'ქსელი']]]])
            ->push($one)->push($two)
            ->push(['data' => []])->push(['data' => []])->push($one)->push($one);
    }

    public function test_catalog_falls_back_to_valid_media_and_nonempty_title(): void
    {
        $page = $this->response(1, '01234');
        $page['meta']['total'] = 1;
        $page['meta']['has_next'] = false;
        $row = &$page['data'][0];
        $row['title'] = ['ka' => '', 'en' => 'Network cable'];
        foreach ([time() - 60, time() + 900] as $expiry) {
            $row['images'][] = ['hash' => $this->key, 'bytes' => 1024, 'url' => 'https://intellcom.net/api/v2/media/img_demo?exp='.$expiry.'&sig=demo'];
        }
        ob_start();
        imagepng(imagecreatetruecolor(32, 16));
        $png = ob_get_clean();
        Http::fakeSequence()->push(['data' => []])->push(['data' => []])->push($page)
            ->push($png, 200, ['Content-Type' => 'image/png']);
        $catalog = app(IntellcomCatalog::class);
        $this->assertSame(1, $catalog->refresh());
        $product = $catalog->snapshot()['products']['01234'];
        $this->assertSame('Network cable', $product['name']);
        $this->assertSame($expiry, $product['photo']['expires']);
        Http::assertSentCount(3);
        try {
            $this->assertSame(1, $catalog->cachePhotos());
            $this->assertStringStartsWith('data:image/jpeg;base64,', $catalog->thumbnail($product));
            Supplier::create(['name' => 'Intellcom Group']);
            app(IntellcomProductImporter::class)->import(false);
            $record = SupplierProduct::with('supplier')->sole();
            $details = app(IntellcomProductDetails::class);
            $this->assertSame([], $details->details($record));
            $owner = User::factory()->create(['is_admin' => true]);
            config(['cms.admin.email' => $owner->email]);
            $this->actingAs($owner);
            $state = $details->details($record);
            Filament::setCurrentPanel(Filament::getPanel('admin'));
            $table = Livewire::test(ListSupplierProducts::class)->assertSuccessful()
                ->assertSee('FTP cable')->assertSee('305 მ')->assertDontSee('sig=demo')->instance()->getTable();
            $this->assertSame($state, $table->getColumn('intellcom_details')->record($record)->getState());
            $this->assertSame(['thumbnail', 'description', 'features'], array_keys($state));
            $this->assertSame('FTP cable', $state['description']);
            $this->view('filament.pages.intellcom-details', ['getState' => fn () => $state])
                ->assertSee('data:image/jpeg;base64,')->assertSee('305 მ')->assertDontSee('sig=demo');
            $record->description = '<b>Manual</b>';
            $record->image = 'manual.jpg';
            $manual = $details->details($record);
            $this->assertNull($manual['thumbnail']);
            $this->view('filament.pages.intellcom-details', ['getState' => fn () => $manual])
                ->assertSee('<b>Manual</b>')->assertDontSee('FTP cable');
            $record->supplier->name = 'Other';
            $this->assertSame([], $details->details($record));
            $record->supplier->name = 'Intellcom Group';
            $record->source_present = false;
            $this->assertSame([], $details->details($record));
            $record->source_present = true;
            $record->last_synced_at = now()->subDay();
            $this->assertSame([], $details->details($record));
            $this->assertSame(0, $catalog->cachePhotos());
            Http::assertSentCount(4);
            Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/media/') && $request->hasHeader('Authorization'));
        } finally {
            File::delete(storage_path('app/intellcom/photos/'.hash('sha256', $this->key).'.jpg'));
        }
    }

    public function test_supplier_panel_filters_available_rows_and_limits_edits_to_manual_fields(): void
    {
        $this->sequence();
        Supplier::create(['name' => 'Intellcom Group']);
        app(IntellcomCatalog::class)->refresh();
        app(IntellcomProductImporter::class)->import(false);
        $item = SupplierProduct::available()->sole();
        $order = SupplierProduct::where('by_order', true)->sole();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->assertFalse(SupplierProductResource::canViewAny());
        $this->assertFalse(SupplierProductResource::canEdit($item));
        $owner = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $owner->email]);
        $this->actingAs($owner);
        Livewire::test(ListSupplierProducts::class)
            ->assertTableColumnStateSet('purchase_price', '0.67', $item)
            ->assertTableColumnStateSet('retail_price', '1.01', $order)
            ->assertCanSeeTableRecords([$item, $order])->filterTable('available')
            ->assertCanSeeTableRecords([$item])->assertCanNotSeeTableRecords([$order]);
        Livewire::test(EditSupplierProduct::class, ['record' => $item->getRouteKey()])
            ->fillForm(['description' => 'Manual note', 'purchase_price' => '99', 'retail_price' => '98'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Manual note', $item->refresh()->description);
        $this->travel(2)->hours();
        Livewire::test(ListSupplierProducts::class)
            ->assertTableColumnStateSet('purchase_price', null, $item)
            ->assertTableColumnStateSet('retail_price', null, $order)
            ->assertTableColumnStateSet('stock_label', 'გადასამოწმებელია', $item);
        Livewire::test(EditSupplierProduct::class, ['record' => $order->getRouteKey()])
            ->assertFormSet(['purchase_price' => null, 'retail_price' => null, 'stock_label' => null]);
        $this->assertSame('1.01', $order->refresh()->retail_price);
        $this->assertSame('0.67', $item->purchase_price);
        $this->assertNull($item->retail_price);
    }

    public function test_supplier_sync_separates_order_only_stock_and_keeps_local_edits(): void
    {
        $this->sequence();
        $supplier = Supplier::create(['name' => 'Intellcom Group']);
        app(IntellcomCatalog::class)->refresh();
        $importer = app(IntellcomProductImporter::class);
        $preview = $importer->import();
        $this->assertSame(1, $preview['in_stock']);
        $this->assertSame(1, $preview['by_order']);
        $this->assertSame(1, $preview['with_retail_price']);
        $this->assertDatabaseCount('supplier_products', 0);
        $this->assertSame(2, $importer->import(false)['processed']);
        $item = SupplierProduct::available()->sole();
        $this->assertSame('01407', $item->external_code);
        $this->assertSame('10+', $item->stock_label);
        $this->assertSame('0.67', $item->purchase_price);
        $this->assertNull($item->retail_price);
        $this->assertArrayNotHasKey('purchase_price', $item->toArray());
        $this->assertArrayNotHasKey('warehouse_stock', $item->toArray());
        $item->update(['stock_quantity' => 0]);
        $this->assertSame(0, SupplierProduct::available()->count());
        $item->update(['description' => 'Manual', 'image' => 'manual.jpg', 'is_active' => false]);
        $this->assertSame(2, $importer->import(false)['total_saved']);
        $item->refresh();
        $this->assertSame('Manual', $item->description);
        $this->assertSame('manual.jpg', $item->image);
        $this->assertFalse($item->is_active);
        $item->update(['is_active' => true]);
        $supplier->update(['is_active' => false]);
        $this->assertSame(0, SupplierProduct::available()->count());
        $supplier->update(['is_active' => true]);
        $this->assertSame(1, SupplierProduct::available()->count());
        $this->travel(61)->minutes();
        $this->assertSame(0, SupplierProduct::available()->count());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing or stale snapshot');
        $importer->import(false);
    }

    public function test_sync_rejects_values_that_would_be_rounded_or_overflow_storage(): void
    {
        $this->sequence();
        Supplier::create(['name' => 'Intellcom Group']);
        $catalog = app(IntellcomCatalog::class);
        $catalog->refresh();
        $snapshot = $catalog->snapshot();
        $path = storage_path('app/intellcom/'.hash('sha256', $this->key.'|demo').'.enc');
        $importer = app(IntellcomProductImporter::class);
        $code = array_key_first($snapshot['products']);
        foreach (['qty' => '4.999+', 'cost' => '0.001', 'retail' => '1000000000000'] as $field => $bad) {
            $copy = $snapshot;
            $copy['products'][$code][$field] = $bad;
            File::put($path, Crypt::encryptString(json_encode($copy, JSON_THROW_ON_ERROR)));
            foreach ([true, false] as $dryRun) {
                try {
                    $importer->import($dryRun);
                } catch (RuntimeException $error) {
                    $this->assertSame('Invalid product data', $error->getMessage());

                    continue;
                }
                $this->fail('Invalid '.$field.' was accepted');
            }
            $this->assertDatabaseCount('supplier_products', 0);
        }
    }

    public function test_confirmed_availability_requires_at_least_one_full_pack(): void
    {
        $page = $this->response(1, '01234');
        $page['meta']['total'] = 1;
        $page['meta']['has_next'] = false;
        $page['data'][0]['qty'] = '4+';
        $page['data'][0]['warehouses'][0]['qty'] = '4+';
        Http::fakeSequence()->push(['data' => [['code' => 'tb']]])->push(['data' => []])->push($page);
        Supplier::create(['name' => 'Intellcom Group']);
        app(IntellcomCatalog::class)->refresh();
        $report = app(IntellcomProductImporter::class)->import(false);
        $this->assertSame(0, $report['in_stock']);
        $item = SupplierProduct::sole();
        $this->assertSame('4+', $item->stock_label);
        $this->assertFalse(SupplierProduct::available()->exists());
        $item->update(['stock_quantity' => 5, 'stock_label' => '5']);
        $this->assertTrue(SupplierProduct::available()->exists());
        $owner = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $owner->email]);
        $this->actingAs($owner);
        Livewire::test(IntellcomCatalogPage::class)->assertSee('4+')->assertSee('შეფუთება გადასამოწმებელია')
            ->set('onlyAvailable', true)->assertDontSee('01234')
            ->set('warehouse', 'tb')->assertDontSee('01234');
    }

    public function test_unlisted_warehouse_cannot_hide_a_known_stock_conflict(): void
    {
        $locations = ['tb' => 'Tbilisi'];
        $item = ['qty' => '9', 'stock' => ['tb' => ['qty' => '10+'], 'other' => ['qty' => '2']]];
        $this->assertTrue(IntellcomCatalog::stockConflict($item, $locations));
        $item['qty'] = '10+';
        $this->assertFalse(IntellcomCatalog::stockConflict($item, $locations));
        $item['stock']['tb']['qty'] = '8';
        $this->assertFalse(IntellcomCatalog::stockConflict($item, $locations));
        $item['qty'] = '12';
        $this->assertFalse(IntellcomCatalog::stockConflict($item, $locations));
        $item['qty'] = '9';
        $this->assertTrue(IntellcomCatalog::stockConflict($item, $locations));
    }

    public function test_partial_warehouse_minimum_can_disprove_an_exact_total(): void
    {
        $locations = ['tb' => 'Tbilisi', 'bt' => 'Batumi'];
        $item = ['qty' => '9+', 'stock' => ['tb' => ['qty' => '10+']]];
        $this->assertFalse(IntellcomCatalog::stockConflict($item, $locations));
        $item['qty'] = '12';
        $item['stock']['tb']['qty'] = '10';
        $this->assertFalse(IntellcomCatalog::stockConflict($item, $locations));

        $page = $this->response(1, '01234');
        $page['meta']['total'] = 1;
        $page['meta']['has_next'] = false;
        $page['data'][0]['qty'] = '9';
        Http::fakeSequence()->push(['data' => [['code' => 'tb'], ['code' => 'bt']]])->push(['data' => []])->push($page);
        Supplier::create(['name' => 'Intellcom Group']);
        app(IntellcomCatalog::class)->refresh();
        $report = app(IntellcomProductImporter::class)->import(false);
        $this->assertSame(1, $report['stock_conflicts']);
        $this->assertNull(SupplierProduct::sole()->in_stock);
        $this->assertFalse(SupplierProduct::available()->exists());
    }

    public function test_incompatible_warehouse_totals_cannot_confirm_availability(): void
    {
        $page = $this->response(1, '01234');
        $page['meta']['total'] = 1;
        $page['meta']['has_next'] = false;
        $page['data'][0]['qty'] = '9';
        Http::fakeSequence()->push(['data' => [['code' => 'tb']]])->push(['data' => []])->push($page);
        Supplier::create(['name' => 'Intellcom Group']);
        $catalog = app(IntellcomCatalog::class);
        $catalog->refresh();
        $report = app(IntellcomProductImporter::class)->import(false);
        $this->assertSame(1, $report['stock_conflicts']);
        $this->assertSame(0, $report['in_stock']);
        $this->assertNull(SupplierProduct::sole()->in_stock);
        $this->assertFalse(SupplierProduct::available()->exists());
        $owner = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $owner->email]);
        $this->actingAs($owner);
        Livewire::test(IntellcomCatalogPage::class)->assertSee('საწყობების ჯამი')
            ->set('onlyAvailable', true)->assertDontSee('01234');
        $item = ['qty' => '10+', 'stock' => ['a' => ['qty' => '2.5'], 'b' => ['qty' => '7.49']]];
        $this->assertTrue(IntellcomCatalog::stockConflict($item, ['a' => 1, 'b' => 2]));
        $item['stock']['b']['qty'] = '7.50';
        $this->assertFalse(IntellcomCatalog::stockConflict($item, ['a' => 1, 'b' => 2]));
        $item['stock']['a']['qty'] = '1+';
        $this->assertFalse(IntellcomCatalog::stockConflict($item, ['a' => 1, 'b' => 2]));
    }

    public function test_eleven_pages_keep_warehouse_stock_and_both_prices_separate(): void
    {
        $time = now()->toIso8601String();
        $sequence = Http::fakeSequence()
            ->push(['data' => [['code' => 'tb'], ['code' => 'west']]])
            ->push(['data' => []]);
        foreach (array_chunk(range(1, 1060), 100) as $index => $numbers) {
            $rows = [];
            foreach ($numbers as $number) {
                $row = $this->row(sprintf('%05d', $number));
                $row['price'] = $number % 2 ? null : '1.01';
                $row['warehouses'][] = ['code' => 'west', 'qty' => '0', 'in_stock' => false];
                $rows[] = $row;
            }
            $sequence->push(['data' => $rows, 'meta' => [
                'page' => $index + 1, 'total' => 1060, 'has_next' => $index < 10, 'generated_at' => $time,
            ]]);
        }

        $catalog = app(IntellcomCatalog::class);
        $this->assertSame(1060, $catalog->refresh());
        $products = $catalog->snapshot()['products'];
        $this->assertCount(1060, $products);
        foreach (range(1, 1060) as $number) {
            $product = $products[sprintf('%05d', $number)];
            $this->assertSame($number % 2 ? null : '1.01', $product['retail']);
            $this->assertSame('0.67', $product['cost']);
            $this->assertSame('10+', $product['stock']['tb']['qty']);
            $this->assertFalse($product['stock']['west']['available']);
        }
        Http::assertSentCount(13);
    }

    public function test_conflicting_warehouse_counts_cannot_replace_a_complete_snapshot(): void
    {
        $valid = $this->response(1, '01407');
        $valid['meta']['total'] = 1;
        $valid['meta']['has_next'] = false;
        $bad = $valid;
        $bad['data'][0]['warehouses'][] = ['code' => 'tb', 'qty' => '0', 'in_stock' => false];
        Http::fakeSequence()
            ->push(['data' => [['code' => 'tb']]])->push(['data' => []])->push($valid)
            ->push(['data' => [['code' => 'tb']]])->push(['data' => []])->push($bad);
        $catalog = app(IntellcomCatalog::class);
        $this->assertSame(1, $catalog->refresh());
        $before = $catalog->snapshot();
        Cache::forget('intellcom:paused-until');
        try {
            $catalog->refresh();
            $this->fail('Duplicate warehouse stock must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('საწყობის კოდი', $exception->getMessage());
        }
        $this->assertSame($before, $catalog->snapshot());
        Http::assertSentCount(6);
    }

    public function test_private_snapshot_is_complete_and_cannot_replace_retail_with_cost(): void
    {
        $this->sequence();
        $catalog = app(IntellcomCatalog::class);
        $this->assertSame(2, $catalog->refresh());
        $snapshot = $catalog->snapshot();
        $item = $snapshot['products']['01407'];
        $this->assertSame('01407', $item['code']);
        $this->assertSame('10+', $item['stock']['tb']['qty']);
        $this->assertSame(5, $item['pack']);
        $this->assertSame('0.67', $item['cost']);
        $this->assertNull($item['retail']);
        $this->assertArrayNotHasKey('images', $item);
        $this->assertNull($item['photo']);
        $this->assertSame('FTP cable', $item['description']);
        $this->assertSame([['Length', '305 მ']], $item['features']);
        $this->assertSame('1.01', $snapshot['products']['01408']['retail']);
        Http::assertSentCount(4);
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET'
            || ! $request->hasHeader('Authorization', 'Bearer '.$this->key)
            || str_contains($request->url(), $this->key));

        Cache::forget('intellcom:paused-until');
        $this->artisan('catalog:sync-intellcom')->assertFailed();
        $this->assertSame($snapshot, $catalog->snapshot());
    }

    public function test_rollover_discards_partial_results_and_restarts_after_the_pause_once(): void
    {
        $first = $this->response(1, '00001');
        $first['meta']['generated_at'] = now()->subMinutes(5)->toIso8601String();
        $new = $this->response(1, '00002');
        $last = $this->response(2, '00003');
        $last['meta']['generated_at'] = $new['meta']['generated_at'];
        Http::fakeSequence()
            ->push(['data' => []])->push(['data' => []])->push($first)->push($last)
            ->push(['data' => []])->push(['data' => []])->push($new)->push($last);

        $catalog = app(IntellcomCatalog::class);
        $this->artisan('catalog:sync-intellcom')->assertFailed();
        $this->assertNull($catalog->snapshot());
        $this->artisan('catalog:sync-intellcom --rollover-retry')->assertSuccessful();
        Http::assertSentCount(4);

        $this->travel(6)->minutes();
        $this->assertTrue($catalog->retryDue());
        $this->artisan('catalog:sync-intellcom --rollover-retry')->assertSuccessful();
        $this->assertSame(['00002', '00003'], array_keys($catalog->snapshot()['products']));
        $this->travel(6)->minutes();
        $this->assertFalse($catalog->retryDue());
        $this->artisan('catalog:sync-intellcom --rollover-retry')->assertSuccessful();
        Http::assertSentCount(8);
    }

    public function test_without_contragent_no_partner_price_is_stored(): void
    {
        config(['intellcom.contragent' => null]);
        $this->sequence();
        $catalog = app(IntellcomCatalog::class);
        $catalog->refresh();
        $this->assertNull($catalog->snapshot()['products']['01407']['cost']);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'contragent'));
    }

    public function test_disabled_integration_and_missing_credentials_make_no_requests(): void
    {
        Http::fake();
        config(['intellcom.enabled' => false]);
        $this->artisan('catalog:sync-intellcom')->assertFailed();
        config(['intellcom.enabled' => true, 'intellcom.key' => null]);
        $this->artisan('catalog:sync-intellcom')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_quota_pause_prevents_immediate_retries(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '3600'])]);
        $this->artisan('catalog:sync-intellcom')->assertFailed();
        $this->assertGreaterThan(time() + 3500, Cache::get('intellcom:paused-until'));
        $this->artisan('catalog:sync-intellcom')->assertFailed();
        Http::assertSentCount(1);
    }

    public function test_invalid_credentials_stop_at_the_first_request(): void
    {
        Http::fake(['*' => Http::response([], 401)]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(401);
        try {
            app(IntellcomCatalog::class)->refresh();
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_only_panel_owner_can_read_cached_catalog_and_filter_stock(): void
    {
        $this->sequence();
        app(IntellcomCatalog::class)->refresh();
        $this->assertFalse(IntellcomCatalogPage::canAccess());
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->assertFalse(IntellcomCatalogPage::canAccess());
        $owner = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $owner->email]);
        $this->actingAs($owner);
        Livewire::test(IntellcomCatalogPage::class)
            ->assertSee('01407')->assertSee('01408')->assertSee('მოთხოვნით')
            ->assertSee('FTP cable')->assertSee('305 მ')->assertDontSee('temporary')
            ->set('pageNumber', 2)->set('onlyAvailable', true)->assertSet('pageNumber', 1)->assertSee('01407')->assertDontSee('01408')
            ->set('warehouse', 'tb')->assertSee('10+')
            ->assertSee('ჩემი ფასი')->assertSee('სავიტრინო ფასი')->assertSee('0.67 ₾')->assertSee('ქსელი')
            ->assertSee('მომწოდებელი')->assertSee('რაოდენობა')
            ->call('clearCatalogFilters')->assertSet('warehouse', '')->assertSet('onlyAvailable', false)
            ->assertSee('01408')->assertSee('1.01 ₾');
        $this->travel(2)->hours();
        Livewire::test(IntellcomCatalogPage::class)->assertSee('მონაცემები მოძველებულია')
            ->assertDontSee('1.01 ₾')->assertDontSee('0.67 ₾')->assertDontSeeHtml('>10+</');
        Http::assertSentCount(4);
    }
}

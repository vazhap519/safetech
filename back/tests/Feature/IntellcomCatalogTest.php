<?php

namespace Tests\Feature;

use App\Filament\Pages\IntellcomCatalogPage;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Catalog\IntellcomCatalog;
use App\Support\Catalog\IntellcomProductDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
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
            $record = new Supplier;
            $record->forceFill([
                'source_present' => true, 'external_code' => '01234',
                'last_synced_at' => now()->setTimestamp($catalog->snapshot()['generated_at']),
            ]);
            $record->setRelation('supplier', new Supplier(['name' => 'Intellcom Group']));
            $details = app(IntellcomProductDetails::class);
            $this->assertSame([], $details->details($record));
            $owner = User::factory()->create(['is_admin' => true]);
            config(['cms.admin.email' => $owner->email]);
            $this->actingAs($owner);
            $state = $details->details($record);
            $this->assertSame($state, $details->column()->record($record)->getState());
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

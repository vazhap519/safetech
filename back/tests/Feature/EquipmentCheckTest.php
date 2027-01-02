<?php

namespace Tests\Feature;

use App\Support\Packages\EquipmentCatalog;
use App\Support\Packages\SupplierCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class EquipmentCheckTest extends TestCase
{
    public function test_neotech_failed_check_hides_old_offer_and_pauses_other_skus(): void
    {
        Http::preventStrayRequests();
        Http::fake(['shop.neotech.ge/*' => Http::response('', 429, ['Retry-After' => '90000'])]);
        Cache::put('supplier:v1:19983', ['tetri' => 107600, 'available' => true, 'date' => now()->toDateString()]);
        SupplierCheck::refresh(0);
        Http::assertNothingSent();
        SupplierCheck::refresh(1);
        SupplierCheck::refresh(1);
        Http::assertSentCount(1);
        $this->assertFalse(SupplierCheck::latest()['19983']['available']);
        $this->assertNull(collect(EquipmentCatalog::listings('ka'))->firstWhere('slug', 'equipment-19983')['price']['amount']);
        $this->assertNull(SupplierCheck::read('კოდი: 19983 0.00 ₾ გაყიდვაშია', '19983'));
    }

    public function test_supplier_price_and_sku_are_not_guessed(): void
    {
        $html = 'კოდი: <b>05099</b> 1<sup>32</sup> ₾ გაყიდვაშია';
        $this->assertSame(132, SupplierCheck::read($html, '05099')['tetri']);
        $this->assertNull(SupplierCheck::read($html, '5099'));
        $this->assertNull(SupplierCheck::read('კოდი: 05099 132 ₾ გაყიდვაშია', '05099'));
        $this->assertFalse(SupplierCheck::read('კოდი: 05099 შესაკვეთად დაგვიკავშირდით', '05099')['available']);
        $this->assertSame(310100, SupplierCheck::read('კოდი: 17193 3,101 00 ₾ გაყიდვაშია', '17193')['tetri']);
    }

    public function test_each_component_must_have_a_valid_non_future_check_before_quoting(): void
    {
        $this->travelTo(now('Asia/Tbilisi')->setDate(2026, 12, 19)->startOfDay());
        $archive = fn () => collect(EquipmentCatalog::listings('ka'))->firstWhere('slug', 'equipment-standard-4-archive');
        $valid = ['available' => true, 'tetri' => 132, 'date' => '2026-12-19'];
        Cache::put('supplier:v1:05099', $valid);
        $this->assertEquals(2906.60, $archive()['price']['amount']);
        foreach ([['date' => '2026-12-20'], ['date' => '2026-12-18xxx'], ['date' => null], ['available' => 'false']] as $bad) {
            Cache::put('supplier:v1:05099', $bad + $valid);
            $offer = $archive();
            $this->assertNull($offer['price']['amount']);
            $this->assertNull($offer['items'][4]['unitPrice']);
        }
    }

    public function test_changed_and_expired_prices_never_leak_into_kits(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 19));
        $offers = fn () => collect(EquipmentCatalog::listings('ka'))->keyBy('slug');
        $archive = 'equipment-standard-4-archive';
        $this->assertCount(27, $offers());
        $this->assertEquals(6800.60, $offers()['equipment-premium-16-archive']['price']['amount']);
        $this->assertEquals(2906.60, $offers()[$archive]['price']['amount']);
        $this->assertSame('მ', $offers()[$archive]['items'][4]['unit']);
        Cache::put('supplier:v1:05099', ['tetri' => 142, 'available' => true, 'date' => '2026-12-19']);
        $this->assertNull($offers()[$archive]['price']['amount']);
        $this->assertNull($offers()[$archive]['items'][4]['unitPrice']);
        $this->assertEquals(1558, $offers()['equipment-standard-4']['price']['amount']);
        $this->travel(10)->days();
        $this->assertNull($offers()['equipment-standard-4']['price']['amount']);
    }
}

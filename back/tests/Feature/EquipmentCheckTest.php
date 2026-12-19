<?php

namespace Tests\Feature;

use App\Support\Packages\EquipmentCatalog;
use App\Support\Packages\SupplierCheck;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class EquipmentCheckTest extends TestCase
{
    public function test_supplier_price_and_sku_are_not_guessed(): void
    {
        $html = 'კოდი: <b>05099</b> 1<sup>32</sup> ₾ გაყიდვაშია';
        $this->assertSame(132, SupplierCheck::read($html, '05099')['tetri']);
        $this->assertNull(SupplierCheck::read($html, '5099'));
        $this->assertNull(SupplierCheck::read('კოდი: 05099 132 ₾ გაყიდვაშია', '05099'));
        $this->assertFalse(SupplierCheck::read('კოდი: 05099 შესაკვეთად დაგვიკავშირდით', '05099')['available']);
        $this->assertSame(310100, SupplierCheck::read('კოდი: 17193 3,101 00 ₾ გაყიდვაშია', '17193')['tetri']);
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

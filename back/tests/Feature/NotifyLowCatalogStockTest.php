<?php

namespace Tests\Feature;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class NotifyLowCatalogStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_notifies_admin_once_per_identical_daily_stock_state(): void
    {
        Cache::flush();
        config(['cms.admin.email' => 'admin@example.com', 'mail.default' => 'array']);
        Event::fake([MessageSent::class]);
        $admin = User::factory()->create(['email' => 'admin@example.com', 'is_admin' => true]);
        $service = Service::query()->create([
            'name' => 'CCTV', 'title' => 'CCTV', 'slug' => 'low-stock-test',
            'description' => 'CCTV', 'is_published' => true,
        ]);
        QuoteCatalogItem::query()->create([
            'service_id' => $service->getKey(), 'component_key' => 'low-stock-camera',
            'name' => 'Low stock camera', 'category' => 'camera', 'markup_percentage' => 50,
            'stock_quantity' => 2, 'is_active' => true,
        ]);

        $this->artisan('catalog:notify-low-stock --threshold=5')->assertSuccessful();
        $this->assertCount(1, $admin->fresh()->notifications);
        Event::assertDispatched(MessageSent::class, fn (MessageSent $event): bool => $event->message->getTo()[0]->getAddress() === $admin->email);

        $this->artisan('catalog:notify-low-stock --threshold=5')->assertSuccessful();
        $this->assertCount(1, $admin->fresh()->notifications);
        Event::assertDispatchedTimes(MessageSent::class, 1);
    }
}

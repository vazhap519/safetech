<?php

namespace Tests\Feature;

use App\Filament\Pages\QuoteEnginePage;
use App\Filament\Resources\EstimateResource;
use App\Models\Estimate;
use App\Models\EstimateCreditNote;
use App\Models\EstimatePayment;
use App\Models\Service;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EstimateAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_configured_panel_admin_can_write_financial_records(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $admin->email]);
        $this->assertFalse(EstimateResource::canCreate());
        foreach ([User::factory()->create(['is_admin' => false]), User::factory()->create(['is_admin' => true]), $admin] as $user) {
            $this->actingAs($user);
            $allowed = $admin->is($user);
            $this->assertSame($allowed, EstimateResource::canCreate());
            $this->assertSame($allowed, EstimateResource::canEdit(new Estimate));
            foreach ([EstimatePayment::class, EstimateCreditNote::class] as $model) {
                $this->assertSame($allowed, $user->can('create', $model));
                $this->assertSame($allowed, $user->can('update', new $model));
                $this->assertSame($allowed, $user->can('delete', new $model));
            }
        }
    }

    public function test_quote_without_lead_rejects_unauthorized_save_before_service_lookup(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        try {
            (new QuoteEnginePage)->saveQuote();
            $this->fail('Expected forbidden');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('estimates', 0);
    }

    public function test_admin_cannot_persist_usd_quote_as_gel_invoice(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $admin->email]);
        $this->actingAs($admin);
        $page = new class extends QuoteEnginePage
        {
            public function service(): ?Service
            {
                return new Service;
            }

            public function quote(): array
            {
                return ['currency' => 'USD', 'final_total' => 100];
            }
        };
        $this->assertNull($page->saveQuote());
        $this->assertDatabaseCount('estimates', 0);
    }
}

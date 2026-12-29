<?php

namespace Tests\Feature;

use App\Filament\Resources\EstimateResource;
use App\Models\Estimate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimatePdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_deadline_and_warranty_are_independent_of_purchase_prices(): void
    {
        $this->freezeTime();
        $invoice = Estimate::query()->create([
            'project_type' => 'cctv', 'client_name' => 'Test', 'final_total' => 100,
            'calculation' => ['line_items' => [
                ['label' => 'Camera', 'quantity' => 1, 'cost_unit' => 71.51, 'sell_unit' => 100, 'sell_total' => 100],
                ['key' => 'discount', 'label' => 'Discount', 'quantity' => 1],
            ]],
        ]);
        $this->assertSame(now('Asia/Tbilisi')->addDays(7)->toDateString(), $invoice->refresh()->due_date->toDateString());
        $lines = EstimateResource::warrantyOptions($invoice);
        $this->assertSame(['line_0'], array_keys($lines));
        $html = view('estimates.warranty', [
            'number' => 'TEST', 'contact' => [], 'customer' => 'Test', 'lines' => $lines,
            'serials' => 'ABC', 'start' => CarbonImmutable::parse('2024-02-29'),
        ])->render();
        $this->assertStringContainsString('28.02.2025', $html);
        $this->assertStringContainsString('Camera', $html);
        $this->assertStringContainsString(Estimate::SUPPLIER, $html);
        $this->assertStringContainsString('მყიდველი', $html);
        $this->assertFalse(Estimate::approvedAccount('GE00TB0000000000000000'));
        $this->assertFalse($invoice->usesSupplierAccount());
        $this->assertStringNotContainsString('71.51', $html);
        $this->assertStringStartsWith('%PDF-', Pdf::loadHTML($html)->output());
    }

    public function test_admin_can_download_a_private_unicode_pdf(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        config()->set('cms.admin.email', $admin->email);
        $estimate = Estimate::query()->create([
            'client_name' => 'ქართული კომპანია',
            'project_type' => 'cctv',
            'final_total' => 1475.59,
            'vat_included' => true,
            'vat_rate' => 18,
            'vat_amount' => 225.09,
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => 'unpaid',
            'bank_name' => 'Test Bank',
            'bank_account' => 'GE00TB0000000000000000',
            'payment_reference' => 'INV-TEST',
            'calculation' => [
                'line_items' => [[
                    'label' => 'ვიდეოკამერა',
                    'quantity' => 2,
                    'unit' => 'ცალი',
                    'sell_unit' => 625.25,
                    'sell_total' => 1250.50,
                ]],
            ],
        ]);

        $this->assertFalse($estimate->hasInvalidInvoice());
        $estimate->vat_amount = 225.08;
        $this->assertTrue($estimate->hasInvalidInvoice());
        $estimate->refresh();

        $response = $this->actingAs($admin)
            ->get(route('admin.estimates.pdf', $estimate));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('x-robots-tag', 'noindex, nofollow, noarchive');

        $cacheControl = (string) $response->headers->get('cache-control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('max-age=0', $cacheControl);
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_quote_engine_pdf_uses_client_note_and_never_internal_notes(): void
    {
        $estimate = Estimate::query()->create([
            'client_name' => 'კლიენტი',
            'project_type' => 'service',
            'project_title' => 'დომოფონის პროექტი',
            'payment_status' => 'unpaid',
            'location' => 'თბილისი',
            'final_total' => 1500,
            'notes' => 'შიდა თვითღირებულება და მომწოდებლის პირადი შენიშვნა',
            'calculation' => [
                'quote_engine' => true,
                'service_name' => 'ვიდეოდომოფონი',
                'client_note' => 'შეთავაზება მოქმედებს 7 დღე.',
                'summary' => [
                    'სერვისი' => 'ვიდეოდომოფონი',
                    'პარამეტრები' => '34 ბინა · 1 კარი',
                ],
                'financial' => [
                    'service_subtotal' => 100,
                    'component_subtotal' => 1200,
                    'labor_subtotal' => 200,
                    'discount_amount' => 0,
                    'final_total' => 1500,
                ],
                'line_items' => [[
                    'label' => 'ვიდეოდომოფონის მონიტორი',
                    'quantity' => 34,
                    'unit' => 'pcs',
                    'unit_cost' => 100,
                    'sell_unit' => 160,
                    'sell_total' => 5440,
                ]],
            ],
        ]);

        $html = view('estimates.pdf', [
            'estimate' => $estimate,
            'calculation' => $estimate->calculation,
            'branding' => [],
            'contact' => [],
        ])->render();

        $this->assertStringContainsString('შეთავაზება მოქმედებს 7 დღე.', $html);
        $this->assertStringContainsString('34 ბინა · 1 კარი', $html);
        $this->assertStringContainsString('>გადასახდელი</td>', $html);
        $this->assertStringNotContainsString('unpaid', $html);
        $this->assertStringNotContainsString('შიდა თვითღირებულება', $html);
        $this->assertStringContainsString('ხელობის საფასური', $html);
        $this->assertStringContainsString('სრული ღირებულება', $html);
    }

    public function test_recalculating_an_estimate_does_not_subtract_prior_vat(): void
    {
        $fields = [
            'project_type' => 'service',
            'manual_items' => [['label' => 'Cable', 'quantity' => 2, 'unit_cost' => 40]],
            'markup_rate' => 0.25,
            'vat_included' => true,
            'vat_rate' => 18,
            'vat_amount' => 10,
        ];
        $updated = EstimateResource::hydrateCalculatedFields($fields);
        $this->assertSame(18.0, $updated['vat_amount']);
        $this->assertSame(118.0, $updated['final_total']);
        $this->assertSame(118.0, EstimateResource::hydrateCalculatedFields($updated)['final_total']);
    }

    public function test_non_admin_cannot_download_an_estimate_pdf(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $estimate = Estimate::query()->create(['final_total' => 0]);

        $this->actingAs($user)
            ->get(route('admin.estimates.pdf', $estimate))
            ->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Resources\EstimateResource;
use App\Models\Estimate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EstimatePdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_vat_rate_must_fit_the_invoice_column_before_tax_is_calculated(): void
    {
        $data = ['final_total' => 10000, 'vat_included' => true];
        $valid = EstimateResource::applyInvoiceFields($data + ['vat_rate' => '18.01']);
        $this->assertSame(1801.0, $valid['vat_amount']);
        $this->assertSame(11801.0, $valid['final_total']);
        $this->assertSame($valid, EstimateResource::applyInvoiceFields($valid));

        foreach (['18.005', '100.01', '-0.01', 'invalid'] as $rate) {
            try {
                EstimateResource::applyInvoiceFields($data + ['vat_rate' => $rate]);
                $this->fail('Unusable VAT rate accepted: '.$rate);
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('vat_rate', $exception->errors());
            }
        }
    }

    public function test_private_issuer_is_bound_to_matching_account_and_warranty_has_no_prices(): void
    {
        $account = 'GE70TB'.str_repeat('0', 16);
        config(['invoices.issuer' => 'Demo Supplier', 'invoices.iban' => $account]);
        $invoice = Estimate::query()->create([
            'project_type' => 'service', 'client_name' => 'Buyer', 'final_total' => 100,
            'payment_status' => 'unpaid',
            'calculation' => ['line_items' => [[
                'label' => 'Camera', 'quantity' => 1, 'unit_cost' => 71.51, 'retail_price' => 100,
                'sell_unit' => 100, 'sell_total' => 100,
            ]]],
        ])->refresh();
        $this->assertSame($account, $invoice->bank_account);
        $this->assertTrue($invoice->usesIssuerAccount());
        $render = fn () => view('estimates.pdf', [
            'estimate' => $invoice, 'calculation' => $invoice->calculation, 'contact' => [], 'branding' => [],
        ])->render();
        $html = $render();
        foreach (['Demo Supplier', 'გადახდის რეკვიზიტები', 'TBCBGE22', $account, 'გადასახდელი', '7 დღე', '100.00 GEL'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('71.51', $html);
        $this->assertStringStartsWith('%PDF-', Pdf::loadHTML($html)->output());
        $warranty = view('estimates.warranty', [
            'number' => 'DEMO', 'lines' => EstimateResource::warrantyOptions($invoice),
            'start' => CarbonImmutable::parse('2024-02-29'), 'customer' => 'Other & Buyer',
            'serials' => 'CAM-001', 'contact' => [],
        ])->render();
        foreach (['Demo Supplier', 'Other &amp; Buyer', '28.02.2025', 'CAM-001'] as $text) {
            $this->assertStringContainsString($text, $warranty);
        }
        foreach (['71.51', '100.00', $account] as $secret) {
            $this->assertStringNotContainsString($secret, $warranty);
        }
        $this->assertStringStartsWith('%PDF-', Pdf::loadHTML($warranty)->output());
        $invoice->payment_status = 'cancelled';
        $this->assertSame([], EstimateResource::warrantyOptions($invoice));
        $this->assertStringNotContainsString($account, $render());
        $this->assertStringContainsString('Demo Supplier', $render());
        $invoice->payment_status = 'unpaid';
        $invoice->bank_account = null;
        $this->assertStringNotContainsString('გადახდის რეკვიზიტები', $render());
        $invoice->bank_name = null;
        $this->assertStringContainsString('Demo Supplier', $render());
        $this->assertStringNotContainsString('TBCBGE22', $render());
        $this->assertStringContainsString('მყიდველის ხელმოწერა', $warranty);
        config(['invoices.iban' => 'GE00TB'.str_repeat('0', 16)]);
        $this->assertNull(Estimate::issuerAccount());
        $this->assertFalse($invoice->usesIssuerAccount());
        $this->assertSame($account, $invoice->fresh()->bank_account);
    }

    public function test_partial_payment_prints_localized_method_and_balance_without_private_notes(): void
    {
        $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 118, 'vat_rate' => 18,
            'vat_included' => true, 'vat_amount' => 18, 'calculation' => ['line_items' => [[
                'label' => 'Camera', 'quantity' => 1, 'retail_price' => 100, 'sell_unit' => 100, 'sell_total' => 100,
            ]]]]);
        $invoice->payments()->create(['paid_at' => now(), 'amount' => 40.25, 'method' => 'bank_transfer', 'note' => 'PRIVATE-PAYMENT']);
        $this->view('estimates.pdf', ['estimate' => $invoice->refresh(), 'calculation' => $invoice->calculation,
            'branding' => [], 'contact' => []])->assertSee('საბანკო გადარიცხვა')->assertSee('77.75 GEL')
            ->assertDontSee('bank_transfer')->assertDontSee('PRIVATE-PAYMENT');
    }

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

    public function test_invoice_rejects_non_finite_cost_snapshots(): void
    {
        $line = ['quantity' => 1, 'sell_unit' => 100, 'sell_total' => 100, 'retail_price' => 100];
        $this->assertFalse(Estimate::hasUnverifiedPrices(['line_items' => [$line]], 100));

        foreach (['unit_cost', 'cost_unit', 'purchase_price'] as $key) {
            foreach (['1e999', '-1e999', NAN] as $invalid) {
                $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$line + [$key => $invalid]]], 100));
            }
        }
    }

    public function test_invoice_rejects_amounts_outside_integer_cent_range(): void
    {
        $line = ['quantity' => 1, 'sell_unit' => 100, 'sell_total' => 100, 'retail_price' => 100];
        $calculation = ['line_items' => [$line]];

        foreach ([INF, NAN, 1e20] as $invalid) {
            $this->assertTrue(Estimate::hasUnverifiedPrices($calculation, $invalid));
        }

        $large = ['quantity' => 1, 'sell_unit' => 1e20, 'sell_total' => 1e20, 'retail_price' => 1e20];
        $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$large]]));
    }
}

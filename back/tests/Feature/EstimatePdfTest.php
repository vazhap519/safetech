<?php

namespace Tests\Feature;

use App\Filament\Resources\EstimateResource;
use App\Models\Estimate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimatePdfTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_pdf_uses_final_quantities_after_component_changes_and_keeps_cost_private(): void
    {
        $estimate = new Estimate([
            'client_name' => 'TEST',
            'project_type' => 'service',
            'payment_status' => 'unpaid',
            'final_total' => 151,
        ]);
        $calculation = [
            'quote_engine' => true,
            'summary' => ['სერვისი' => 'CCTV', 'პარამეტრები' => 'კამერების რაოდენობა: 4'],
            'financial' => ['component_subtotal' => 151, 'final_total' => 151],
            'line_items' => [[
                'label' => 'IP კამერა',
                'quantity' => 1,
                'unit' => 'pcs',
                'unit_cost' => 128.35,
                'sell_unit' => 151,
                'sell_total' => 151,
            ]],
        ];
        $render = fn () => view('estimates.pdf', [
            'estimate' => $estimate,
            'calculation' => $calculation,
            'branding' => [],
            'contact' => [],
        ])->render();

        $estimate->component_overrides = ['camera' => ['purchase_price' => 128.35]];
        $this->assertStringContainsString('კამერების რაოდენობა: 4', $render());

        foreach ([['quantity' => 1], ['quantity' => 0], ['selected' => false]] as $change) {
            $estimate->component_overrides = ['camera' => $change];
            $html = $render();
            $this->assertStringNotContainsString('კამერების რაოდენობა: 4', $html);
            $this->assertStringContainsString('კომპლექტაცია შეცვლილია', $html);
            $this->assertStringContainsString('₾151.00', $html);
            $this->assertStringContainsString('გადაუხდელი', $html);
            $this->assertStringContainsString('ცალი', $html);
            $this->assertStringNotContainsString('128.35', $html);
            $this->assertStringNotContainsString('ხელობის საფასური', $html);
        }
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

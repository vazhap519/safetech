<?php

namespace Tests\Feature;

use App\Filament\Pages\QuoteEnginePage;
use App\Filament\Resources\EstimateResource\Pages\EditEstimate;
use App\Jobs\SendEstimateInvoiceEmail;
use App\Models\CameraPlan;
use App\Models\ContactLead;
use App\Models\Estimate;
use App\Models\EstimateEmailDelivery;
use App\Models\EstimatePayment;
use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\User;
use App\Support\Calculators\CanonicalServiceCalculator;
use App\Support\Estimates\EstimatePdfDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class CameraPlanQuoteInvoiceFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_camera_plan_to_cancelled_invoice_business_flow(): void
    {
        config(['mail.default' => 'array']);
        $admin = User::factory()->create(['is_admin' => true]);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $service = Service::query()->create([
            'slug' => 'security-camera-installation',
            'name' => 'CCTV',
            'title' => 'CCTV',
            'description' => 'CCTV installation',
            'seo_description' => 'CCTV installation',
            'is_published' => true,
            'lead_form' => CanonicalServiceCalculator::for('security-camera-installation', 'CCTV'),
        ]);
        foreach ($service->lead_form['components'] as $component) {
            QuoteCatalogItem::query()->create([
                'service_id' => $service->getKey(),
                'component_key' => $component['key'],
                'name' => $component['title_ka'],
                'category' => $component['category'],
                'purchase_price' => 85,
                'sale_price' => 100,
                'is_active' => true,
            ]);
        }

        $plan = CameraPlan::query()->create([
            'title' => 'Warehouse camera plan',
            'contact_name' => 'Test Client',
            'contact_phone' => '+995555000000',
            'contact_email' => 'client@example.com',
            'status' => 'new',
            'privacy_accepted_at' => now(),
            'layout' => [
                'recordingDays' => 30,
                'storageReservePercent' => 20,
                'cameras' => [
                    ['megapixels' => 4, 'fps' => 15, 'codec' => 'h265', 'bitrateMbps' => 4, 'recordingMode' => 'continuous'],
                    ['megapixels' => 8, 'fps' => 20, 'codec' => 'h265plus', 'bitrateMbps' => 8, 'recordingMode' => 'motion', 'hoursPerDay' => 24, 'motionPercent' => 40],
                ],
            ],
        ]);

        $lead = ContactLead::query()->create([
            'name' => 'Test Client',
            'phone' => '+995555000000',
            'service_slug' => $service->slug,
            'source' => 'consultation',
        ]);

        Livewire::withQueryParams(['camera_plan' => $plan->getKey(), 'contact_lead' => $lead->getKey()])
            ->test(QuoteEnginePage::class)
            ->assertSet('serviceId', $service->getKey())
            ->assertSet('clientName', 'Test Client')
            ->assertSet('values.camera_count', 2)
            ->assertSet('values.recording_days', 30)
            ->assertSet('values.required_storage_tb', fn ($value): bool => (float) $value > 0)
            ->set('laborPrice', 250)
            ->call('saveQuote');

        $estimate = Estimate::query()->latest('id')->firstOrFail();
        $this->assertSame($service->getKey(), $estimate->service_id);
        $this->assertTrue($lead->is($estimate->contactLead));
        $this->assertSame('Test Client', $estimate->client_name);
        $this->assertGreaterThan(0, (float) data_get($estimate->configuration, 'values.required_storage_tb'));
        $this->assertNotEmpty(data_get($estimate->calculation, 'line_items'));
        $this->assertFalse(Estimate::hasUnverifiedPrices($estimate->calculation));
        $this->assertTrue(collect($estimate->calculation['line_items'])->contains(
            fn (array $line): bool => (float) ($line['unit_cost'] ?? 0) === 85.0 && (float) $line['sell_unit'] === 100.0
        ));

        Livewire::test(EditEstimate::class, ['record' => $estimate->getRouteKey()])
            ->fillForm([
                'vat_included' => true,
                'vat_rate' => 18,
                'due_date' => now()->addDays(10)->toDateString(),
                'payment_status' => 'unpaid',
                'bank_name' => 'Test Bank',
                'bank_account' => 'GE00TB0000000000000000',
                'payment_reference' => 'CAMERA-PLAN-TEST',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $estimate->refresh();
        $this->assertTrue($lead->is($estimate->contactLead));
        $this->assertGreaterThan(0, (float) $estimate->vat_amount);
        $this->assertSame('Test Bank', $estimate->bank_name);

        $this->get(route('admin.estimates.pdf', $estimate))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-robots-tag', 'noindex, nofollow, noarchive');

        $delivery = EstimateEmailDelivery::query()->create([
            'estimate_id' => $estimate->getKey(),
            'recipient_email' => $estimate->email,
            'status' => 'pending',
            'created_by' => $admin->getKey(),
        ]);
        (new SendEstimateInvoiceEmail($delivery->getKey()))->handle(app(EstimatePdfDocument::class));

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('client@example.com', $message->getTo()[0]->getAddress());
        $this->assertCount(1, $message->getAttachments());
        $this->assertSame('pdf', $message->getAttachments()[0]->getMediaSubtype());
        $this->assertSame('sent', $delivery->refresh()->status);

        $firstPayment = round((float) $estimate->final_total * 0.4, 2);
        EstimatePayment::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => $firstPayment,
            'paid_at' => now(),
            'method' => 'bank_transfer',
            'reference' => 'PAYMENT-1',
            'created_by' => $admin->getKey(),
        ]);

        $estimate->refresh();
        $this->assertSame('partial', $estimate->payment_status);
        $this->assertSame($firstPayment, $estimate->paidAmount());
        $remainingBalance = round((float) $estimate->final_total - $firstPayment, 2);
        $this->assertSame($remainingBalance, $estimate->balanceDue());

        $creditNote = $estimate->cancelWithCreditNote('Client cancelled the remaining camera installation scope', $admin->getKey());

        $estimate->refresh();
        $this->assertNotNull($creditNote);
        $this->assertSame($remainingBalance, (float) $creditNote->amount);
        $this->assertSame('issued', $creditNote->status);
        $this->assertSame('cancelled', $estimate->payment_status);
        $this->assertSame(0.0, $estimate->balanceDue());
        $this->assertCount(1, $estimate->payments);
        $this->assertCount(1, $estimate->creditNotes);

        $cancelledPdf = app(EstimatePdfDocument::class)->render($estimate);
        $this->assertStringStartsWith('%PDF-', $cancelledPdf);
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\SendEstimateInvoiceEmail;
use App\Mail\EstimateInvoiceMail;
use App\Models\Estimate;
use App\Models\EstimateEmailDelivery;
use App\Support\Estimates\EstimatePdfDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendEstimateInvoiceEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_email_is_sent_with_pdf_and_delivery_is_recorded(): void
    {
        Mail::fake();
        $estimate = Estimate::query()->create([
            'project_type' => 'service',
            'client_name' => 'Test Client',
            'email' => 'client@example.com',
            'final_total' => 500,
            'calculation' => ['line_items' => [[
                'quantity' => 2, 'unit_cost' => 180, 'retail_price' => 250, 'sell_unit' => 250, 'sell_total' => 500,
            ]]],
            'payment_status' => 'unpaid',
        ]);
        $delivery = EstimateEmailDelivery::query()->create([
            'estimate_id' => $estimate->getKey(),
            'recipient_email' => 'client@example.com',
            'status' => 'pending',
        ]);

        (new SendEstimateInvoiceEmail($delivery->getKey()))->handle(app(EstimatePdfDocument::class));

        Mail::assertSent(EstimateInvoiceMail::class, fn (EstimateInvoiceMail $mail): bool => $mail->hasTo('client@example.com') && count($mail->attachments()) === 1
        );
        $delivery->refresh();
        $this->assertSame('sent', $delivery->status);
        $this->assertNotNull($delivery->sent_at);
        $this->assertNull($delivery->error_message);

        (new SendEstimateInvoiceEmail($delivery->getKey()))->handle(app(EstimatePdfDocument::class));
        Mail::assertSent(EstimateInvoiceMail::class, 1);
    }
}

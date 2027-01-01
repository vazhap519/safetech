<?php

namespace Tests\Feature;

use App\Jobs\SendEstimateInvoiceEmail;
use App\Models\Estimate;
use App\Models\EstimateEmailDelivery;
use App\Support\Estimates\EstimatePdfDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendEstimateInvoiceEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_queued_delivery_cannot_send_a_changed_invoice_or_recipient(): void
    {
        Mail::fake();
        $this->freezeTime();
        $invoice = Estimate::create([
            'project_type' => 'service', 'client_name' => 'First', 'final_total' => 100,
            'calculation' => ['line_items' => [['quantity' => 1, 'sell_unit' => 100, 'sell_total' => 100]]],
        ]);
        foreach (['client', 'recipient', 'payment', 'second_payment', 'during_render'] as $change) {
            $delivery = $invoice->emailDeliveries()->create(['recipient_email' => 'first@example.test', 'status' => 'pending']);
            $job = unserialize(serialize(new SendEstimateInvoiceEmail($delivery->id)));
            match ($change) {
                'client' => $invoice->update(['client_name' => 'Second']),
                'recipient' => $delivery->update(['recipient_email' => 'second@example.test']),
                'payment', 'second_payment' => $invoice->payments()->create(['amount' => 10, 'paid_at' => now(), 'method' => 'cash']),
                'during_render' => null,
            };
            $document = app(EstimatePdfDocument::class);
            if ($change === 'during_render') {
                $document = $this->mock(EstimatePdfDocument::class);
                $document->shouldReceive('render')->once()->andReturnUsing(function () use ($delivery): string {
                    $delivery->update(['recipient_email' => 'changed@example.test']);

                    return 'test PDF';
                });
            }
            $job->handle($document);
            Mail::assertNothingSent();
            $this->assertSame('failed', $delivery->refresh()->status);
            $this->assertNull($delivery->sent_at);
        }
    }

    public function test_vetoed_message_is_not_recorded_as_sent(): void
    {
        config(['mail.default' => 'array']);
        app('events')->listen(MessageSending::class, fn () => false);
        $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        $delivery = $invoice->emailDeliveries()->create(['recipient_email' => 'qa@example.test', 'status' => 'pending']);
        $document = $this->mock(EstimatePdfDocument::class);
        $document->shouldReceive('render')->once()->andReturn('test PDF');

        (new SendEstimateInvoiceEmail($delivery->id))->handle($document);

        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertSame('failed', $delivery->refresh()->status);
        $this->assertNull($delivery->sent_at);
        $this->assertNotNull($delivery->failed_at);
    }

    public function test_transport_errors_are_private_and_delivery_can_retry(): void
    {
        $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        $delivery = $invoice->emailDeliveries()->create(['recipient_email' => 'qa@example.test', 'status' => 'pending']);
        $job = new SendEstimateInvoiceEmail($delivery->id);
        $document = $this->mock(EstimatePdfDocument::class);
        $document->shouldReceive('render')->twice()->andReturn('test PDF');
        Mail::shouldReceive('to')->twice()->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('private transport details'));
        Mail::shouldReceive('send')->once()->andReturn($this->mock(SentMessage::class));

        try {
            $job->handle($document);
            $this->fail('Expected a retryable failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('Invoice delivery failed.', $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
        $this->assertSame('failed', $delivery->refresh()->status);
        $this->assertSame('ინვოისის გაგზავნა ვერ მოხერხდა.', $delivery->error_message);
        $job->handle($document);
        $this->assertSame('sent', $delivery->refresh()->status);
        $this->assertNull($delivery->error_message);
        $this->assertNull($delivery->failed_at);
    }

    public function test_overlapping_workers_do_not_send_the_same_delivery_twice(): void
    {
        $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        $delivery = $invoice->emailDeliveries()->create(['recipient_email' => 'qa@example.test', 'status' => 'pending']);
        $first = new SendEstimateInvoiceEmail($delivery->id);
        $second = unserialize(serialize($first));
        $document = $this->mock(EstimatePdfDocument::class);
        $document->shouldReceive('render')->andReturn('test PDF');
        $calls = 0;
        Mail::shouldReceive('to')->andReturnSelf();
        Mail::shouldReceive('send')->andReturnUsing(function () use (&$calls, $second, $document) {
            if (++$calls === 1) {
                // Worker two starts after worker one's final check but before it records success.
                $second->handle($document);
            }

            return $this->mock(SentMessage::class);
        });

        $first->handle($document);
        $this->assertSame(1, $calls);
        $this->assertSame('sent', $delivery->refresh()->status);
        $this->assertNotNull($delivery->sent_at);
    }

    public function test_invoice_email_is_sent_with_pdf_and_delivery_is_recorded(): void
    {
        config(['mail.default' => 'array']);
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

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('client@example.com', $message->getTo()[0]->getAddress());
        $this->assertCount(1, $message->getAttachments());
        $this->assertSame('pdf', $message->getAttachments()[0]->getMediaSubtype());
        $delivery->refresh();
        $this->assertSame('sent', $delivery->status);
        $this->assertNotNull($delivery->sent_at);
        $this->assertNull($delivery->error_message);

        (new SendEstimateInvoiceEmail($delivery->getKey()))->handle(app(EstimatePdfDocument::class));
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }
}

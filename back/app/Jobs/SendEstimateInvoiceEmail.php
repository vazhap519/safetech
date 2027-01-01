<?php

namespace App\Jobs;

use App\Mail\EstimateInvoiceMail;
use App\Models\EstimateEmailDelivery;
use App\Support\Estimates\EstimatePdfDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class SendEstimateInvoiceEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    private ?string $revision = null;

    public function __construct(public int $deliveryId, ?string $invoiceRevision = null, ?string $recipient = null)
    {
        if ($invoiceRevision === null || $recipient === null) {
            $delivery = EstimateEmailDelivery::with('estimate')->findOrFail($deliveryId);
            $invoiceRevision = $delivery->estimate->invoiceRevision();
            $recipient = $delivery->recipient_email;
        }
        $this->revision = hash('sha256', $invoiceRevision.'|'.$recipient);
    }

    private function isCurrent(EstimateEmailDelivery $delivery): bool
    {
        if ($this->revision === hash('sha256', $delivery->estimate->invoiceRevision().'|'.$delivery->recipient_email)) {
            return true;
        }

        // Jobs created before revision tracking also need a fresh confirmation.
        $delivery->newQuery()->whereKey($delivery->id)->whereNull('sent_at')->where('status', '!=', 'sent')->update([
            'status' => 'failed', 'failed_at' => now(),
            'error_message' => 'გადაამოწმეთ ინვოისის ვერსია და მიმღები. საჭიროა ხელახლა გაგზავნა.',
        ]);

        return false;
    }

    public function handle(EstimatePdfDocument $document): void
    {
        $lock = Cache::store('database')->lock('estimate:invoice-mail:'.$this->deliveryId, 180);
        if (! $lock->get()) {
            $this->release(10);

            return;
        }

        try {
            $this->deliver($document);
        } finally {
            $lock->release();
        }
    }

    private function deliver(EstimatePdfDocument $document): void
    {
        $delivery = EstimateEmailDelivery::query()->with('estimate')->findOrFail($this->deliveryId);

        if ($delivery->sent_at !== null || $delivery->status === 'sent') {
            return;
        }

        try {
            abort_if($delivery->estimate->payment_status === 'cancelled', 422, 'გაუქმებული ინვოისი ვერ გაიგზავნება.');

            if (! $this->isCurrent($delivery)) {
                return;
            }
            $pdf = $document->render($delivery->estimate);
            $current = $delivery->fresh('estimate');
            if (! $current || $current->sent_at !== null || $current->status === 'sent' || ! $this->isCurrent($current)) {
                return;
            }
            $sent = Mail::to($delivery->recipient_email)->send(new EstimateInvoiceMail($delivery->estimate, $pdf));
            if ($sent === null) {
                // A MessageSending listener can veto delivery without throwing.
                $delivery->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'error_message' => 'წერილის გაგზავნა შეჩერდა.',
                ]);

                return;
            }
            $delivery->update(['status' => 'sent', 'sent_at' => now(), 'failed_at' => null, 'error_message' => null]);
        } catch (Throwable $exception) {
            $delivery->update([
                'status' => 'failed',
                'failed_at' => now(),
                'error_message' => 'ინვოისის გაგზავნა ვერ მოხერხდა.',
            ]);

            // Transport and rendering errors may contain private recipient data.
            if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 422) {
                abort(422, 'ინვოისის გაგზავნა ვერ მოხერხდა.');
            }

            throw new RuntimeException('Invoice delivery failed.');
        }
    }
}

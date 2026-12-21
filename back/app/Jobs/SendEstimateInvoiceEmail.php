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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendEstimateInvoiceEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function handle(EstimatePdfDocument $document): void
    {
        $delivery = EstimateEmailDelivery::query()->with('estimate')->findOrFail($this->deliveryId);

        if ($delivery->sent_at !== null || $delivery->status === 'sent') {
            return;
        }

        try {
            abort_if($delivery->estimate->payment_status === 'cancelled', 422, 'გაუქმებული ინვოისი ვერ გაიგზავნება.');

            Mail::to($delivery->recipient_email)->send(new EstimateInvoiceMail(
                $delivery->estimate,
                $document->render($delivery->estimate),
            ));
            $delivery->update(['status' => 'sent', 'sent_at' => now(), 'failed_at' => null, 'error_message' => null]);
        } catch (Throwable $exception) {
            $delivery->update([
                'status' => 'failed',
                'failed_at' => now(),
                'error_message' => Str::limit($exception->getMessage(), 2000, ''),
            ]);

            throw $exception;
        }
    }
}

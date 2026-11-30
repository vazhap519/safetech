<?php

namespace App\Mail;

use App\Models\Estimate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EstimateInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Estimate $estimate, private readonly string $pdfContents) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "SafeTech ინვოისი {$this->estimate->estimate_number}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.estimate-invoice');
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->pdfContents, "{$this->estimate->estimate_number}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}

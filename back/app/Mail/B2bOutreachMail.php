<?php

namespace App\Mail;

use App\Models\B2bLead;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class B2bOutreachMail extends Mailable
{
    use SerializesModels;

    public readonly int $step;

    public readonly string $companyName;

    public readonly ?string $category;

    public function __construct(public readonly B2bLead $lead, ?int $step = null)
    {
        $this->step = max(0, min(3, $step ?? (int) $lead->step));
        $this->companyName = $this->cleanLine($lead->company_name);
        $this->category = $lead->category !== null ? $this->cleanLine($lead->category) : null;
    }

    public function envelope(): Envelope
    {
        $fromAddress = (string) config('outreach.from_address', 'info@safetech.ge');
        $fromName = (string) config('outreach.from_name', 'SafeTech Georgia');
        $replyTo = (string) config('outreach.reply_to', $fromAddress);

        return new Envelope(
            from: new Address($fromAddress, $fromName),
            replyTo: [new Address($replyTo, $fromName)],
            subject: $this->lead->hasDraftMessage()
                ? $this->cleanLine($this->lead->draft_subject)
                : $this->subjectForStep(),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: $this->lead->hasDraftMessage() ? 'emails.outreach.draft' : "emails.outreach.step-{$this->step}",
        );
    }

    private function subjectForStep(): string
    {
        return match ($this->step) {
            0 => "უსაფრთხოების და IT ინფრასტრუქტურა — {$this->companyName}",
            1 => "Re: უსაფრთხოების და IT ინფრასტრუქტურა — {$this->companyName}",
            2 => "მოკლე კითხვა — {$this->companyName}",
            default => "ბოლო შეხსენება — {$this->companyName}",
        };
    }

    private function cleanLine(string $value): string
    {
        return trim(preg_replace('/[\r\n]+/', ' ', $value) ?? $value);
    }
}

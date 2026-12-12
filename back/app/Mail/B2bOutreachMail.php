<?php

namespace App\Mail;

use App\Models\B2bLead;
use App\Support\Outreach\B2bOutreachTemplateStore;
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

    public readonly ?string $customSubject;

    public readonly ?string $customBody;

    public function __construct(public readonly B2bLead $lead, ?int $step = null)
    {
        $this->step = max(0, min(3, $step ?? (int) $lead->step));
        $this->companyName = $this->cleanLine($lead->company_name);
        $this->category = $lead->category !== null ? $this->cleanLine($lead->category) : null;

        $override = ! $lead->hasDraftMessage()
            ? app(B2bOutreachTemplateStore::class)->customForStep($this->step)
            : null;

        if ($override !== null) {
            $this->customSubject = $this->cleanLine(
                B2bOutreachTemplateStore::interpolate(
                    $override['subject'],
                    $this->companyName,
                    $this->category,
                ),
            );
            $this->customBody = B2bOutreachTemplateStore::interpolate(
                $override['body'],
                $this->companyName,
                $this->category,
            );
        } else {
            $this->customSubject = null;
            $this->customBody = null;
        }
    }

    public function envelope(): Envelope
    {
        $fromAddress = (string) config('outreach.from_address', 'info@safetech.ge');
        $fromName = (string) config('outreach.from_name', 'SafeTech Georgia');
        $replyTo = (string) config('outreach.reply_to', $fromAddress);

        $subject = match (true) {
            $this->lead->hasDraftMessage() => $this->cleanLine((string) $this->lead->draft_subject),
            $this->customSubject !== null => $this->customSubject,
            default => $this->subjectForStep(),
        };

        return new Envelope(
            from: new Address($fromAddress, $fromName),
            replyTo: [new Address($replyTo, $fromName)],
            subject: $subject,
        );
    }

    public function content(): Content
    {
        $view = match (true) {
            $this->lead->hasDraftMessage() => 'emails.outreach.draft',
            $this->customBody !== null => 'emails.outreach.custom',
            default => "emails.outreach.step-{$this->step}",
        };

        return new Content(text: $view);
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

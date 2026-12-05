<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class B2bLead extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REPLIED = 'replied';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_BOUNCED = 'bounced';

    public const MAX_STEP = 4;

    protected $fillable = [
        'company_name',
        'email',
        'category',
        'source_url',
        'draft_subject',
        'draft_body',
        'step',
        'status',
        'last_sent_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'step' => 'integer',
            'last_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $lead): void {
            $lead->company_name = trim((string) $lead->company_name);
            $lead->email = mb_strtolower(trim((string) $lead->email));
            $lead->category = filled($lead->category) ? trim((string) $lead->category) : null;
            $lead->step = max(0, min(self::MAX_STEP, (int) ($lead->step ?? 0)));
            $lead->status = in_array($lead->status, array_keys(self::statusLabels()), true)
                ? $lead->status
                : self::STATUS_DRAFT;
        });
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => 'მონახაზი',
            self::STATUS_ACTIVE => 'აქტიური (Active)',
            self::STATUS_REPLIED => 'უპასუხა (Replied)',
            self::STATUS_COMPLETED => 'დასრულებული (Completed)',
            self::STATUS_BOUNCED => 'შეცდომა / Bounce',
        ];
    }

    /** @return array<int, string> */
    public static function stepLabels(): array
    {
        return [
            0 => '0 — ახალი',
            1 => '1 — პირველი წერილი გაიგზავნა',
            2 => '2 — Follow-up #1',
            3 => '3 — Follow-up #2',
            4 => '4 — Follow-up #3 / დასრულებული',
        ];
    }

    /** @return array<int, string> */
    public static function categorySuggestions(): array
    {
        return [
            'საწყობი',
            'მაღაზია',
            'კაფე / რესტორანი',
            'ავტოსერვისი',
            'ოფისი',
            'სასტუმრო',
            'საწარმო',
            'კლინიკა / აფთიაქი',
        ];
    }

    /**
     * Selects active leads that are due for their next outreach step:
     * - step 0: initial outreach (immediate)
     * - step 1: Follow-up #1 (>= 2 days after step 0)
     * - step 2: Follow-up #2 (>= 3 days after step 1)
     * - step 3: Follow-up #3 (>= 4 days after step 2)
     */
    public function scopeDueForOutreach(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $reference = ($now ?? now())->toImmutable();

        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->where(function (Builder $due) use ($reference): void {
                $due->where('step', 0)
                    ->orWhere(function (Builder $step1) use ($reference): void {
                        $step1->where('step', 1)
                            ->whereNotNull('last_sent_at')
                            ->where('last_sent_at', '<=', $reference->subDays(2));
                    })
                    ->orWhere(function (Builder $step2) use ($reference): void {
                        $step2->where('step', 2)
                            ->whereNotNull('last_sent_at')
                            ->where('last_sent_at', '<=', $reference->subDays(3));
                    })
                    ->orWhere(function (Builder $step3) use ($reference): void {
                        $step3->where('step', 3)
                            ->whereNotNull('last_sent_at')
                            ->where('last_sent_at', '<=', $reference->subDays(4));
                    });
            });
    }

    public function markReplied(): void
    {
        $this->update([
            'status' => self::STATUS_REPLIED,
        ]);
    }

    public function markBounced(?string $error = null): void
    {
        $this->update([
            'status' => self::STATUS_BOUNCED,
            'last_error' => $error ? mb_substr(trim($error), 0, 1000) : null,
        ]);
    }

    public function advanceAfterSend(?CarbonInterface $sentAt = null): void
    {
        $nextStep = min(self::MAX_STEP, ((int) $this->step) + 1);

        $this->update([
            'step' => $nextStep,
            'status' => $nextStep >= self::MAX_STEP || $this->hasDraftMessage()
                ? self::STATUS_COMPLETED
                : self::STATUS_ACTIVE,
            'last_sent_at' => $sentAt ?? now(),
            'last_error' => null,
        ]);
    }

    public function hasDraftMessage(): bool
    {
        return filled($this->draft_subject) && filled($this->draft_body);
    }
}

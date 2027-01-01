<?php

namespace App\Console\Commands;

use App\Mail\B2bOutreachMail;
use App\Models\B2bLead;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SendB2bOutreachCommand extends Command
{
    protected $signature = 'outreach:send
        {--limit= : მაქსიმალური წერილების რაოდენობა (default: config outreach.daily_limit = 15)}
        {--no-sleep : წერილებს შორის პაუზის გამორთვა (ტესტირებისთვის)}
        {--dry-run : მხოლოდ დაგეგმილი კონტაქტების ჩვენება გაგზავნის გარეშე}';

    protected $description = 'აგზავნის B2B outreach და ავტომატურ Follow-up წერილებს აქტიურ ლიდებზე';

    public function handle(): int
    {
        if (! (bool) config('outreach.enabled', true) && ! (bool) $this->option('dry-run')) {
            $this->warn('B2B outreach გამორთულია (OUTREACH_ENABLED=false).');

            return self::SUCCESS;
        }

        $limitOption = $this->option('limit');
        $limit = $limitOption !== null && $limitOption !== ''
            ? max(1, (int) $limitOption)
            : max(1, (int) config('outreach.daily_limit', 15));

        $leads = B2bLead::query()
            ->dueForOutreach()
            ->orderBy('step')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($leads->isEmpty()) {
            $this->info('გასაგზავნი B2B ლიდები ამ ეტაპზე არ არის.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('dry-run')) {
            $this->table(
                ['ID', 'კომპანია', 'ელფოსტა', 'სფერო', 'მიმდინარე ეტაპი', 'ბოლო გაგზავნა'],
                $leads->map(fn (B2bLead $lead): array => [
                    $lead->getKey(),
                    $lead->company_name,
                    $lead->email,
                    $lead->category ?? '—',
                    B2bLead::stepLabels()[$lead->step] ?? (string) $lead->step,
                    $lead->last_sent_at?->timezone('Asia/Tbilisi')->format('Y-m-d H:i') ?? '—',
                ])->all(),
            );
            $this->info("Dry-run: ნაპოვნია {$leads->count()} გასაგზავნი ლიდი (ლიმიტი: {$limit}).");

            return self::SUCCESS;
        }

        $minDelay = max(0, (int) config('outreach.delay_min_seconds', 45));
        $maxDelay = max($minDelay, (int) config('outreach.delay_max_seconds', 90));
        $shouldSleep = ! (bool) $this->option('no-sleep') && ! app()->runningUnitTests() && $maxDelay > 0;

        $sent = 0;
        $completed = 0;
        $bounced = 0;
        $total = $leads->count();

        foreach ($leads as $index => $lead) {
            $lock = Cache::lock('outreach:lead:'.$lead->getKey(), 300);
            if (! $lock->get()) {
                continue;
            }

            try {
                // Earlier recipients may have taken minutes. Never send an obsolete draft.
                $lead = $this->currentRecipient($lead);
                if (! $lead) {
                    continue;
                }

                $failure = $this->deliver($lead);
                // No database transaction spans the mail transport.
                $lead->getConnection()->transaction(function () use ($lead, $failure, &$completed): void {
                    $current = $this->currentRecipient($lead, lock: true);
                    if (! $current) {
                        return;
                    }

                    if ($failure) {
                        $current->markBounced($failure->getMessage());

                        return;
                    }

                    $current->advanceAfterSend();
                    if ($current->status === B2bLead::STATUS_COMPLETED) {
                        $completed++;
                    }
                });

                if ($failure) {
                    $bounced++;
                    Log::warning('B2B outreach delivery failed', [
                        'b2b_lead_id' => $lead->getKey(),
                        'step' => $lead->step,
                        'exception_type' => $failure::class,
                    ]);
                    $this->error("✗ გაგზავნა ვერ მოხერხდა [ID {$lead->getKey()}]");
                } else {
                    $sent++;
                    $this->line("✓ გაიგზავნა [ID {$lead->getKey()}, step {$lead->step}]");
                }
            } finally {
                $lock->release();
            }

            $hasMore = ($index + 1) < $total;
            if ($hasMore && $shouldSleep) {
                $delay = random_int($minDelay, $maxDelay);
                $this->line("  პაუზა {$delay} წმ...");
                sleep($delay);
            }
        }

        $this->info("დასრულდა: გაიგზავნა {$sent}, დასრულებული ციკლი {$completed}, Bounced {$bounced}.");

        return self::SUCCESS;
    }

    private function currentRecipient(B2bLead $lead, bool $lock = false): ?B2bLead
    {
        $query = B2bLead::query()->dueForOutreach()->whereKey($lead->getKey());
        $current = ($lock ? $query->lockForUpdate() : $query)->first();

        return $current?->getRawOriginal() === $lead->getRawOriginal() ? $current : null;
    }

    private function deliver(B2bLead $lead): ?Throwable
    {
        $mailerName = config('outreach.mailer');
        try {
            $pendingMail = is_string($mailerName) && $mailerName !== ''
                ? Mail::mailer($mailerName)->to($lead->email)
                : Mail::to($lead->email);
            $pendingMail->send(new B2bOutreachMail($lead, (int) $lead->step));

            return null;
        } catch (Throwable $exception) {
            return $exception;
        }
    }
}

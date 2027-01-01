<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EstimateCreditNote extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        static::saving(function (self $entry): void {
            if (! $entry->exists || ($entry->getAttributes()['amount'] ?? null) !== $entry->getRawOriginal('amount')) {
                // Validate the raw input before the decimal cast rounds fractional tetri.
                validator($entry->getAttributes(), ['amount' => Estimate::LEDGER_AMOUNT_RULES])->validate();
            }
        });

        static::saving(function (EstimateCreditNote $creditNote): void {
            $creditNote->status = $creditNote->status ?: 'issued';

            if ($creditNote->status !== 'issued') {
                return;
            }

            $estimate = $creditNote->estimate()->firstOrFail();
            $otherCredits = $estimate->creditNotes()
                ->where('status', 'issued')
                ->when($creditNote->exists, fn ($query) => $query->whereKeyNot($creditNote->getKey()))
                ->sum('amount');
            $available = round(max(0, (float) $estimate->final_total - $estimate->paidAmount() - (float) $otherCredits), 2);

            if (round((float) $creditNote->amount, 2) > $available) {
                throw ValidationException::withMessages([
                    'amount' => 'კრედიტ-ნოტის თანხა დარჩენილ დასაკრედიტებელ თანხას აღემატება.',
                ]);
            }
        });

        static::creating(function (EstimateCreditNote $creditNote): void {
            if (blank($creditNote->credit_note_number)) {
                $creditNote->credit_note_number = sprintf(
                    'CN-%s-%s',
                    now()->format('YmdHis'),
                    Str::upper(Str::random(4)),
                );
            }
        });

        static::saved(fn (EstimateCreditNote $creditNote) => $creditNote->estimate?->syncPaymentStatus());
        static::deleted(fn (EstimateCreditNote $creditNote) => $creditNote->estimate?->syncPaymentStatus());
    }
}

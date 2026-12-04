<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Estimate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'camera_megapixels' => 'decimal:2',
            'camera_unit_cost' => 'decimal:2',
            'recorder_unit_cost' => 'decimal:2',
            'cable_meters' => 'decimal:2',
            'cable_unit_cost' => 'decimal:2',
            'trunking_meters' => 'decimal:2',
            'trunking_unit_cost' => 'decimal:2',
            'installation_cost' => 'decimal:2',
            'hdd_cost_per_tb' => 'decimal:2',
            'poe_switch_unit_cost' => 'decimal:2',
            'connector_unit_cost' => 'decimal:2',
            'markup_rate' => 'decimal:4',
            'discount_percentage' => 'decimal:2',
            'vat_included' => 'boolean',
            'vat_rate' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'due_date' => 'date',
            'required_storage_tb' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'markup_total' => 'decimal:2',
            'final_total' => 'decimal:2',
            'profit_total' => 'decimal:2',
            'manual_items' => 'array',
            'configuration' => 'array',
            'component_overrides' => 'array',
            'pricing_complete' => 'boolean',
            'calculation' => 'array',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function contactLead(): BelongsTo
    {
        return $this->belongsTo(ContactLead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EstimatePayment::class)->orderByDesc('paid_at');
    }

    public function emailDeliveries(): HasMany
    {
        return $this->hasMany(EstimateEmailDelivery::class)->latest();
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(EstimateCreditNote::class)->orderByDesc('issued_at');
    }

    public function paidAmount(): float
    {
        if ($this->relationLoaded('payments')) {
            return round((float) $this->payments->sum('amount'), 2);
        }

        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return round((float) ($this->attributes['payments_sum_amount'] ?? 0), 2);
        }

        return round((float) $this->payments()->sum('amount'), 2);
    }

    public function balanceDue(): float
    {
        return round(max(0, (float) $this->final_total - $this->paidAmount() - $this->creditedAmount()), 2);
    }

    public function creditedAmount(): float
    {
        if (array_key_exists('issued_credit_notes_sum_amount', $this->attributes)) {
            return round((float) ($this->attributes['issued_credit_notes_sum_amount'] ?? 0), 2);
        }

        if ($this->relationLoaded('creditNotes')) {
            return round((float) $this->creditNotes->where('status', 'issued')->sum('amount'), 2);
        }

        return round((float) $this->creditNotes()->where('status', 'issued')->sum('amount'), 2);
    }

    public function syncPaymentStatus(): void
    {
        if ($this->payment_status === 'cancelled') {
            return;
        }

        $paid = $this->paidAmount();
        $credited = $this->creditedAmount();
        $total = round(max(0, (float) $this->final_total), 2);
        $status = match (true) {
            $total > 0 && $paid + $credited >= $total && $paid <= 0 => 'credited',
            $total > 0 && $paid + $credited >= $total => 'paid',
            $paid > 0 => 'partial',
            $this->due_date?->lt(today()) => 'overdue',
            default => 'unpaid',
        };

        // Payment events may hold an older in-memory Estimate instance while a
        // different payment has already changed the persisted status. A direct
        // query avoids Eloquent skipping the write because that stale instance
        // already happens to contain the newly calculated value.
        static::query()->whereKey($this->getKey())->update(['payment_status' => $status]);
        $this->setAttribute('payment_status', $status);
        $this->syncOriginalAttribute('payment_status');
    }

    public function cancelWithCreditNote(string $reason, ?int $createdBy = null): ?EstimateCreditNote
    {
        return DB::transaction(function () use ($reason, $createdBy): ?EstimateCreditNote {
            $this->refresh();
            $balance = $this->balanceDue();
            $creditNote = $balance > 0 ? $this->creditNotes()->create([
                'amount' => $balance,
                'status' => 'issued',
                'reason' => $reason,
                'issued_at' => now(),
                'created_by' => $createdBy,
            ]) : null;

            $this->update(['payment_status' => 'cancelled']);

            return $creditNote;
        });
    }

    protected static function booted(): void
    {
        static::creating(function (Estimate $estimate): void {
            if (filled($estimate->estimate_number)) {
                return;
            }

            $estimate->estimate_number = sprintf(
                'EST-%s-%s',
                now()->format('YmdHis'),
                Str::upper(Str::random(4)),
            );
        });

        static::updated(function (Estimate $estimate): void {
            if ($estimate->wasChanged(['final_total', 'due_date'])) {
                $estimate->syncPaymentStatus();
            }
        });
    }
}

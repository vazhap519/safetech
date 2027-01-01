<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Estimate extends Model
{
    public const TBC_BANK = 'ს.ს. „თიბისი ბანკი“';

    public const TBC_SWIFT = 'TBCBGE22';

    public const LEDGER_AMOUNT_RULES = ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'];

    public static function issuerAccount(): ?string
    {
        $iban = strtoupper(str_replace(' ', '', trim((string) config('invoices.iban'))));
        if (blank(config('invoices.issuer')) || ! preg_match('/^GE[0-9]{2}TB[0-9]{16}$/D', $iban)) {
            return null;
        }

        // ISO 13616 rearrangement for GE / TB, evaluated digit by digit.
        $remainder = 0;
        foreach (str_split(substr($iban, 6).'16142911'.substr($iban, 2, 2)) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder === 1 ? $iban : null;
    }

    public function usesIssuerAccount(): bool
    {
        return $this->bank_name === self::TBC_BANK && filled($this->bank_account)
            && $this->bank_account === self::issuerAccount();
    }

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

    public const RETAIL_WARNING = 'შეამოწმეთ სავიტრინო ფასი. დაუდასტურებელი ფასით შეთავაზების გაცემა შეჩერებულია.';

    public function hasInvalidInvoice(): bool
    {
        $tax = (float) $this->vat_amount;
        $base = round((float) $this->final_total - $tax, 2);
        $rate = (float) $this->vat_rate;
        $expectedTax = $this->vat_included ? round($base * $rate / 100, 2) : 0.0;

        return $rate < 0 || $rate > 100 || $tax !== $expectedTax
            || self::hasUnverifiedPrices($this->calculation ?? [], $base);
    }

    public static function hasUnverifiedPrices(array $calculation, ?float $expectedTotal = null): bool
    {
        $lines = $calculation['line_items'] ?? null;
        if (! is_array($lines) || ! array_is_list($lines) || $lines === []) {
            return true;
        }

        if ($expectedTotal !== null && (! is_finite($expectedTotal) || $expectedTotal < 0 || $expectedTotal * 100 >= PHP_INT_MAX)) {
            return true;
        }

        $totalCents = 0;
        foreach ($lines as $line) {
            if (! is_array($line) || ! is_numeric($line['sell_unit'] ?? null) || ! is_numeric($line['sell_total'] ?? null)) {
                return true;
            }

            // Legacy imports used cost_unit. A second key must not hide a cost.
            $cost = 0.0;
            foreach (['unit_cost', 'cost_unit', 'purchase_price'] as $key) {
                if (isset($line[$key])) {
                    if (! is_numeric($line[$key]) || ! is_finite((float) $line[$key])) {
                        return true;
                    }
                    $cost = max($cost, round((float) $line[$key], 2));
                }
            }
            $sale = round((float) $line['sell_unit'], 2);
            $total = round((float) $line['sell_total'], 2);
            if (! is_numeric($line['quantity'] ?? null)) {
                return true;
            }

            $quantity = (float) $line['quantity'];
            // A customer's PDF shows at most two decimal places for quantity.
            $printedQuantity = round($quantity, 2);
            if (! is_finite($quantity) || ! is_finite($sale) || ! is_finite($total)
                || $printedQuantity <= 0 || $total !== round($quantity * $sale, 2)
                || $total !== round($printedQuantity * $sale, 2)) {
                return true;
            }

            $cents = round($total * 100);
            if (abs($cents) >= PHP_INT_MAX || abs($totalCents + $cents) >= PHP_INT_MAX) {
                return true;
            }
            $totalCents += (int) $cents;

            if (($line['key'] ?? '') === 'discount' && $sale < 0 && $cost <= 0) {
                continue;
            }

            if ($sale <= 0 || $total <= 0) {
                return true;
            }

            if (array_key_exists('retail_price', $line)) {
                if (! is_numeric($line['retail_price']) || ! is_finite((float) $line['retail_price']) || $sale !== round((float) $line['retail_price'], 2)) {
                    return true;
                }
            } elseif ($cost > 0 && $sale <= $cost) {
                // Older documents have no retail snapshot. Do not infer a price from cost.
                return true;
            }
        }

        return $totalCents < 0 || ($expectedTotal !== null && $totalCents !== (int) round($expectedTotal * 100));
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

        // Event handlers may retain an older model with cached relations or sums.
        $current = static::query()
            ->withSum('payments', 'amount')
            ->withSum(['creditNotes as issued_credit_notes_sum_amount' => fn ($query) => $query->where('status', 'issued')], 'amount')
            ->find($this->getKey());

        if (! $current || $current->payment_status === 'cancelled') {
            return;
        }

        // Compare in tetri so that a settled decimal balance cannot appear partial.
        $paid = (int) round($current->paidAmount() * 100);
        $credited = (int) round($current->creditedAmount() * 100);
        $total = (int) round(max(0, (float) $current->final_total) * 100);
        $status = match (true) {
            $total > 0 && $paid + $credited >= $total && $paid <= 0 => 'credited',
            $total > 0 && $paid + $credited >= $total => 'paid',
            $paid > 0 => 'partial',
            $current->due_date?->lt(today()) => 'overdue',
            default => 'unpaid',
        };

        // A cancellation committed between the read and write must win.
        $updated = static::query()->whereKey($this->getKey())
            ->where('payment_status', '!=', 'cancelled')
            ->update(['payment_status' => $status]);

        if (! $updated && $this->newQuery()->whereKey($this->getKey())->value('payment_status') !== $status) {
            return;
        }

        $this->setAttribute('payment_status', $status);
        $this->syncOriginalAttribute('payment_status');
    }

    public function cancelWithCreditNote(string $reason, ?int $createdBy = null): ?EstimateCreditNote
    {
        return DB::transaction(function () use ($reason, $createdBy): ?EstimateCreditNote {
            $current = static::query()->lockForUpdate()->findOrFail($this->getKey());
            if ($current->payment_status === 'cancelled') {
                return null;
            }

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

    public function invoiceRevision(): string
    {
        // Payments can change without changing the invoice status or timestamp.
        $attributes = $this->getRawOriginal();
        ksort($attributes);

        return hash('sha256', serialize([
            $attributes,
            $this->payments()->reorder('id')->get()->map->getRawOriginal()->all(),
            $this->creditNotes()->reorder('id')->get()->map->getRawOriginal()->all(),
        ]));
    }

    public function hasInvoiceHistory(): bool
    {
        return $this->payments()->exists() || $this->creditNotes()->exists() || $this->emailDeliveries()->exists();
    }

    public function delete(): ?bool
    {
        if (! $this->exists) {
            return null;
        }

        return $this->getConnection()->transaction(function (): ?bool {
            // A stale edit form must not cascade-delete newly recorded history.
            $invoice = $this->newQuery()->lockForUpdate()->find($this->getKey());
            if (! $invoice || $invoice->hasInvoiceHistory()) {
                return false;
            }

            return parent::delete();
        });
    }

    protected static function booted(): void
    {
        static::creating(function (Estimate $estimate): void {
            if (blank($estimate->bank_name) && blank($estimate->bank_account) && ($iban = self::issuerAccount())) {
                $estimate->bank_name = self::TBC_BANK;
                $estimate->bank_account = $iban;
            }

            $estimate->due_date ??= ($estimate->created_at ?? now())->copy()->timezone('Asia/Tbilisi')->addDays(7)->toDateString();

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

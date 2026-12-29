<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class Estimate extends Model
{
    public const SUPPLIER = 'ი/მ ვაჟა ფანქველაშვილი';

    public const BANK = 'ს.ს. „თიბისი ბანკი“';

    public const SWIFT = 'TBCBGE22';

    public static function approvedAccount(string $iban): bool
    {
        return hash_equals('7ce6e4be3617e163257a474193b8e2dc8397c02e529241948b889a3e12ff2ca1', hash('sha256', $iban));
    }

    public static function storeAccount(string $iban): void
    {
        abort_unless(self::approvedAccount($iban), 422);
        $path = storage_path('app/private/invoices/beneficiary.enc');
        File::ensureDirectoryExists(dirname($path), 0700);
        File::replace($path, Crypt::encryptString($iban), 0600);
    }

    public static function defaultAccount(): ?string
    {
        $path = storage_path('app/private/invoices/beneficiary.enc');
        if (! is_file($path)) {
            return null;
        }

        $iban = Crypt::decryptString(File::get($path));
        abort_unless(self::approvedAccount($iban), 422);

        return $iban;
    }

    public function usesSupplierAccount(): bool
    {
        return self::approvedAccount((string) $this->bank_account) && $this->bank_name === self::BANK;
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

        $totalCents = 0;
        foreach ($lines as $line) {
            if (! is_array($line) || ! is_numeric($line['sell_unit'] ?? null) || ! is_numeric($line['sell_total'] ?? null)) {
                return true;
            }

            $cost = round((float) ($line['unit_cost'] ?? 0), 2);
            $sale = round((float) $line['sell_unit'], 2);
            $total = round((float) $line['sell_total'], 2);
            if (! is_numeric($line['quantity'] ?? null)) {
                return true;
            }

            $totalCents += (int) round($total * 100);
            $quantity = (float) $line['quantity'];
            if ($quantity <= 0 || $total !== round($quantity * $sale, 2)) {
                return true;
            }

            if (($line['key'] ?? '') === 'discount' && $sale < 0 && $cost <= 0) {
                continue;
            }

            if ($sale <= 0 || $total <= 0) {
                return true;
            }

            if (array_key_exists('retail_price', $line)) {
                if (! is_numeric($line['retail_price']) || $sale !== round((float) $line['retail_price'], 2)) {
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
            if (blank($estimate->bank_name) && blank($estimate->bank_account) && ($iban = self::defaultAccount())) {
                $estimate->bank_name = self::BANK;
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

<?php

namespace App\Models\Concerns;

use App\Models\Estimate;
use Illuminate\Validation\ValidationException;

trait UpdatesInvoiceLedger
{
    public function save(array $options = []): bool
    {
        return $this->getConnection()->transaction(function () use ($options): bool {
            $this->lockInvoices();

            return parent::save($options);
        });
    }

    public function delete(): ?bool
    {
        if (! $this->exists) {
            return null;
        }

        return $this->getConnection()->transaction(function (): ?bool {
            $this->lockInvoices();

            return parent::delete();
        });
    }

    private function lockInvoices(): void
    {
        // Serialize balance validation and status updates with invoice cancellation.
        // Opposite transfers must acquire the same locks in the same order.
        $ids = array_filter([$this->getRawOriginal('estimate_id'), $this->estimate_id]);
        Estimate::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id']);

        if ($this->exists && ! $this->newQuery()->whereKey($this->getKey())
            ->where('estimate_id', $this->getRawOriginal('estimate_id'))->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages(['estimate_id' => 'ჩანაწერი შეიცვალა. განაახლეთ გვერდი.']);
        }
    }

    protected static function bootUpdatesInvoiceLedger(): void
    {
        static::saved(function (self $entry): void {
            if ($entry->isDirty('estimate_id')) {
                Estimate::find($entry->getRawOriginal('estimate_id'))?->syncPaymentStatus();
                $entry->unsetRelation('estimate');
            }
            $entry->estimate?->syncPaymentStatus();
        });

        static::deleted(fn (self $entry) => Estimate::find($entry->getRawOriginal('estimate_id'))?->syncPaymentStatus());
    }
}

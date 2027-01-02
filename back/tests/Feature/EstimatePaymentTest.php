<?php

namespace Tests\Feature;

use App\Models\Estimate;
use App\Models\EstimatePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EstimatePaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_moving_a_ledger_entry_refreshes_both_invoice_statuses(): void
    {
        foreach (['payments' => 'paid', 'creditNotes' => 'credited'] as $relation => $status) {
            $first = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
            $second = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
            $data = $relation === 'payments'
                ? ['paid_at' => now(), 'method' => 'cash']
                : ['issued_at' => now(), 'reason' => 'Synthetic correction'];
            $entry = $first->{$relation}()->create(['amount' => 100, ...$data]);
            $stale = $entry->fresh();
            $entry->load('estimate');
            $this->assertSame($status, $first->refresh()->payment_status);
            $entry->update(['estimate_id' => $second->getKey()]);
            $this->assertSame('unpaid', $first->refresh()->payment_status);
            $this->assertSame($status, $second->refresh()->payment_status);
            $this->assertTrue($entry->estimate->is($second));
            try {
                $stale->delete();
                $this->fail('A stale entry deleted a transferred payment or credit');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('estimate_id', $error->errors());
            }
            $this->assertModelExists($entry);
            $entry->delete();
            $this->assertSame('unpaid', $second->refresh()->payment_status);
        }
    }

    public function test_payments_and_credit_notes_require_positive_amounts_in_whole_tetri(): void
    {
        $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        foreach (['payments', 'creditNotes'] as $relation) {
            foreach (['0.015', '0', '-0.01', '10000000000', '1e999'] as $amount) {
                try {
                    $invoice->{$relation}()->create(['amount' => $amount] + ($relation === 'payments'
                        ? ['paid_at' => now(), 'method' => 'cash']
                        : ['reason' => 'QA', 'issued_at' => now()]));
                    $this->fail("Invalid amount saved to {$relation}");
                } catch (ValidationException $error) {
                    $this->assertArrayHasKey('amount', $error->errors());
                }
            }
            $this->assertFalse($invoice->{$relation}()->exists());
        }
        $payment = $invoice->payments()->create(['amount' => '0.01', 'paid_at' => now(), 'method' => 'cash']);
        try {
            $payment->update(['amount' => '0.011']);
            $this->fail('Invalid payment edit accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('amount', $error->errors());
        }
        $this->assertSame(99.99, $invoice->refresh()->balanceDue());
    }

    public function test_payment_ledger_keeps_status_paid_total_and_balance_in_sync(): void
    {
        $estimate = Estimate::query()->create([
            'project_type' => 'service',
            'final_total' => 1000,
            'payment_status' => 'unpaid',
        ]);

        $first = EstimatePayment::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 250,
            'paid_at' => now(),
            'method' => 'bank_transfer',
        ]);

        $this->assertSame('partial', $estimate->refresh()->payment_status);
        $this->assertSame(250.0, $estimate->paidAmount());
        $this->assertSame(750.0, $estimate->balanceDue());

        EstimatePayment::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 750,
            'paid_at' => now()->addMinute(),
            'method' => 'cash',
        ]);

        $this->assertSame('paid', $estimate->refresh()->payment_status);
        $this->assertSame(0.0, $estimate->balanceDue());

        $first->delete();
        $this->assertSame('partial', $estimate->refresh()->payment_status);
        $this->assertSame(250.0, $estimate->balanceDue());

        $estimate->update(['final_total' => 700]);
        $this->assertSame('paid', $estimate->refresh()->payment_status);
        $this->assertSame(0.0, $estimate->balanceDue());
    }
}

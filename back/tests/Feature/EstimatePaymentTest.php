<?php

namespace Tests\Feature;

use App\Models\Estimate;
use App\Models\EstimatePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimatePaymentTest extends TestCase
{
    use RefreshDatabase;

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

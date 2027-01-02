<?php

namespace Tests\Feature;

use App\Filament\Resources\EstimateResource\Pages\EditEstimate;
use App\Filament\Resources\EstimateResource\Pages\ListEstimates;
use App\Models\Estimate;
use App\Models\EstimateCreditNote;
use App\Models\EstimatePayment;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class EstimateCreditNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_delete_actions_preserve_paid_invoices_in_a_mixed_selection(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $owner->email]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $draft = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        $paid = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        $payment = $paid->payments()->create(['amount' => 100, 'method' => 'bank_transfer', 'paid_at' => now()]);
        Livewire::test(EditEstimate::class, ['record' => $paid->getRouteKey()])
            ->assertActionHidden('delete');
        Livewire::test(ListEstimates::class)
            ->callTableBulkAction('delete', [$draft, $paid]);
        $this->assertModelMissing($draft);
        $this->assertModelExists($paid);
        $this->assertModelExists($payment);
    }

    public function test_invoice_deletion_preserves_payment_credit_and_delivery_history(): void
    {
        $draft = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        $this->assertTrue($draft->delete());

        foreach (['payments', 'creditNotes', 'emailDeliveries'] as $relation) {
            $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
            $invoice->load($relation);
            $entry = match ($relation) {
                'payments' => $invoice->payments()->create(['amount' => 10, 'method' => 'bank_transfer', 'paid_at' => now()]),
                'creditNotes' => $invoice->creditNotes()->create(['amount' => 10, 'status' => 'issued', 'reason' => 'QA', 'issued_at' => now()]),
                'emailDeliveries' => $invoice->emailDeliveries()->create(['recipient_email' => 'qa@example.test', 'status' => 'sent']),
            };

            $this->assertFalse($invoice->delete(), $relation);
            $this->assertModelExists($invoice);
            $this->assertModelExists($entry);
        }
    }

    public function test_tetri_settlement_and_void_match_the_balance(): void
    {
        $estimate = Estimate::query()->create(['project_type' => 'service', 'final_total' => '0.80']);
        $estimate->payments()->create(['amount' => '0.10', 'method' => 'bank_transfer', 'paid_at' => now()]);
        $note = $estimate->creditNotes()->create([
            'amount' => '0.70',
            'status' => 'issued',
            'reason' => 'Adjustment',
            'issued_at' => now(),
        ]);

        $this->assertSame(0.0, $estimate->refresh()->balanceDue());
        $this->assertSame('paid', $estimate->payment_status);

        $note->update(['status' => 'void', 'voided_at' => now()]);
        $this->assertSame(0.7, $estimate->refresh()->balanceDue());
        $this->assertSame('partial', $estimate->payment_status);
    }

    public function test_stale_payment_relations_cannot_reopen_a_settled_invoice(): void
    {
        $estimate = Estimate::query()->create(['project_type' => 'service', 'final_total' => 12]);
        $estimate->load(['payments', 'creditNotes']);
        $estimate->payments()->create(['amount' => 12, 'method' => 'bank_transfer', 'paid_at' => now()]);
        $estimate->syncPaymentStatus();

        $this->assertSame('paid', $estimate->fresh()->payment_status);
    }

    public function test_stale_payment_event_preserves_persisted_cancellation(): void
    {
        $estimate = Estimate::query()->create(['project_type' => 'service', 'final_total' => 12]);
        $estimate->fresh()->cancelWithCreditNote('Cancelled');
        $estimate->syncPaymentStatus();

        $this->assertSame('cancelled', $estimate->fresh()->payment_status);
    }

    public function test_issued_credit_notes_reduce_balance_and_update_status(): void
    {
        $estimate = Estimate::query()->create([
            'project_type' => 'service',
            'client_name' => 'Credit Client',
            'final_total' => 1000,
            'payment_status' => 'unpaid',
        ]);
        EstimatePayment::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 200,
            'paid_at' => now(),
            'method' => 'bank_transfer',
        ]);
        $creditNote = EstimateCreditNote::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 300,
            'status' => 'issued',
            'reason' => 'Scope reduction',
            'issued_at' => now(),
        ]);

        $estimate->refresh();
        $this->assertSame(200.0, $estimate->paidAmount());
        $this->assertSame(300.0, $estimate->creditedAmount());
        $this->assertSame(500.0, $estimate->balanceDue());
        $this->assertSame('partial', $estimate->payment_status);

        $creditNote->update(['amount' => 800]);
        $estimate->refresh();
        $this->assertSame(0.0, $estimate->balanceDue());
        $this->assertSame('paid', $estimate->payment_status);
    }

    public function test_void_credit_note_does_not_reduce_balance(): void
    {
        $estimate = Estimate::query()->create([
            'project_type' => 'service',
            'final_total' => 400,
            'payment_status' => 'unpaid',
        ]);
        EstimateCreditNote::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 400,
            'status' => 'void',
            'reason' => 'Entered by mistake',
            'issued_at' => now(),
            'voided_at' => now(),
        ]);

        $estimate->refresh();
        $this->assertSame(0.0, $estimate->creditedAmount());
        $this->assertSame(400.0, $estimate->balanceDue());
        $this->assertSame('unpaid', $estimate->payment_status);
    }

    public function test_credit_note_cannot_exceed_unsettled_invoice_amount(): void
    {
        $estimate = Estimate::query()->create([
            'project_type' => 'service',
            'final_total' => 400,
            'payment_status' => 'unpaid',
        ]);
        EstimatePayment::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 100,
            'paid_at' => now(),
            'method' => 'cash',
        ]);

        $this->expectException(ValidationException::class);
        EstimateCreditNote::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 301,
            'status' => 'issued',
            'reason' => 'Too much credit',
            'issued_at' => now(),
        ]);
    }

    public function test_cancelling_invoice_preserves_payments_and_credits_only_the_balance(): void
    {
        $estimate = Estimate::query()->create([
            'project_type' => 'service',
            'final_total' => 1000,
            'payment_status' => 'unpaid',
        ]);
        EstimatePayment::query()->create([
            'estimate_id' => $estimate->getKey(),
            'amount' => 250,
            'paid_at' => now(),
            'method' => 'bank_transfer',
        ]);

        $creditNote = $estimate->cancelWithCreditNote('Client cancelled the remaining scope');

        $estimate->refresh();
        $this->assertNotNull($creditNote);
        $this->assertSame(750.0, (float) $creditNote->amount);
        $this->assertSame(250.0, $estimate->paidAmount());
        $this->assertSame(750.0, $estimate->creditedAmount());
        $this->assertSame(0.0, $estimate->balanceDue());
        $this->assertSame('cancelled', $estimate->payment_status);
    }

    public function test_repeated_cancellation_does_not_issue_another_credit_after_void(): void
    {
        $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 100]);
        $stale = $invoice->fresh();
        $note = $invoice->cancelWithCreditNote('Synthetic cancellation');
        $this->assertNotNull($note);
        $note->update(['status' => 'void', 'voided_at' => now()]);

        $this->assertNull($stale->cancelWithCreditNote('Repeated cancellation'));
        $this->assertSame(1, $invoice->creditNotes()->count());
        $this->assertSame('cancelled', $invoice->fresh()->payment_status);
    }
}

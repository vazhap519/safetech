<?php

namespace Tests\Feature;

use App\Jobs\SendEstimateInvoiceEmail;
use App\Models\Estimate;
use App\Models\EstimateEmailDelivery;
use App\Models\QuoteCatalogItem;
use App\Support\Estimates\EstimatePdfDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RetailPriceSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_totals_must_reconcile_with_the_displayed_quantity(): void
    {
        $line = ['quantity' => 1.234, 'sell_unit' => 100, 'retail_price' => 100, 'sell_total' => 123.40];
        $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$line]], 123.40));
        $line['quantity'] = 1.23;
        $line['sell_total'] = 123;
        $this->assertFalse(Estimate::hasUnverifiedPrices(['line_items' => [$line]], 123));
    }

    public function test_legacy_dealer_price_aliases_are_blocked_before_pdf_generation(): void
    {
        foreach (['cost_unit', 'purchase_price'] as $key) {
            $line = ['label' => 'Camera', 'quantity' => 1, 'unit_cost' => 0, $key => 85, 'sell_unit' => 85, 'sell_total' => 85];
            $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$line]], 85));
            $line['retail_price'] = $line['sell_unit'] = $line['sell_total'] = 100;
            $this->assertFalse(Estimate::hasUnverifiedPrices(['line_items' => [$line]], 100));
        }
    }

    public function test_no_dealer_fallback_including_after_currency_conversion_and_rounding(): void
    {
        $item = new QuoteCatalogItem(['purchase_price' => 85, 'exchange_rate' => 2, 'markup_percentage' => 0]);
        $this->assertSame(0.0, $item->effectiveSalePrice());
        $item->purchase_price = 0.01;
        $item->markup_percentage = 1;
        $this->assertSame(0.0, $item->effectiveSalePrice());
        $item->sale_price = 200;
        $this->assertSame(200.0, $item->effectiveSalePrice());
    }

    public function test_only_verified_sale_lines_can_reach_a_customer(): void
    {
        $line = ['quantity' => 2, 'unit_cost' => 85, 'sell_unit' => 85, 'sell_total' => 170];
        $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$line]]));
        $line['retail_price'] = 100;
        $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$line]]));
        $line['sell_unit'] = 100;
        $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$line]]));
        $line['sell_total'] = 200;
        $this->assertFalse(Estimate::hasUnverifiedPrices(['line_items' => [$line]]));
        $line['unit_cost'] = 100;
        $this->assertFalse(Estimate::hasUnverifiedPrices(['line_items' => [$line]]));
        $line['sell_unit'] = 0;
        $line['sell_total'] = 0;
        $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => [$line]]));
    }

    public function test_document_total_must_match_retail_lines_after_discount(): void
    {
        $this->assertTrue(Estimate::hasUnverifiedPrices([], 85));
        $this->assertTrue(Estimate::hasUnverifiedPrices(['line_items' => []], 85));
        $calculation = ['line_items' => [
            ['quantity' => 2, 'unit_cost' => 85, 'retail_price' => 100, 'sell_unit' => 100, 'sell_total' => 200],
            ['key' => 'discount', 'quantity' => 1, 'sell_unit' => -10.25, 'sell_total' => -10.25],
        ]];
        $this->assertFalse(Estimate::hasUnverifiedPrices($calculation, 189.75));
        $this->assertTrue(Estimate::hasUnverifiedPrices($calculation, 189.74));

        $estimate = Estimate::query()->create(['final_total' => 170, 'calculation' => $calculation]);
        $this->expectException(HttpException::class);
        app(EstimatePdfDocument::class)->render($estimate);
    }

    public function test_cancelled_invoice_is_not_sent_even_if_queued_before_cancellation(): void
    {
        Mail::fake();
        $estimate = Estimate::query()->create([
            'payment_status' => 'cancelled',
            'final_total' => 100,
            'calculation' => ['line_items' => [[
                'quantity' => 1, 'sell_unit' => 100, 'sell_total' => 100,
            ]]],
        ]);
        $delivery = EstimateEmailDelivery::query()->create([
            'estimate_id' => $estimate->getKey(),
            'recipient_email' => 'test@example.com',
            'status' => 'pending',
        ]);

        try {
            (new SendEstimateInvoiceEmail($delivery->getKey()))->handle(app(EstimatePdfDocument::class));
            $this->fail('Cancelled invoice sent.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        Mail::assertNothingSent();
        $this->assertSame('failed', $delivery->refresh()->status);
    }

    public function test_queued_email_cannot_send_a_cost_only_invoice(): void
    {
        Mail::fake();
        $estimate = Estimate::query()->create([
            'final_total' => 85,
            'calculation' => ['line_items' => [[
                'quantity' => 1, 'unit_cost' => 85, 'sell_unit' => 85, 'sell_total' => 85,
            ]]],
        ]);
        $delivery = EstimateEmailDelivery::query()->create([
            'estimate_id' => $estimate->getKey(),
            'recipient_email' => 'test@example.com',
            'status' => 'pending',
        ]);

        try {
            (new SendEstimateInvoiceEmail($delivery->getKey()))->handle(app(EstimatePdfDocument::class));
            $this->fail('Unverified customer price was accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        Mail::assertNothingSent();
        $this->assertSame('failed', $delivery->refresh()->status);
    }

    public function test_legacy_invoice_omits_private_notes_and_dealer_cost(): void
    {
        $estimate = Estimate::query()->create(['final_total' => 100, 'notes' => 'PRIVATE-DEALER']);
        $html = view('estimates.pdf', [
            'estimate' => $estimate,
            'calculation' => ['line_items' => [[
                'quantity' => 1, 'unit_cost' => 85, 'sell_unit' => 100, 'sell_total' => 100,
            ]]],
            'branding' => [],
            'contact' => [],
        ])->render();

        $this->assertStringNotContainsString('PRIVATE-DEALER', $html);
        $this->assertStringNotContainsString('85.00', $html);
        $this->assertStringContainsString('100.00 GEL', $html);
    }
}

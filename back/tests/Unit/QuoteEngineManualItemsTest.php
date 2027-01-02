<?php

namespace Tests\Unit;

use App\Filament\Pages\QuoteEnginePage;
use App\Models\Estimate;
use ReflectionMethod;
use Tests\TestCase;

class QuoteEngineManualItemsTest extends TestCase
{
    public function test_manual_component_sale_price_is_derived_from_cost_markup_and_quantity(): void
    {
        $page = new QuoteEnginePage;
        $page->manualItems = [[
            'category' => 'equipment',
            'label' => 'IP camera',
            'quantity' => 3,
            'unit' => 'pcs',
            'purchase_price' => 100,
            'markup_percentage' => 25,
        ]];

        $item = $page->normalizedManualItems()[0];

        $this->assertSame(125.0, $item['sale_price']);
        $this->assertSame(300.0, $item['cost_total']);
        $this->assertSame(375.0, $item['sale_total']);
        $this->assertSame([
            'cost' => 300.0,
            'sale' => 375.0,
            'profit' => 75.0,
        ], $page->manualTotals());
    }

    public function test_manual_items_reconcile_financial_subtotal_without_changing_discount_scope(): void
    {
        $page = new QuoteEnginePage;
        $page->manualItems = [[
            'category' => 'equipment',
            'label' => 'Synthetic device',
            'quantity' => 2,
            'unit' => 'pcs',
            'purchase_price' => 40,
            'markup_percentage' => 25,
        ]];

        $quote = [
            'component_subtotal' => 100.0,
            'labor_subtotal' => 0.0,
            'subtotal_before_discount' => 100.0,
            'discount_amount' => 10.0,
            'final_total' => 90.0,
            'known_cost_total' => 60.0,
            'profit_total' => 30.0,
            'gross_margin_percentage' => 33.33,
            'calculation' => ['line_items' => [], 'financial' => ['subtotal_before_discount' => 100.0]],
        ];

        $method = new ReflectionMethod(QuoteEnginePage::class, 'withManualItems');
        $result = $method->invoke($page, $quote);

        $this->assertSame(200.0, $result['subtotal_before_discount']);
        $this->assertSame(200.0, $result['calculation']['financial']['subtotal_before_discount']);
        $this->assertSame(10.0, $result['discount_amount']);
        $this->assertSame(190.0, $result['final_total']);
        $this->assertSame(50.0, $result['profit_total']);
    }

    public function test_foreign_currency_quote_is_not_presented_as_gel(): void
    {
        $page = new class extends QuoteEnginePage
        {
            public function quote(): array
            {
                return [
                    'currency' => 'USD',
                    'final_total' => 100.0,
                    'calculation' => ['line_items' => [[
                        'label' => 'Synthetic device', 'quantity' => 1,
                        'sell_unit' => 100, 'sell_total' => 100,
                    ]]],
                ];
            }
        };

        $this->assertSame(Estimate::RETAIL_WARNING, $page->clientText());
    }
}

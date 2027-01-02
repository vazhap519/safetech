<?php

namespace Tests\Unit;

use App\Support\Estimators\EstimateCalculator;
use Tests\TestCase;

class EstimateCalculatorRoundingTest extends TestCase
{
    public function test_fractional_unit_cost_reconciles_with_displayed_line_and_totals(): void
    {
        $result = (new EstimateCalculator)->calculate([
            'project_type' => 'other',
            'markup_rate' => 0.6,
            'manual_items' => [
                ['label' => 'Synthetic cable', 'quantity' => 100, 'unit_cost' => 1.234],
            ],
        ]);

        $line = $result['calculation']['line_items'][0];

        $this->assertSame(1.23, $line['unit_cost']);
        $this->assertSame(123.0, $line['cost_total']);
        $this->assertSame(1.97, $line['sell_unit']);
        $this->assertSame(197.0, $line['sell_total']);
        $this->assertSame(123.0, $result['cost_total']);
        $this->assertSame(197.0, $result['final_total']);
        $this->assertSame(74.0, $result['profit_total']);
    }
}

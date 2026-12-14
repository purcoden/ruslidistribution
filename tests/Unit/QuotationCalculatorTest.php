<?php

namespace Tests\Unit;

use App\Modules\Quotations\Support\QuotationCalculator;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\Currency;
use PHPUnit\Framework\TestCase;

class QuotationCalculatorTest extends TestCase
{
    public function test_totals_tax_and_margin(): void
    {
        $r = (new QuotationCalculator)->calculate([
            ['qty' => 2, 'unit_price' => 5_000_000, 'unit_cost' => 3_000_000],
            ['qty' => 1.5, 'unit_price' => 1_000_000, 'unit_cost' => 800_000],
        ], 500_000, 11);

        $this->assertSame(11_500_000, $r['subtotal']);
        $this->assertSame(1_210_000, $r['tax']);
        $this->assertSame(12_210_000, $r['total']);
        $this->assertSame(7_200_000, $r['cost']);
        $this->assertSame(34.55, $r['margin_pct']);
    }

    public function test_rounding_is_per_line(): void
    {
        $r = (new QuotationCalculator)->calculate([['qty' => 0.33, 'unit_price' => 1_000]], 0, 0);

        $this->assertSame(330, $r['subtotal']);
        $this->assertSame(330, $r['total']);
    }

    public function test_zero_net_has_zero_margin_and_no_division_error(): void
    {
        $r = (new QuotationCalculator)->calculate([['qty' => 1, 'unit_price' => 1000]], 1000, 11);

        $this->assertSame(0, $r['total']);
        $this->assertSame(0.0, $r['margin_pct']);
    }

    public function test_discount_cannot_exceed_subtotal(): void
    {
        $this->expectException(QuotationRuleException::class);

        (new QuotationCalculator)->calculate([['qty' => 1, 'unit_price' => 1000]], 1001, 0);
    }

    public function test_negative_margin_is_reported(): void
    {
        $r = (new QuotationCalculator)->calculate([['qty' => 1, 'unit_price' => 1000, 'unit_cost' => 1500]], 0, 0);

        $this->assertSame(-50.0, $r['margin_pct']);
    }

    public function test_foreign_lines_are_converted_per_line_with_the_document_rate(): void
    {
        $calc = new QuotationCalculator;
        $items = [
            ['qty' => 4, 'unit_price' => 42000, 'unit_cost' => 39000, 'currency' => 'USD'],    // 4 x USD 420,00
            ['qty' => 4, 'unit_price' => 2_150_000, 'unit_cost' => 2_010_000, 'currency' => null],
            ['qty' => 1, 'unit_price' => 1_500_000, 'unit_cost' => 1_400_000],
        ];

        $r = $calc->calculate($items, 0, 0, Currency::from('IDR'), Currency::from('USD'), 16000);

        $this->assertSame(168000, $r['subtotal_fx']);                 // USD 1.680,00 dalam sen
        $this->assertSame(26_880_000, $r['fx_converted']);            // 1.680 x 16.000
        $this->assertSame(10_100_000, $r['subtotal_native']);
        $this->assertSame(36_980_000, $r['subtotal']);
        $this->assertSame(36_980_000, $r['total']);
        $this->assertSame(round((36_980_000 - (24_960_000 + 8_040_000 + 1_400_000)) / 36_980_000 * 100, 2), $r['margin_pct']);
    }

    public function test_foreign_lines_without_a_matching_currency_or_rate_are_rejected(): void
    {
        $calc = new QuotationCalculator;
        $line = [['qty' => 1, 'unit_price' => 1000, 'currency' => 'USD']];

        foreach ([[null, 0.0], [Currency::from('EUR'), 16000.0], [Currency::from('USD'), 0.0]] as [$fx, $rate]) {
            try {
                $calc->calculate($line, 0, 0, Currency::from('IDR'), $fx, $rate);
                $this->fail('Seharusnya ditolak.');
            } catch (QuotationRuleException) {
                $this->addToAssertionCount(1);
            }
        }

        // Dokumen non-Rupiah tidak boleh memuat baris bermata uang lain.
        $this->expectException(QuotationRuleException::class);
        $calc->calculate([['qty' => 1, 'unit_price' => 1000, 'currency' => 'EUR']], 0, 0, Currency::from('USD'), Currency::from('EUR'), 17000);
    }

    public function test_discount_applies_to_the_combined_subtotal(): void
    {
        $r = (new QuotationCalculator)->calculate([['qty' => 1, 'unit_price' => 10000, 'currency' => 'USD']], 1_000_000, 11, Currency::from('IDR'), Currency::from('USD'), 16000);

        $this->assertSame(1_600_000 - 1_000_000, $r['total'] - $r['tax']);
    }
}

<?php

namespace App\Modules\Quotations\Support;

use App\Support\Currency;

/**
 * Seluruh hitungan uang quotation. Pembulatan per baris, pajak dari nilai setelah diskon.
 *
 * Dokumen berbahasa Rupiah boleh memuat baris dalam satu mata uang asing (mis. USD) dengan kurs per dokumen;
 * baris asing dikonversi ke Rupiah satu per satu sebelum dijumlah. Dokumen non-Rupiah hanya berisi barisnya sendiri.
 */
final class QuotationCalculator
{
    /**
     * @param  list<array{qty: float|int|string, unit_price: int|string, unit_cost?: int|string|null, currency?: ?string}>  $items
     * @param  array<string, float>  $extraRates  kurs mata uang asing tambahan (kode => Rp per unit)
     * @return array{subtotal: int, subtotal_fx: int, subtotal_native: int, fx_converted: int, discount: int, tax: int, total: int, cost: int, margin_pct: float}
     *
     * @throws QuotationRuleException
     */
    public function calculate(array $items, int $discount, float $taxRate, ?Currency $doc = null, ?Currency $fx = null, float $fxRate = 0.0, array $extraRates = []): array
    {
        $doc ??= Currency::base();
        $native = 0;
        $fxMinor = 0;
        $fxConverted = 0;
        $cost = 0;

        foreach ($items as $item) {
            $line = filled($item['currency'] ?? null) ? Currency::from($item['currency']) : $doc;
            $amount = (int) round((float) $item['qty'] * (int) $item['unit_price']);
            $lineCost = (int) round((float) $item['qty'] * (int) ($item['unit_cost'] ?? 0));

            if ($line === $doc) {
                $native += $amount;
                $cost += $lineCost;

                continue;
            }

            $rate = $line === $fx ? $fxRate : (float) ($extraRates[$line->value] ?? 0);

            if (! $doc->isBase() || $rate <= 0) {
                throw new QuotationRuleException('Mata uang baris tidak sesuai dengan mata uang asing dan kurs dokumen.', 'items');
            }

            if ($line === $fx) {
                $fxMinor += $amount;
            }

            $fxConverted += $this->toBase($amount, $line, $rate);
            $cost += $this->toBase($lineCost, $line, $rate);
        }

        $subtotal = $native + $fxConverted;

        if ($discount < 0 || $discount > $subtotal) {
            throw new QuotationRuleException('Diskon tidak boleh melebihi subtotal.', 'discount');
        }

        $net = $subtotal - $discount;
        $tax = (int) round($net * $taxRate / 100);
        $margin = $net > 0 ? round(($net - $cost) / $net * 100, 2) : 0.0;

        return [
            'subtotal' => $subtotal,
            'subtotal_fx' => $fxMinor,
            'subtotal_native' => $native,
            'fx_converted' => $fxConverted,
            'discount' => $discount,
            'tax' => $tax,
            'total' => $net + $tax,
            'cost' => $cost,
            'margin_pct' => $margin,
        ];
    }

    /**
     * Satuan terkecil mata uang asing => Rupiah utuh.
     */
    public function toBase(int $minor, Currency $from, float $rate): int
    {
        return (int) round($minor / (10 ** $from->exponent()) * $rate);
    }
}

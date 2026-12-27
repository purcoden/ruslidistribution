<?php

namespace App\Support\Mail;

use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Lines and totals of an order or invoice as an email shows them. Lines carry their full price; promotions and points
 * are taken off below, so the column adds up to the total.
 */
final class MailTotals
{
    /**
     * @param  Collection<int, SalesOrderLine|InvoiceLine>  $lines
     * @return array{lines: list<array<string, string|null>>, totals: list<array{0: string, 1: string}>}
     */
    public static function for(Company $company, Collection $lines, float $delivery, float $gst, float $total): array
    {
        $incl = (bool) $company->prices_include_gst;
        $amount = fn ($l) => round((float) ($incl ? $l->total : $l->net) + (float) $l->points_discount + (float) $l->deal_discount, 2);
        $deals = round((float) $lines->sum('deal_discount'), 2);
        $points = round((float) $lines->sum('points_discount'), 2);

        $totals = [['Subtotal', Money::format(round($lines->sum($amount), 2))]];
        if ($deals > 0) {
            $totals[] = ['Promotions', '−'.Money::format($deals)];
        }
        if ($points > 0) {
            $totals[] = ['Points', '−'.Money::format($points)];
        }
        if ($delivery > 0) {
            $totals[] = ['Delivery', Money::format($delivery)];
        }
        if ($company->gst_registered && ! $incl) {
            $totals[] = ['GST', Money::format($gst)];
        }
        $totals[] = ['Total', Money::format($total).($company->gst_registered && $incl && $gst > 0 ? ' (includes '.Money::format($gst).' GST)' : '')];

        return ['lines' => $lines->map(fn ($l) => [
            'name' => $l->description, 'sku' => $l->sku, 'deal' => $l->deal_label, 'quantity' => StockLedger::qty($l->quantity).' '.$l->unit_name, 'amount' => Money::format($amount($l)),
        ])->values()->all(), 'totals' => $totals];
    }
}

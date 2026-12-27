<?php

namespace App\Modules\Sales\Support;

use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentAllocation;
use App\Modules\Sales\Models\SalesOrder;

/**
 * Money a customer owes on issued invoices, after credit notes and payments. Payments not yet
 * allocated to an invoice count in the customer's favour.
 */
final class Receivables
{
    public static function owed(CustomerProfile $profile): float
    {
        $invoices = (float) Invoice::query()->where('company_id', $profile->company_id)->where('customer_id', $profile->customer_id)->where('type', 'invoice')
            ->selectRaw('coalesce(sum(total - amount_paid - amount_credited), 0) as owed')->value('owed');

        return max(0.0, round($invoices - self::unallocated($profile), 2));
    }

    public static function overdue(CustomerProfile $profile): float
    {
        $overdue = (float) Invoice::query()->where('company_id', $profile->company_id)->where('customer_id', $profile->customer_id)->open()
            ->whereDate('due_date', '<', today())->selectRaw('coalesce(sum(total - amount_paid - amount_credited), 0) as owed')->value('owed');

        return max(0.0, round($overdue - self::unallocated($profile), 2));
    }

    /**
     * Payments received and not tied to an invoice. Money paid for an order that is still open belongs to that order,
     * so it doesn't count here until the order is finished or cancelled.
     */
    public static function unallocated(CustomerProfile $profile): float
    {
        $paid = (float) Payment::query()->where('company_id', $profile->company_id)->where('customer_id', $profile->customer_id)->sum('amount');
        $allocated = (float) PaymentAllocation::query()->whereHas('payment', fn ($q) => $q->where('company_id', $profile->company_id)->where('customer_id', $profile->customer_id))->sum('amount');

        return round($paid - $allocated - self::heldForOrders($profile), 2);
    }

    /**
     * Payments for open orders that their invoices haven't used yet.
     */
    public static function heldForOrders(CustomerProfile $profile, bool $payFirst = true): float
    {
        return round(Payment::query()->where('company_id', $profile->company_id)->where('customer_id', $profile->customer_id)
            ->whereHas('order', fn ($q) => $q->whereIn('status', SalesOrder::OPEN)->when(! $payFirst, fn ($q) => $q->where('pay_first', false)))
            ->with('allocations')->get()->sum(fn (Payment $p) => $p->unallocated()), 2);
    }
}

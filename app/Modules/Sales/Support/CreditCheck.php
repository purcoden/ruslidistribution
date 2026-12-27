<?php

namespace App\Modules\Sales\Support;

use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Support\Money;

/**
 * Credit position of a customer: what they owe plus what is ordered and not yet delivered,
 * against their limit, and what to do when an order goes over.
 */
final class CreditCheck
{
    /**
     * Open orders not yet delivered, incl. GST. Orders paid before delivery give no credit, so they don't count.
     */
    public static function openOrders(CustomerProfile $profile, ?int $exceptOrderId = null): float
    {
        return round(SalesOrderLine::query()
            ->whereHas('order', fn ($q) => $q->where('company_id', $profile->company_id)->where('customer_id', $profile->customer_id)
                ->whereIn('status', SalesOrder::OPEN)->where('pay_first', false)->when($exceptOrderId, fn ($q) => $q->whereKeyNot($exceptOrderId)))
            ->get()->sum(fn (SalesOrderLine $l) => $l->remainingValue()), 2);
    }

    /**
     * @return array{exposure: float, limit: ?float, remaining: ?float, policy: string}
     */
    public static function position(CustomerProfile $profile, Company $company, ?int $exceptOrderId = null): array
    {
        $exposure = round(max(0, self::openOrders($profile, $exceptOrderId) - Receivables::heldForOrders($profile, payFirst: false)) + Receivables::owed($profile), 2);
        $limit = $profile->credit_limit !== null ? (float) $profile->credit_limit : null;

        return [
            'exposure' => $exposure,
            'limit' => $limit,
            'remaining' => $limit !== null ? round($limit - $exposure, 2) : null,
            'policy' => $profile->credit_policy ?: $company->credit_policy,
            'overdue' => Receivables::overdue($profile),
        ];
    }

    /**
     * What an order of $total needs: reasons to hold it for approval, warnings, or a refusal. An order paid before
     * delivery ($payFirst) isn't held against the credit limit.
     *
     * @return array{approval: list<string>, warnings: list<string>, refuse: ?string}
     */
    public static function evaluate(CustomerProfile $profile, Company $company, float $total, ?int $exceptOrderId = null, bool $payFirst = false): array
    {
        $result = ['approval' => [], 'warnings' => [], 'refuse' => null];

        if ($profile->status === 'blocked') {
            $result['refuse'] = 'This customer is blocked and can’t place new orders.';

            return $result;
        }
        if ($profile->status === 'hold') {
            $result['approval'][] = 'Customer is on hold';
        }

        $position = self::position($profile, $company, $exceptOrderId);
        $problems = [];

        if (! $payFirst && $position['limit'] !== null && $position['exposure'] + $total > $position['limit'] + 0.004) {
            $over = round($position['exposure'] + $total - $position['limit'], 2);
            $problems[] = 'Over the credit limit by '.Money::format($over);
        }
        if ($position['overdue'] > 0) {
            $problems[] = 'Has overdue invoices of '.Money::format($position['overdue']);
        }

        foreach ($problems as $problem) {
            match ($position['policy']) {
                'block' => $result['refuse'] ??= $problem.'. The order can’t be saved until the customer pays.',
                'warn' => $result['warnings'][] = $problem,
                default => $result['approval'][] = $problem,
            };
        }

        return $result;
    }
}

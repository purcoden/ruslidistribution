<?php

namespace App\Modules\Sales\Support\Gateways;

use App\Modules\Sales\Models\OnlinePayment;

/**
 * What the app needs from a payment provider. The provider is the only one believed about money: nothing the
 * customer's browser sends counts.
 */
interface Gateway
{
    /**
     * Sets up the attempt at the provider and fills in where to pay it.
     *
     * @param  array{title: string, note: string, return: string, brand: string, email?: ?string}  $about
     */
    public function open(OnlinePayment $payment, array $about): void;

    /** Asks where the attempt stands. */
    public function check(OnlinePayment $payment): GatewayStatus;

    /** Makes sure the attempt can't be paid any more. */
    public function close(OnlinePayment $payment): void;

    /** Sends money back to the card or PayPal account. The same key never refunds twice. */
    public function refund(OnlinePayment $payment, float $amount, string $key, string $reason): void;
}

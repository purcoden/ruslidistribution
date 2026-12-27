<?php

namespace App\Modules\Sales\Support\Gateways;

final readonly class GatewayStatus
{
    /** @param  'pending'|'paid'|'cancelled'  $state */
    private function __construct(public string $state, public ?string $paymentId = null, public float $amount = 0, public ?string $detail = null) {}

    public static function pending(): self
    {
        return new self('pending');
    }

    public static function cancelled(): self
    {
        return new self('cancelled');
    }

    public static function paid(string $paymentId, float $amount, ?string $detail = null): self
    {
        return new self('paid', $paymentId, $amount, $detail);
    }
}

<?php

namespace App\Modules\Sales\Support\Gateways;

use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\PaymentGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cards through Square: its own checkout page for the web and the QR code at the counter, and the Square Terminal.
 * Card numbers never reach this app.
 */
final class Square implements Gateway
{
    private const VERSION = '2026-12-16';

    /** How card brands come back from Square. */
    private const BRANDS = ['VISA' => 'Visa', 'MASTERCARD' => 'Mastercard', 'AMERICAN_EXPRESS' => 'Amex', 'EFTPOS' => 'eftpos'];

    public function __construct(private readonly string $token, private readonly bool $sandbox, private readonly ?PaymentGateway $account = null) {}

    public static function for(PaymentGateway $account): self
    {
        return new self($account->credential('access_token'), $account->sandbox, $account);
    }

    public function open(OnlinePayment $payment, array $about): void
    {
        $money = ['amount' => $payment->cents(), 'currency' => 'AUD'];

        if ($payment->kind === 'terminal') {
            $checkout = $this->call('post', 'terminals/checkouts', [
                'idempotency_key' => $payment->token,
                'checkout' => [
                    'amount_money' => $money, 'reference_id' => $payment->token, 'note' => $about['note'],
                    'device_options' => ['device_id' => (string) $this->account->terminalDevice()],
                ],
            ])['checkout'] ?? [];
            $payment->provider_ref = $checkout['id'] ?? throw new GatewayException('Square didn’t start the payment. Try again.');

            return;
        }

        $link = $this->call('post', 'online-checkout/payment-links', [
            'idempotency_key' => $payment->token,
            'quick_pay' => ['name' => $about['title'], 'price_money' => $money, 'location_id' => (string) $this->account->setting('location_id')],
            'checkout_options' => [
                'redirect_url' => $about['return'], 'allow_tipping' => false, 'ask_for_shipping_address' => false, 'phone_collection' => 'HIDDEN',
                // Afterpay costs the shop far more than a card, so it stays off.
                'accepted_payment_methods' => ['apple_pay' => true, 'google_pay' => true, 'afterpay_clearpay' => false],
            ],
            'pre_populated_data' => ($about['email'] ?? null) ? ['buyer_email' => $about['email']] : null,
            'payment_note' => $about['note'],
        ])['payment_link'] ?? [];
        if (! isset($link['url'], $link['order_id'])) {
            throw new GatewayException('Square didn’t return a payment page. Try again.');
        }
        $payment->fill(['provider_ref' => $link['order_id'], 'provider_link' => $link['id'] ?? null, 'url' => $link['url']]);
    }

    public function check(OnlinePayment $payment): GatewayStatus
    {
        if ($payment->kind === 'terminal') {
            $checkout = $this->call('get', "terminals/checkouts/{$payment->provider_ref}")['checkout'] ?? [];
            $ids = $checkout['payment_ids'] ?? [];
            $cancelled = ($checkout['status'] ?? null) === 'CANCELED';
        } else {
            $order = $this->call('get', "orders/{$payment->provider_ref}")['order'] ?? [];
            $ids = array_filter(array_map(fn ($tender) => $tender['payment_id'] ?? $tender['id'] ?? null, $order['tenders'] ?? []));
            $cancelled = ($order['state'] ?? null) === 'CANCELED';
        }

        foreach ($ids as $id) {
            $paid = $this->call('get', "payments/{$id}")['payment'] ?? [];
            if (($paid['status'] ?? null) === 'COMPLETED' && ($paid['amount_money']['currency'] ?? null) === 'AUD') {
                $card = $paid['card_details']['card'] ?? [];
                $brand = $card['card_brand'] ?? null;

                return GatewayStatus::paid($id, $paid['amount_money']['amount'] / 100, $brand
                    ? trim((self::BRANDS[$brand] ?? Str::headline(Str::lower($brand))).' '.($card['last_4'] ?? '')) : null);
            }
        }

        return $cancelled ? GatewayStatus::cancelled() : GatewayStatus::pending();
    }

    public function close(OnlinePayment $payment): void
    {
        $payment->kind === 'terminal'
            ? $this->call('post', "terminals/checkouts/{$payment->provider_ref}/cancel")
            : $this->call('delete', "online-checkout/payment-links/{$payment->provider_link}");
    }

    public function refund(OnlinePayment $payment, float $amount, string $key, string $reason): void
    {
        $refund = $this->call('post', 'refunds', [
            'idempotency_key' => $key, 'payment_id' => $payment->provider_payment, 'reason' => Str::limit($reason, 190, ''),
            'amount_money' => ['amount' => (int) round($amount * 100), 'currency' => 'AUD'],
        ])['refund'] ?? [];
        if (! in_array($refund['status'] ?? null, ['PENDING', 'COMPLETED'], true)) {
            throw new GatewayException('Square turned down the refund. Check it in your Square Dashboard.');
        }
    }

    /**
     * The places of this Square account that can take cards in Australian dollars, id => name.
     *
     * @return array<string, string>
     */
    public function locations(): array
    {
        return collect($this->call('get', 'locations')['locations'] ?? [])
            ->filter(fn ($l) => ($l['status'] ?? null) === 'ACTIVE' && ($l['currency'] ?? null) === 'AUD' && in_array('CREDIT_CARD_PROCESSING', $l['capabilities'] ?? [], true))
            ->mapWithKeys(fn ($l) => [$l['id'] => $l['name'] ?? $l['id']])->all();
    }

    /**
     * A code to type into a Square Terminal so that it takes payments from this app.
     *
     * @return array{id: string, code: string, pair_by: ?string}
     */
    public function pairingCode(string $name): array
    {
        $code = $this->call('post', 'devices/codes', [
            'idempotency_key' => (string) Str::ulid(),
            'device_code' => ['name' => Str::limit($name, 100, ''), 'product_type' => 'TERMINAL_API', 'location_id' => (string) $this->account->setting('location_id')],
        ])['device_code'] ?? [];

        return isset($code['id'], $code['code']) ? ['id' => $code['id'], 'code' => $code['code'], 'pair_by' => $code['pair_by'] ?? null]
            : throw new GatewayException('Square didn’t return a pairing code. Try again.');
    }

    /** The terminal that used a pairing code; null until someone has typed it in. */
    public function pairedDevice(string $codeId): ?string
    {
        $code = $this->call('get', "devices/codes/{$codeId}")['device_code'] ?? [];

        return ($code['status'] ?? null) === 'PAIRED' ? ($code['device_id'] ?? null) : null;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $base = $this->sandbox ? 'https://connect.squareupsandbox.com' : 'https://connect.squareup.com';
        try {
            $request = Http::withToken($this->token)->withHeaders(['Square-Version' => self::VERSION])->acceptJson()->asJson()->connectTimeout(5)->timeout(15);
            /** @var Response $response */
            $response = $request->send(strtoupper($method), "{$base}/v2/{$path}", $body === null ? [] : ['json' => array_filter($body, fn ($v) => $v !== null)]);
        } catch (ConnectionException) {
            throw new GatewayException('Can’t reach Square right now. Try again in a moment.');
        }
        if ($response->status() === 401) {
            throw new GatewayException('Square doesn’t accept the access token. Check it, and whether it is for test or live mode.');
        }
        if ($response->failed()) {
            throw new GatewayException('Square: '.($response->json('errors.0.detail') ?: 'something went wrong ('.$response->status().').'));
        }

        return $response->json() ?? [];
    }
}

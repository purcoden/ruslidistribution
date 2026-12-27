<?php

namespace App\Modules\Sales\Support\Gateways;

use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\PaymentGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PayPal Orders v2: the customer approves on paypal.com, then this app collects (captures) the money.
 */
final class PayPal implements Gateway
{
    private ?string $token = null;

    public function __construct(private readonly string $clientId, private readonly string $secret, private readonly bool $sandbox) {}

    public static function for(PaymentGateway $account): self
    {
        return new self($account->credential('client_id'), $account->credential('client_secret'), $account->sandbox);
    }

    public function open(OnlinePayment $payment, array $about): void
    {
        $order = $this->call('post', 'v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'custom_id' => $payment->token, 'description' => Str::limit($about['title'], 120, ''),
                'amount' => ['currency_code' => 'AUD', 'value' => number_format((float) $payment->amount, 2, '.', '')],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'brand_name' => Str::limit($about['brand'], 120, ''), 'locale' => 'en-AU', 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW',
                'return_url' => $about['return'], 'cancel_url' => $about['return'],
            ]]],
        ], $payment->token);
        $url = collect($order['links'] ?? [])->first(fn ($link) => in_array($link['rel'] ?? null, ['payer-action', 'approve'], true))['href'] ?? null;
        if (! $url || ! isset($order['id'])) {
            throw new GatewayException('PayPal didn’t return a payment page. Try again.');
        }
        $payment->fill(['provider_ref' => $order['id'], 'url' => $url]);
    }

    public function check(OnlinePayment $payment): GatewayStatus
    {
        $order = $this->call('get', "v2/checkout/orders/{$payment->provider_ref}");
        if (($order['status'] ?? null) === 'APPROVED') {
            try {
                $order = $this->call('post', "v2/checkout/orders/{$payment->provider_ref}/capture", [], $payment->token.'-capture');
            } catch (GatewayException) {
                // Collected by a check at the same moment, or the bank said no: PayPal's own record tells which.
                $order = $this->call('get', "v2/checkout/orders/{$payment->provider_ref}");
            }
        }
        foreach ($order['purchase_units'][0]['payments']['captures'] ?? [] as $capture) {
            if (($capture['status'] ?? null) === 'COMPLETED' && ($capture['amount']['currency_code'] ?? null) === 'AUD') {
                return GatewayStatus::paid($capture['id'], (float) $capture['amount']['value']);
            }
        }

        return ($order['status'] ?? null) === 'VOIDED' ? GatewayStatus::cancelled() : GatewayStatus::pending();
    }

    /** Nothing to do: money only moves when this app captures it, and a closed attempt is never captured. */
    public function close(OnlinePayment $payment): void {}

    public function refund(OnlinePayment $payment, float $amount, string $key, string $reason): void
    {
        $refund = $this->call('post', "v2/payments/captures/{$payment->provider_payment}/refund", [
            'amount' => ['currency_code' => 'AUD', 'value' => number_format($amount, 2, '.', '')], 'note_to_payer' => Str::limit($reason, 250, ''),
        ], $key);
        if (! in_array($refund['status'] ?? null, ['PENDING', 'COMPLETED'], true)) {
            throw new GatewayException('PayPal turned down the refund. Check it in your PayPal account.');
        }
    }

    /** Signs in with the keys; throws when PayPal doesn't know them. */
    public function verify(): void
    {
        $this->token();
    }

    private function token(): string
    {
        return $this->token ??= (string) $this->send(fn (PendingRequest $http) => $http->withBasicAuth($this->clientId, $this->secret)->asForm()
            ->post($this->base().'/v1/oauth2/token', ['grant_type' => 'client_credentials']))->json('access_token');
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null, ?string $key = null): array
    {
        $token = $this->token();

        return $this->send(function (PendingRequest $http) use ($token, $method, $path, $body, $key) {
            $http = $http->withToken($token)->withHeaders(array_filter(['Prefer' => $body === null ? null : 'return=representation', 'PayPal-Request-Id' => $key]));

            // PayPal wants a JSON object, also when there is nothing in it.
            return $method === 'get' ? $http->get($this->base()."/{$path}") : $http->withBody(json_encode($body ?: new \stdClass), 'application/json')->post($this->base()."/{$path}");
        })->json() ?? [];
    }

    /** @param  \Closure(PendingRequest): Response  $request */
    private function send(\Closure $request): Response
    {
        try {
            $response = $request(Http::acceptJson()->connectTimeout(5)->timeout(20));
        } catch (ConnectionException) {
            throw new GatewayException('Can’t reach PayPal right now. Try again in a moment.');
        }
        if ($response->status() === 401) {
            throw new GatewayException('PayPal doesn’t accept the client ID and secret. Check them, and whether they are for test or live mode.');
        }
        if ($response->failed()) {
            throw new GatewayException('PayPal: '.($response->json('details.0.description') ?: $response->json('message') ?: 'something went wrong ('.$response->status().').'));
        }

        return $response;
    }

    private function base(): string
    {
        return $this->sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }
}

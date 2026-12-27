<?php

namespace Tests\Concerns;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stand-ins for Square and PayPal that remember what they were asked, with the fields of their own SDKs (square 47.0.0,
 *
 * @paypal/paypal-server-sdk 2.5.0). Nothing leaves the machine.
 */
trait FakesGateways
{
    /** @var array<string, array<string, mixed>> What was opened, by order or checkout id. */
    protected array $opened = [];

    /** @var array<string, array<string, mixed>> */
    protected array $moneyIn = [];

    /** @var array<string, int> Refunded cents by idempotency key. */
    protected array $moneyBack = [];

    protected bool $gatewaysDown = false;

    protected function fakeGateways(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'connect.squareup.com/*' => fn (Request $r) => $this->square($r),
            'connect.squareupsandbox.com/*' => fn (Request $r) => $this->square($r),
            'api-m.paypal.com/*' => fn (Request $r) => $this->paypal($r),
            'api-m.sandbox.paypal.com/*' => fn (Request $r) => $this->paypal($r),
        ]);
    }

    protected function connect(Company $company, string $provider, array $settings = [], bool $sandbox = false): PaymentGateway
    {
        return PaymentGateway::query()->create([
            'company_id' => $company->id, 'provider' => $provider, 'sandbox' => $sandbox,
            'credentials' => ['square' => ['access_token' => 'sq-token'], 'paypal' => ['client_id' => 'pp-id', 'client_secret' => 'pp-secret'], 'wise' => null][$provider],
            'settings' => $settings + ['online' => true] + ['square' => ['location_id' => 'LOC1', 'counter' => true], 'paypal' => [], 'wise' => ['link' => 'https://wise.com/pay/business/example']][$provider],
        ])->fresh();
    }

    /** The customer pays on the provider's page. */
    protected function pays(OnlinePayment $payment, ?int $cents = null): void
    {
        $id = 'PAY'.(count($this->moneyIn) + 1);
        $this->moneyIn[$id] = ['ref' => $payment->provider_ref, 'cents' => $cents ?? $payment->cents()];
        $this->opened[$payment->provider_ref]['paid'] = $id;
    }

    private function square(Request $r): mixed
    {
        if ($this->gatewaysDown) {
            return Http::response(['errors' => [['category' => 'API_ERROR', 'code' => 'SERVICE_UNAVAILABLE', 'detail' => 'Down for a moment.']]], 503);
        }
        if (! $r->hasHeader('Authorization', 'Bearer sq-token')) {
            return Http::response(['errors' => [['category' => 'AUTHENTICATION_ERROR', 'code' => 'UNAUTHORIZED']]], 401);
        }
        $path = Str::after(parse_url($r->url(), PHP_URL_PATH), '/v2/');
        $id = basename($path);
        $of = fn (array $o) => ['id' => $o['id'], 'status' => isset($o['paid']) ? 'COMPLETED' : ($o['state'] ?? 'PENDING'), 'payment_ids' => array_filter([$o['paid'] ?? null])];

        return match (true) {
            $path === 'locations' => Http::response(['locations' => [
                ['id' => 'US1', 'name' => 'Overseas', 'status' => 'ACTIVE', 'currency' => 'USD', 'capabilities' => ['CREDIT_CARD_PROCESSING']],
                ['id' => 'LOC1', 'name' => 'Main store', 'status' => 'ACTIVE', 'currency' => 'AUD', 'capabilities' => ['CREDIT_CARD_PROCESSING']],
                ['id' => 'LOC2', 'name' => 'Warehouse', 'status' => 'ACTIVE', 'currency' => 'AUD', 'capabilities' => ['CREDIT_CARD_PROCESSING']],
            ]]),
            $path === 'online-checkout/payment-links' => (function () use ($r) {
                $id = 'SQ'.(count($this->opened) + 1);
                $this->opened[$id] = ['id' => $id, 'body' => $r->data()];

                return Http::response(['payment_link' => ['id' => "LINK-{$id}", 'version' => 1, 'order_id' => $id, 'url' => "https://sandbox.square.link/u/{$id}"]]);
            })(),
            $r->method() === 'DELETE' => (function () use ($id) {
                $this->opened[Str::after($id, 'LINK-')]['state'] = 'CANCELED';

                return Http::response(['id' => $id]);
            })(),
            str_starts_with($path, 'orders/') => Http::response(['order' => ['id' => $id, 'location_id' => 'LOC1', 'state' => $this->opened[$id]['state'] ?? 'OPEN',
                'tenders' => isset($this->opened[$id]['paid']) ? [['id' => 'T1', 'type' => 'CARD', 'payment_id' => $this->opened[$id]['paid']]] : null]]),
            str_starts_with($path, 'payments/') => Http::response(['payment' => ['id' => $id, 'status' => 'COMPLETED', 'amount_money' => ['amount' => $this->moneyIn[$id]['cents'], 'currency' => 'AUD'],
                'card_details' => ['status' => 'CAPTURED', 'card' => ['card_brand' => 'VISA', 'last_4' => '1111']]]]),
            $path === 'terminals/checkouts' => (function () use ($r, $of) {
                $id = 'TERM'.(count($this->opened) + 1);
                $this->opened[$id] = ['id' => $id, 'body' => $r->data()];

                return Http::response(['checkout' => $of($this->opened[$id])]);
            })(),
            str_ends_with($path, '/cancel') => (function () use ($path, $of) {
                $id = basename(dirname($path));
                $this->opened[$id]['state'] = 'CANCELED';

                return Http::response(['checkout' => $of($this->opened[$id])]);
            })(),
            str_starts_with($path, 'terminals/checkouts/') => Http::response(['checkout' => $of($this->opened[$id])]),
            $path === 'refunds' => (function () use ($r) {
                $this->moneyBack[$r['idempotency_key']] = $r['amount_money']['amount'];

                return Http::response(['refund' => ['id' => 'R1', 'status' => 'PENDING', 'payment_id' => $r['payment_id'], 'amount_money' => $r['amount_money']]]);
            })(),
            $path === 'devices/codes' => Http::response(['device_code' => ['id' => 'CODE1', 'code' => 'EBCARJ', 'product_type' => 'TERMINAL_API', 'status' => 'UNPAIRED', 'pair_by' => now()->addMinutes(5)->toIso8601String()]]),
            $path === 'devices/codes/CODE1' => Http::response(['device_code' => ['id' => 'CODE1', 'code' => 'EBCARJ', 'product_type' => 'TERMINAL_API'] + (isset($this->opened['paired']) ? ['status' => 'PAIRED', 'device_id' => 'DEVICE1'] : ['status' => 'UNPAIRED'])]),
        };
    }

    private function paypal(Request $r): mixed
    {
        $path = trim(parse_url($r->url(), PHP_URL_PATH), '/');
        if ($path === 'v1/oauth2/token') {
            return $r->hasHeader('Authorization', 'Basic '.base64_encode('pp-id:pp-secret')) ? Http::response(['access_token' => 'pp-token', 'expires_in' => 32400]) : Http::response(['error' => 'invalid_client'], 401);
        }
        if (str_ends_with($path, '/refund')) {
            $this->moneyBack[$r->header('PayPal-Request-Id')[0]] = (int) round($r['amount']['value'] * 100);

            return Http::response(['id' => 'R1', 'status' => 'COMPLETED']);
        }
        if ($path === 'v2/checkout/orders') {
            $id = 'PP'.(count($this->opened) + 1);
            $this->opened[$id] = ['id' => $id, 'body' => $r->data()];

            return Http::response(['id' => $id, 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [['rel' => 'self', 'href' => 'https://api-m.paypal.com/x'], ['rel' => 'payer-action', 'href' => "https://www.paypal.com/checkoutnow?token={$id}"]]]);
        }
        $capture = str_ends_with($path, '/capture');
        $id = basename($capture ? dirname($path) : $path);
        $paid = $this->opened[$id]['paid'] ?? null;
        if ($capture && $paid) {
            $this->opened[$id]['captured'] = true;
        }
        $done = $this->opened[$id]['captured'] ?? false;

        return Http::response(['id' => $id, 'status' => $done ? 'COMPLETED' : ($paid ? 'APPROVED' : 'PAYER_ACTION_REQUIRED')] + ($done ? [
            'purchase_units' => [['payments' => ['captures' => [['id' => $paid, 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'AUD', 'value' => number_format($this->moneyIn[$paid]['cents'] / 100, 2, '.', '')]]]]]],
        ] : []));
    }
}

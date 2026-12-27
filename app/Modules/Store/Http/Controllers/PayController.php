<?php

namespace App\Modules\Store\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Gateways\GatewayException;
use App\Modules\Sales\Support\OnlinePayments;
use App\Modules\Store\Support\Shop;
use App\Support\Mail\CompanyMail;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Sends a customer to Square or PayPal to pay an order, and meets them when they come back. No sign-in needed. */
class PayController extends Controller
{
    public function __construct(private readonly OnlinePayments $payments) {}

    public function start(int $order, string $provider): RedirectResponse|Response
    {
        $order = SalesOrder::query()->with('company')->findOrFail($order);
        try {
            $payment = $this->payments->start($order, $provider);
        } catch (GatewayException|LockTimeoutException $e) {
            report($e);

            return $this->page($order->company, 'failed', $order, retry: OnlinePayments::payUrl($order, $provider));
        }

        return $payment ? redirect()->away($payment->url) : $this->page($order->company, 'nothing', $order);
    }

    public function done(Request $request, string $token): Response
    {
        $payment = OnlinePayment::query()->where('token', $token)->with(['company', 'order'])->firstOrFail();
        $this->payments->sync($payment);
        $round = min(99, max(0, $request->integer('round')));

        return $this->page($payment->company, $payment->status, $payment->order, $payment,
            retry: $payment->order && $payment->status !== 'paid' ? OnlinePayments::payUrl($payment->order, $payment->provider) : null,
            // Square can need a few seconds to finish a payment.
            refresh: $payment->status === 'pending' && $round < 8 ? route('pay.done', ['token' => $token, 'round' => $round + 1]) : null);
    }

    private function page(Company $company, string $state, ?SalesOrder $order, ?OnlinePayment $payment = null, ?string $retry = null, ?string $refresh = null): Response
    {
        $shop = Shop::forCompany($company->code);
        $home = $shop ? Shop::route('app', [], $shop) : route('home');

        return response()->view('store.pay', [
            'company' => $company, 'state' => $state, 'order' => $order, 'payment' => $payment, 'retry' => $retry, 'refresh' => $refresh, 'home' => $home,
            'logo' => $company->logo_path ?: ($shop ? 'images/brand/'.['food' => 'ana-food.png', 'furniture' => 'ana-furniture.png', 'grocery' => 'ana-shop.png'][$shop] : null),
            'colour' => CompanyMail::LOOKS[$shop]['colour'] ?? null,
            // A guest has no account to follow the order in.
            'follow' => $shop && $order && $order->customer()->first()?->isGuest() === false ? "{$home}#order/{$order->id}" : null,
        ])->header('Cache-Control', 'no-store, private');
    }
}

<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Sales\Support\Gateways\GatewayException;
use App\Modules\Sales\Support\Gateways\PayPal;
use App\Modules\Sales\Support\Gateways\Square;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\QrCode;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The company's own Square, PayPal and Wise accounts. Keys are checked with the provider before they are kept, and never shown again. */
class PaymentGatewayController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);
        $company = $this->context->current();
        $accounts = PaymentGateway::query()->where('company_id', $company->id)->get()->keyBy('provider');
        $link = $accounts->get('wise')?->setting('link');
        $pairBy = $accounts->get('square')?->setting('terminal.pair_by');

        return view('pricing.gateways.index', [
            'company' => $company, 'square' => $accounts->get('square'), 'paypal' => $accounts->get('paypal'), 'wise' => $accounts->get('wise'),
            'wiseQr' => $link ? QrCode::dataUri($link) : null, 'pairBy' => $pairBy ? Carbon::parse($pairBy)->setTimezone(config('app.timezone')) : null,
            'canUpdate' => $request->user()->can('pricing.update'), 'production' => app()->isProduction(),
        ]);
    }

    public function square(Request $request): RedirectResponse
    {
        $account = $this->account($request, 'square');
        $data = $request->validate([
            'square_mode' => ['required', 'in:live,test'],
            'access_token' => [$account->exists ? 'nullable' : 'required', 'string', 'max:500'],
            'location_id' => ['nullable', 'string', 'max:60'],
            'square_online' => ['nullable', 'boolean'], 'square_counter' => ['nullable', 'boolean'],
        ], ['access_token.required' => 'Paste the access token from the Square Developer Console.']);
        $sandbox = $data['square_mode'] === 'test';
        if ($account->exists && $account->sandbox !== $sandbox && empty($data['access_token'])) {
            throw ValidationException::withMessages(['access_token' => 'Test and live mode have their own access token. Paste the one for '.($sandbox ? 'test' : 'live').' mode.']);
        }
        $token = trim((string) ($data['access_token'] ?? '')) ?: $account->credential('access_token');
        $locations = $this->ask('access_token', fn () => (new Square($token, $sandbox))->locations());
        if ($locations === []) {
            throw ValidationException::withMessages(['access_token' => 'This Square account has no active Australian location that can take cards.']);
        }
        $location = isset($locations[$data['location_id'] ?? '']) ? $data['location_id'] : array_key_first($locations);
        $this->blockWhilePending($account, $sandbox || ! empty($data['access_token']));

        // A terminal is paired with one location of one account.
        $same = $account->exists && $account->sandbox === $sandbox && $account->setting('location_id') === $location;
        $account->fill([
            'sandbox' => $sandbox, 'credentials' => ['access_token' => $token],
            'settings' => [
                'location_id' => $location, 'locations' => $locations, 'online' => $request->boolean('square_online'), 'counter' => $request->boolean('square_counter'),
                'terminal' => $same ? $account->setting('terminal') : null,
            ],
        ])->save();

        return $this->saved($account, "Square is connected to {$locations[$location]}.");
    }

    public function paypal(Request $request): RedirectResponse
    {
        $account = $this->account($request, 'paypal');
        $data = $request->validate([
            'paypal_mode' => ['required', 'in:live,test'],
            'client_id' => ['required', 'string', 'max:200'],
            'client_secret' => [$account->exists ? 'nullable' : 'required', 'string', 'max:200'],
            'paypal_online' => ['nullable', 'boolean'],
        ], ['client_id.required' => 'Paste the client ID.', 'client_secret.required' => 'Paste the secret.']);
        $sandbox = $data['paypal_mode'] === 'test';
        $keys = ['client_id' => trim($data['client_id']), 'client_secret' => trim((string) ($data['client_secret'] ?? '')) ?: $account->credential('client_secret')];
        $this->ask('client_id', fn () => (new PayPal($keys['client_id'], $keys['client_secret'], $sandbox))->verify());
        $this->blockWhilePending($account, $keys['client_id'] !== $account->credential('client_id'));
        $account->fill(['sandbox' => $sandbox, 'credentials' => $keys, 'settings' => ['online' => $request->boolean('paypal_online')]])->save();

        return $this->saved($account, 'PayPal is connected.');
    }

    public function wise(Request $request): RedirectResponse
    {
        $account = $this->account($request, 'wise');
        $data = $request->validate([
            'wise_link' => ['required', 'url:https', 'max:300', 'regex:~^https://(www\.)?wise\.com/~i'], 'wise_online' => ['nullable', 'boolean'],
        ], ['wise_link.required' => 'Paste your Wise payment link.', 'wise_link.*' => 'Use the link Wise gives you. It starts with https://wise.com/']);
        $account->fill(['settings' => ['link' => $data['wise_link'], 'online' => $request->boolean('wise_online')]])->save();

        return $this->saved($account, 'Wise is saved.');
    }

    /** First press: a code to type into the terminal. Next press: see whether someone has. */
    public function pair(Request $request): RedirectResponse
    {
        $account = $this->account($request, 'square');
        abort_unless($account->exists && ! $account->sandbox, 404);
        $terminal = $account->setting('terminal') ?? [];
        $square = Square::for($account);

        if (isset($terminal['id']) && ! isset($terminal['device_id']) && ! $request->boolean('new')) {
            $device = $this->ask('terminal', fn () => $square->pairedDevice($terminal['id']));
            if (! $device) {
                throw ValidationException::withMessages(['terminal' => 'The terminal hasn’t used the code yet. Sign in on it with the code, then check again.']);
            }
            $account->update(['settings' => ['terminal' => ['id' => $terminal['id'], 'device_id' => $device]] + $account->settings]);

            return $this->saved($account, 'The Square Terminal is paired. Cashiers can charge to it now.');
        }

        $code = $this->ask('terminal', fn () => $square->pairingCode($this->context->current()->name.' counter'));
        $account->update(['settings' => ['terminal' => $code] + $account->settings]);

        return $this->saved($account, 'Type the code into your Square Terminal.');
    }

    public function destroy(Request $request, string $provider): RedirectResponse
    {
        $account = $this->account($request, $provider);
        abort_unless($account->exists, 404);
        $this->blockWhilePending($account, true);
        $account->delete();
        $this->logger->log(ActivityEvent::StoreSettingsSaved, 'Disconnected '.PaymentGateway::PROVIDERS[$provider].' payments.');

        return to_route('settings.gateways.index')->with('status', PaymentGateway::PROVIDERS[$provider].' is disconnected. Its keys are deleted here.');
    }

    private function account(Request $request, string $provider): PaymentGateway
    {
        abort_unless($request->user()->can('pricing.update'), 403);

        return PaymentGateway::query()->firstOrNew(['company_id' => $this->context->id(), 'provider' => $provider]);
    }

    /** With other keys the app can no longer see payments people are making right now. */
    private function blockWhilePending(PaymentGateway $account, bool $changed): void
    {
        if ($account->exists && $changed && OnlinePayment::query()->where('company_id', $account->company_id)->where('provider', $account->provider)->where('status', 'pending')->where('created_at', '>', now()->subMinutes(15))->exists()) {
            throw ValidationException::withMessages([$account->provider === 'paypal' ? 'client_id' : 'access_token' => 'Someone may be paying right now. Try again in 15 minutes.']);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $question
     * @return T
     */
    private function ask(string $field, Closure $question): mixed
    {
        try {
            return $question();
        } catch (GatewayException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function saved(PaymentGateway $account, string $message): RedirectResponse
    {
        $on = array_filter(['checkout' => $account->setting('online'), 'counter' => $account->setting('counter')]);
        $this->logger->log(ActivityEvent::StoreSettingsSaved, 'Saved '.PaymentGateway::PROVIDERS[$account->provider].' payments: '.($account->sandbox ? 'test mode, ' : '').($on ? 'on for '.implode(' and ', array_keys($on)) : 'switched off').'.');

        return to_route('settings.gateways.index')->with('status', $message);
    }
}

<?php

namespace App\Modules\Store\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Rules\ValidAbn;
use App\Support\Abn;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\AustralianState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StoreAuthController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger, private readonly Notifier $notifier) {}

    public function login(): View
    {
        return view('store.login');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:200']]);
        $account = CustomerAccount::query()->where('email', mb_strtolower($data['email']))->first();

        // Same answer for unknown email and wrong password.
        $ok = Hash::check($data['password'], $account?->password ?? '$2y$12$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidi');
        if (! $account || ! $ok) {
            throw ValidationException::withMessages(['email' => 'These details don’t match our records.']);
        }
        if ($account->status === 'pending') {
            throw ValidationException::withMessages(['email' => 'Your account is waiting for approval. We’ll contact you once it’s ready.']);
        }
        if (! $account->isActive() || $account->company_id !== $this->context->id()) {
            throw ValidationException::withMessages(['email' => 'This account is not active. Please contact us.']);
        }

        Auth::guard('customer')->login($account);
        $request->session()->regenerate();
        $account->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('store.home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('store.login');
    }

    public function register(): View
    {
        return view('store.register', ['states' => AustralianState::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->context->current();
        $data = $request->validate([
            'business' => ['required', 'string', 'max:190'],
            'abn' => ['required', 'string', new ValidAbn],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'address_line' => ['required', 'string', 'max:190'],
            'suburb' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(array_column(AustralianState::cases(), 'value'))],
            'postcode' => ['required', 'digits:4'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $email = mb_strtolower($data['email']);
        $abn = Abn::normalise($data['abn']);

        // Never attach a new login to a customer that already exists: staff link those by hand.
        $taken = CustomerAccount::query()->where('email', $email)->exists()
            || Customer::query()->where('email', $email)->orWhere('abn', $abn)->exists();
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'We already have these details on file. Please contact us to get your login set up.']);
        }

        $account = DB::transaction(function () use ($data, $email, $abn, $company) {
            $customer = Customer::query()->create(['type' => 'business', 'name' => $data['business'], 'contact_name' => $data['name'], 'abn' => $abn, 'email' => $email, 'phone' => $data['phone']]);
            // New trade customers start on hold: their first orders wait for a person to approve them.
            $customer->profiles()->create(['company_id' => $company->id, 'code' => CustomerProfile::nextCode($company->id), 'status' => 'hold', 'notes' => 'Registered on the web store.']);
            $customer->addresses()->create([
                'company_id' => $company->id, 'label' => 'Delivery', 'recipient' => $data['business'], 'phone' => $data['phone'], 'address_line' => $data['address_line'],
                'suburb' => $data['suburb'], 'state' => $data['state'], 'postcode' => $data['postcode'], 'is_default' => true,
            ]);

            return CustomerAccount::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'name' => $data['name'], 'email' => $email, 'password' => $data['password'], 'status' => 'pending']);
        });

        $this->logger->log(ActivityEvent::CustomerCreated, "Trade account requested on the web store: {$data['business']} ({$email}).", [], null, $email, $company->id);
        $this->notifier->withPermission($company->id, 'customers.update', 'New trade account to approve', "{$data['business']} registered on the web store.", 'user', route('customers.accounts.index'));

        return redirect()->route('store.login')->with('status', 'Thanks — we’ll review your details and contact you once your account is approved.');
    }
}

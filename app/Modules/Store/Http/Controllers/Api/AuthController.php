<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\Referrals;
use App\Modules\Sales\Support\Tiers;
use App\Modules\Store\Support\GuestCustomer;
use App\Modules\Store\Support\Shop;
use App\Rules\ValidAbn;
use App\Support\Abn;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\AustralianState;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Compared against when the email is unknown, so both answers take as long. */
    private const DUMMY_HASH = '$2y$12$xP4civneHUxNQaKisOpQ.eoKEQHvQljJxC/QHHJRt3jRkApAm8z.C';

    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger, private readonly Notifier $notifier) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:200']]);
        $account = CustomerAccount::query()->where('email', mb_strtolower($data['email']))->first();

        $ok = Hash::check($data['password'], $account?->password ?? self::DUMMY_HASH);
        if (! $account || ! $ok) {
            throw ValidationException::withMessages(['email' => 'These details don’t match our records.']);
        }
        if ($account->status === 'pending') {
            throw ValidationException::withMessages(['email' => 'Your account is waiting for approval. We’ll contact you once it’s ready.']);
        }
        if ($account->company_id !== $this->context->id()) {
            throw ValidationException::withMessages(['email' => 'This account is for another of our shops. Please sign in there, or create an account here with a different email.']);
        }
        if (! $account->isActive()) {
            throw ValidationException::withMessages(['email' => 'This account is not active. Please contact us.']);
        }

        Auth::guard('customer')->login($account);
        $request->session()->regenerate();
        $account->forceFill(['last_login_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('customer')->logout();
        // Keep a staff sign-in on the same browser; only the customer leaves.
        if (! Auth::guard('web')->check()) {
            $request->session()->invalidate();
        }
        $request->session()->regenerateToken();

        return response()->json(['ok' => true, 'csrfToken' => csrf_token()]);
    }

    public function register(Request $request): JsonResponse
    {
        if (Shop::isRetail()) {
            return $this->registerShopper($request);
        }
        $company = $this->context->current();
        $data = $request->validate([
            'storeName' => ['required', 'string', 'max:190'],
            'abn' => ['nullable', 'string', new ValidAbn],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,30}$/'],
            'address' => ['required', 'string', 'max:190'],
            'suburb' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::enum(AustralianState::class)],
            'postcode' => ['required', 'digits:4'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
            'news' => ['nullable', 'boolean'],
            'referral' => ['nullable', 'string', 'max:20'],
        ], [], ['storeName' => 'business name', 'abn' => 'ABN']);
        $email = mb_strtolower($data['email']);
        $abn = filled($data['abn'] ?? null) ? Abn::normalise($data['abn']) : null;

        // A new login never attaches to a customer we already have: staff link those by hand.
        $taken = CustomerAccount::query()->where('email', $email)->exists()
            || Customer::query()->where('email', $email)->when($abn, fn ($query) => $query->orWhere('abn', $abn))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'We already have these details on file. Please contact us to get your login set up.']);
        }

        $referrer = Referrals::referrer($company, $data['referral'] ?? null, $data['phone']);

        $points = DB::transaction(function () use ($data, $email, $abn, $company, $referrer) {
            $customer = Customer::query()->create(['type' => 'business', 'name' => $data['storeName'], 'contact_name' => $data['name'], 'abn' => $abn, 'email' => $email, 'phone' => $data['phone']]);
            // New trade customers start on hold: their first orders wait for a person to approve them.
            $profile = $customer->profiles()->create(['company_id' => $company->id, 'code' => CustomerProfile::nextCode($company->id), 'status' => 'hold', 'price_level_id' => Tiers::startingId($company), 'notes' => 'Registered on the web store.']);
            if ($referrer) {
                Referrals::place($profile, $referrer);
            }
            $customer->addresses()->create([
                'company_id' => $company->id, 'label' => 'Delivery', 'recipient' => $data['storeName'], 'phone' => $data['phone'], 'address_line' => $data['address'],
                'suburb' => $data['suburb'], 'state' => $data['state'], 'postcode' => $data['postcode'], 'is_default' => true,
            ]);
            $account = CustomerAccount::query()->create([
                'company_id' => $company->id, 'customer_id' => $customer->id, 'name' => $data['name'], 'email' => $email,
                'city' => "{$data['suburb']}, {$data['state']}", 'password' => $data['password'], 'status' => 'pending',
            ]);
            $account->setNews((bool) ($data['news'] ?? false), 'register');

            return Points::welcome($company, $profile);
        });

        $this->logger->log(ActivityEvent::CustomerCreated, "Trade account requested on the web store: {$data['storeName']} ({$email}).", [], null, $email, $company->id);
        $this->notifier->withPermission($company->id, 'customers.update', 'New trade account to approve', "{$data['storeName']} registered on the web store.", 'user', route('customers.accounts.index'));

        return response()->json(['ok' => true, 'message' => 'Thanks — we’ll review your details and contact you once your account is approved.'.($points > 0 ? " Your {$points} welcome points are waiting in your account." : '')]);
    }

    /**
     * Retail shoppers: a private customer whose account works straight away, signed in on the spot.
     * Orders are paid before dispatch, so there is nothing for staff to approve.
     */
    private function registerShopper(Request $request): JsonResponse
    {
        $company = $this->context->current();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,30}$/'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
            'news' => ['nullable', 'boolean'],
            'referral' => ['nullable', 'string', 'max:20'],
        ]);
        $email = mb_strtolower($data['email']);

        if (CustomerAccount::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'An account with this email already exists. Sign in, or reset your password.']);
        }
        // Someone we already sell to (in store or on account) gets their login linked by staff, never by a sign-up form.
        if (Customer::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'We already have this email on file. Please contact us and we’ll set up your login.']);
        }

        $referrer = Referrals::referrer($company, $data['referral'] ?? null, $data['phone']);

        [$account, $points] = DB::transaction(function () use ($request, $data, $email, $company, $referrer) {
            $details = ['type' => 'individual', 'name' => $data['name'], 'contact_name' => $data['name'], 'email' => $email, 'phone' => $data['phone']];
            // What they just ordered as a guest in this browser moves into the account. Older guest orders don't: nothing proves whose they are.
            if ($customer = GuestCustomer::fromSession($request, $company, $email)) {
                $customer->update($details);
            } else {
                $customer = Customer::query()->create($details);
            }
            $profile = $customer->profiles()->firstWhere('company_id', $company->id) ?? $customer->profiles()->create(['company_id' => $company->id, 'code' => CustomerProfile::nextCode($company->id), 'status' => 'active', 'notes' => 'Signed up on the online shop.']);
            if ($referrer) {
                Referrals::place($profile, $referrer);
            }
            $account = CustomerAccount::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'name' => $data['name'], 'email' => $email, 'password' => $data['password']]);
            $account->forceFill(['status' => 'active', 'decided_at' => now()])->save();
            $account->setNews((bool) ($data['news'] ?? false), 'register');

            return [$account, Points::welcome($company, $profile)];
        });

        $this->logger->log(ActivityEvent::CustomerCreated, "Shopper signed up on the {$company->name} online shop: {$data['name']} ({$email}).", [], null, $email, $company->id);

        GuestCustomer::forget($request, $company);
        Auth::guard('customer')->login($account);
        $request->session()->regenerate();
        $account->forceFill(['last_login_at' => now()])->save();

        return response()->json(['ok' => true, 'signedIn' => true, 'message' => "Welcome to {$company->name}, {$data['name']}.".($points > 0 ? " You’ve got {$points} points to use on your orders." : '')]);
    }

    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $account = CustomerAccount::query()->where('email', mb_strtolower($data['email']))->first();

        // Only approved accounts get a link; the answer is the same either way.
        if ($account?->isActive()) {
            Password::broker('customer_accounts')->sendResetLink(['email' => $account->email]);
        }

        return response()->json(['ok' => true]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
        ]);

        $status = Password::broker('customer_accounts')->reset(
            ['email' => mb_strtolower($data['email']), 'token' => $data['token'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation')],
            function (CustomerAccount $account, string $password) {
                $account->forceFill(['password' => $password, 'remember_token' => null])->save();
                event(new PasswordReset($account));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or has expired. Ask for a new one.']);
        }

        return response()->json(['ok' => true]);
    }
}

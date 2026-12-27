<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\CustomerPrice;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\Referrals;
use App\Modules\Sales\Support\Tiers;
use App\Rules\ValidAbn;
use App\Support\Abn;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Customers are shared by the group (one account for all three stores); each company keeps its own
 * profile (code, status, notes) and addresses. Staff only see customers with a profile in their company.
 */
class CustomerController extends Controller
{
    private const LABELS = ['type' => 'type', 'name' => 'name', 'contact_name' => 'contact', 'abn' => 'ABN', 'email' => 'email', 'phone' => 'phone'];

    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('customers.view'), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(CustomerProfile::STATUSES))],
            'type' => ['nullable', Rule::in(array_keys(Customer::TYPES))],
        ]);
        $term = trim($filters['q'] ?? '');

        $profiles = CustomerProfile::query()->forCurrentCompany()
            ->join('customers', 'customers.id', '=', 'customer_profiles.customer_id')
            ->select('customer_profiles.*')
            ->with(['customer.webAccounts' => fn ($q) => $q->where('company_id', $this->context->id())])
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('customer_profiles.status', $status))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('customers.type', $type))
            ->when($term !== '', function (Builder $q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $digits = Customer::phoneDigits($term);
                $q->where(fn (Builder $q) => $q->where('customers.name', 'like', $like)
                    ->orWhere('customers.contact_name', 'like', $like)
                    ->orWhere('customers.email', 'like', $like)
                    ->orWhere('customers.guest_email', 'like', $like)
                    ->orWhere('customer_profiles.code', 'like', $like)
                    ->when($digits && strlen($digits) >= 4, fn (Builder $q) => $q->orWhere('customers.phone_digits', 'like', "%{$digits}%")
                        ->orWhere('customers.abn', 'like', "{$digits}%")));
            })
            ->orderBy('customers.name')
            ->paginate(25)
            ->withQueryString();

        return view('customers.index', [
            'profiles' => $profiles,
            'filters' => ['q' => $filters['q'] ?? null, 'status' => $filters['status'] ?? null, 'type' => $filters['type'] ?? null],
            'canCreate' => $request->user()->can('customers.create'),
            'pendingLogins' => CustomerAccount::query()->where('company_id', $this->context->id())->where('status', 'pending')->count(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('customers.create'), 403);

        return view('customers.form', ['customer' => null, 'profile' => null, 'nextCode' => CustomerProfile::nextCode($this->context->id())]);
    }

    /**
     * Customers that already have this email, phone or ABN, anywhere in the group, so staff add the
     * existing one to this company rather than creating a duplicate.
     */
    public function lookup(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('customers.create'), 403);

        $data = $request->validate([
            'email' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'abn' => ['nullable', 'string', 'max:20'],
            'except' => ['nullable', 'integer'],
        ]);
        $email = filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;
        $phone = Customer::phoneDigits($data['phone'] ?? null);
        $abn = filled($data['abn'] ?? null) ? Abn::normalise($data['abn']) : null;

        if (! $email && (! $phone || strlen($phone) < 8) && (! $abn || strlen($abn) !== 11)) {
            return response()->json(['matches' => []]);
        }

        $companyId = $this->context->id();
        $matches = Customer::query()
            ->where(fn (Builder $q) => $q
                ->when($email, fn (Builder $q) => $q->orWhere('email', $email))
                ->when($phone && strlen($phone) >= 8, fn (Builder $q) => $q->orWhere('phone_digits', $phone))
                ->when($abn && strlen($abn) === 11, fn (Builder $q) => $q->orWhere('abn', $abn)))
            ->when($data['except'] ?? null, fn (Builder $q, int $id) => $q->whereKeyNot($id))
            ->with(['profiles' => fn ($q) => $q->where('company_id', $companyId)])
            ->limit(5)
            ->get()
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'match' => collect([
                    $email && $c->email === $email ? 'email' : null,
                    $phone && $c->phone_digits === $phone ? 'phone' : null,
                    $abn && $c->abn === $abn ? 'ABN' : null,
                ])->filter()->join(', '),
                'here' => $c->profiles->isNotEmpty(),
                'url' => $c->profiles->isNotEmpty() ? route('customers.show', $c) : null,
                'attach' => $c->profiles->isEmpty() ? route('customers.attach', $c) : null,
            ]);

        return response()->json(['matches' => $matches]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('customers.create'), 403);

        $data = $this->validated($request);
        $profileData = $this->validatedProfile($request);

        $customer = DB::transaction(function () use ($data, $profileData) {
            $customer = Customer::create($data);
            $customer->profiles()->create($profileData + ['company_id' => $this->context->id(), 'price_level_id' => Tiers::startingId($this->context->current())]);

            return $customer;
        });

        $this->logger->log(ActivityEvent::CustomerCreated, "Added customer {$customer->name} ({$profileData['code']}).");

        return to_route('customers.show', $customer)->with('status', "{$customer->name} added.");
    }

    /**
     * Adds a customer who already shops with another company of the group to this company.
     */
    public function attach(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('customers.create'), 403);

        $companyId = $this->context->id();
        $profile = $customer->profiles()->firstOrCreate(['company_id' => $companyId], ['code' => CustomerProfile::nextCode($companyId), 'status' => 'active', 'price_level_id' => Tiers::startingId($this->context->current())]);

        if ($profile->wasRecentlyCreated) {
            $this->logger->log(ActivityEvent::CustomerCreated, "Added existing customer {$customer->name} to this company ({$profile->code}).");
        }

        return to_route('customers.show', $customer)->with('status', "{$customer->name} is now a customer here.");
    }

    public function show(Request $request, Customer $customer): View
    {
        abort_unless($request->user()->can('customers.view'), 403);
        $profile = $this->profileOrFail($customer)->load(['priceLevel', 'paymentTerm']);

        return view('customers.show', [
            'customer' => $customer,
            'profile' => $profile,
            'addresses' => $customer->addresses()->get(),
            'webAccount' => $customer->webAccounts()->where('company_id', $this->context->id())->first(),
            'otherCompanies' => $customer->profiles()->where('company_id', '!=', $this->context->id())->count(),
            'canUpdate' => $request->user()->can('customers.update'),
            'canDelete' => $request->user()->can('customers.delete'),
            'points' => $request->user()->can('pricing.view') && (Points::enabled($this->context->current()) || $profile->pointEntries()->exists()) ? [
                'balance' => Points::balance($profile), 'worth' => Points::worth($this->context->current(), Points::balance($profile)),
                'entries' => $profile->pointEntries()->with(['order:id,number', 'creator:id,name'])->limit(10)->get(),
            ] : null,
            'referrals' => $request->user()->can('pricing.view') && ! $customer->isGuest() && (Referrals::enabled($this->context->current()) || $profile->referred_by_id || $profile->referrals()->exists()) ? [
                'by' => $profile->referrer()->with('customer')->first(),
                'levels' => Referrals::network($this->context->current(), $profile),
                'friends' => Referrals::friends($profile, 20),
            ] : null,
            'pricing' => $request->user()->can('pricing.view') ? [
                'next' => Tiers::next($this->context->current(), $profile),
                'term' => $profile->payment_term_id ? $profile->paymentTerm : PaymentTerm::defaultFor($profile->company_id),
                'special' => CustomerPrice::query()->where('company_id', $profile->company_id)->where('customer_id', $customer->id)
                    ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))->count(),
            ] : null,
        ]);
    }

    public function edit(Request $request, Customer $customer): View
    {
        abort_unless($request->user()->can('customers.update'), 403);
        $profile = $this->profileOrFail($customer);

        return view('customers.form', [
            'customer' => $customer,
            'profile' => $profile,
            'nextCode' => null,
            'otherCompanies' => $customer->profiles()->where('company_id', '!=', $this->context->id())->count(),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('customers.update'), 403);
        $profile = $this->profileOrFail($customer);

        $customer->fill($this->validated($request, $customer));
        $profile->fill($this->validatedProfile($request, $profile));
        $changes = [
            ...ChangeSummary::of($customer, self::LABELS, ['type' => fn ($t) => Customer::TYPES[$t] ?? $t]),
            ...ChangeSummary::of($profile, ['code' => 'code', 'status' => 'status', 'notes' => 'notes']),
        ];

        DB::transaction(function () use ($customer, $profile) {
            $customer->save();
            $profile->save();
        });

        $this->logger->log(ActivityEvent::CustomerUpdated, $changes
            ? "Updated customer {$customer->name}: ".implode('; ', $changes).'.'
            : "Saved customer {$customer->name} with no changes.");

        return to_route('customers.show', $customer)->with('status', "{$customer->name} saved.");
    }

    /**
     * Removes the customer from this company only. The shared record is deleted once no company uses it.
     */
    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('customers.delete'), 403);
        $profile = $this->profileOrFail($customer);

        DB::transaction(function () use ($customer, $profile) {
            $customer->addresses()->delete();
            $profile->delete();

            // Nothing else refers to a customer yet. Orders (stage 3) must be checked here once they exist.
            if (! $customer->profiles()->exists()) {
                $customer->delete();
            }
        });

        $this->logger->log(ActivityEvent::CustomerUpdated, "Removed customer {$customer->name} ({$profile->code}) from this company.");

        return to_route('customers.index')->with('status', "{$customer->name} removed.");
    }

    private function profileOrFail(Customer $customer): CustomerProfile
    {
        return $customer->profile()->first() ?? abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Customer $customer = null): array
    {
        $request->merge([
            'email' => filled($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : null,
            'abn' => filled($request->input('abn')) ? Abn::normalise($request->input('abn')) : null,
        ]);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Customer::TYPES))],
            'name' => ['required', 'string', 'max:190'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'abn' => ['nullable', 'string', new ValidAbn],
            'email' => ['nullable', 'email:rfc', 'max:190', Rule::unique('customers')->ignore($customer)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +()\-]+$/'],
        ], [
            'name.required' => 'Please enter the customer or business name.',
            'email.unique' => 'A customer with this email already exists. Add that customer to this company instead.',
            'phone.regex' => 'Use digits, spaces, +, - or brackets in the phone number.',
        ]);

        if ($data['type'] === 'individual') {
            $data['contact_name'] = null;
        }

        return $data;
    }

    /**
     * @return array{code: string, status: string, notes: string|null}
     */
    private function validatedProfile(Request $request, ?CustomerProfile $profile = null): array
    {
        $companyId = $this->context->id();
        $request->merge(['code' => filled($request->input('code')) ? strtoupper(trim($request->input('code'))) : null]);

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('customer_profiles')->where('company_id', $companyId)->ignore($profile)],
            'status' => ['nullable', Rule::in(array_keys(CustomerProfile::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['code.regex' => 'Use letters, numbers, dots, dashes or underscores in the code.']);

        return [
            'code' => $data['code'] ?? $profile?->code ?? CustomerProfile::nextCode($companyId),
            'status' => $data['status'] ?? $profile?->status ?? 'active',
            'notes' => $data['notes'] ?? null,
        ];
    }
}

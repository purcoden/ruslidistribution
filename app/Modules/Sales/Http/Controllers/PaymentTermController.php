<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Support\SalesOrderService;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentTermController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);
        $companyId = $this->context->id();

        return view('pricing.terms.index', [
            'company' => $this->context->current(),
            'terms' => PaymentTerm::query()->where('company_id', $companyId)->orderByDesc('active')->orderBy('sort')->orderBy('id')->get(),
            'customers' => CustomerProfile::query()->where('company_id', $companyId)->whereNotNull('payment_term_id')
                ->selectRaw('payment_term_id, count(*) as total')->groupBy('payment_term_id')->pluck('total', 'payment_term_id'),
            'canUpdate' => $request->user()->can('pricing.update'),
            'webChoices' => SalesOrderService::webPaymentChoices($this->context->current()),
            'webMethods' => SalesOrderService::webPaymentMethods($this->context->current()),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('pricing.update'), 403);

        return view('pricing.terms.form', ['term' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $companyId = $this->context->id();
        $data = $this->validated($request, $companyId);

        $term = DB::transaction(function () use ($data, $companyId) {
            $term = new PaymentTerm($data + ['sort' => PaymentTerm::query()->where('company_id', $companyId)->max('sort') + 1]);
            $term->company_id = $companyId;
            $term->active = true;
            $term->save();
            $this->syncDefault($term);

            return $term;
        });
        $this->logger->log(ActivityEvent::PaymentTermSaved, "Added payment term {$term->name} ({$term->description()}).");

        return to_route('settings.payment-terms.index')->with('status', "{$term->name} added.");
    }

    public function edit(Request $request, PaymentTerm $paymentTerm): View
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $paymentTerm->abortUnlessInCurrentCompany();

        return view('pricing.terms.form', ['term' => $paymentTerm]);
    }

    public function update(Request $request, PaymentTerm $paymentTerm): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $paymentTerm->abortUnlessInCurrentCompany();

        $paymentTerm->fill($this->validated($request, $paymentTerm->company_id, $paymentTerm));
        if (! $paymentTerm->active && $paymentTerm->is_default) {
            throw ValidationException::withMessages(['active' => 'The default term can’t be turned off. Make another term the default first.']);
        }

        $changes = ChangeSummary::of($paymentTerm, ['name' => 'name', 'type' => 'type', 'days' => 'days', 'is_default' => 'default', 'active' => 'active'], [
            'type' => fn ($v) => PaymentTerm::TYPES[$v] ?? $v,
            'is_default' => ChangeSummary::yesNo(...),
            'active' => ChangeSummary::yesNo(...),
        ]);
        $original = $paymentTerm->getOriginal('name');
        DB::transaction(function () use ($paymentTerm) {
            $paymentTerm->save();
            $this->syncDefault($paymentTerm);
        });

        $this->logger->log(ActivityEvent::PaymentTermSaved, $changes
            ? "Updated payment term {$original}: ".implode('; ', $changes).'.'
            : "Saved payment term {$original} with no changes.");

        return to_route('settings.payment-terms.index')->with('status', "{$paymentTerm->name} saved.");
    }

    public function updatePolicy(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $data = $request->validate(['credit_policy' => ['required', Rule::in(array_keys(Company::CREDIT_POLICIES))]]);

        $company = $this->context->current();
        $company->forceFill($data);
        $changes = ChangeSummary::of($company, ['credit_policy' => 'over-limit orders'], ['credit_policy' => fn ($v) => Company::CREDIT_POLICIES[$v] ?? $v]);
        $company->save();

        if ($changes) {
            $this->logger->log(ActivityEvent::CreditPolicyChanged, "Changed the credit policy of {$company->name}: ".implode('; ', $changes).'.');
        }

        return to_route('settings.payment-terms.index')->with('status', 'Credit policy saved.');
    }

    /**
     * Which ways to pay the web store offers, and the account customers pay into.
     */
    public function updateWebPayments(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $company = $this->context->current();
        $request->merge([
            'bank_bsb' => preg_replace('/^(\d{3})[\s-]?(\d{3})$/', '$1-$2', trim((string) $request->input('bank_bsb'))) ?: null,
            'bank_account_number' => preg_replace('/[\s-]/', '', (string) $request->input('bank_account_number')) ?: null,
        ]);
        $data = $request->validate([
            'web_payment_methods' => ['required', 'array'],
            'web_payment_methods.*' => [Rule::in(array_keys(SalesOrderService::webPaymentChoices($company)))],
            'bank_account_name' => ['nullable', 'required_with:bank_account_number', 'string', 'max:120'],
            'bank_bsb' => ['nullable', 'required_with:bank_account_number', 'regex:/^\d{3}-\d{3}$/'],
            'bank_account_number' => ['nullable', 'required_with:bank_bsb', 'digits_between:4,10'],
            'payid' => ['nullable', 'string', 'max:120'],
        ], [
            'web_payment_methods.required' => 'Leave at least one way to pay on.',
            'bank_bsb.regex' => 'A BSB has 6 digits, like 062-000.',
            'bank_account_number.digits_between' => 'Use 4 to 10 digits.',
            'required_with' => 'Fill in the account name, BSB and account number together.',
        ]);
        // Not every customer has credit, so "on account" alone would leave some with no way to pay.
        if ($data['web_payment_methods'] === ['account']) {
            throw ValidationException::withMessages(['web_payment_methods' => 'Leave one more way to pay on, for customers without a payment term.']);
        }

        $labels = fn ($v) => collect(is_string($v) ? json_decode($v, true) : $v)->map(fn ($k) => SalesOrderService::PAYMENT_METHODS[$k] ?? $k)->implode(', ') ?: 'standard';
        $company->forceFill(['web_payment_methods' => array_values($data['web_payment_methods'])] + $data);
        $changes = ChangeSummary::of($company, [
            'web_payment_methods' => 'ways to pay', 'bank_account_name' => 'account name', 'bank_bsb' => 'BSB', 'bank_account_number' => 'account number', 'payid' => 'PayID',
        ], ['web_payment_methods' => $labels]);
        $company->save();

        if ($changes) {
            $this->logger->log(ActivityEvent::StoreSettingsSaved, "Changed how customers of {$company->name} pay: ".implode('; ', $changes).'.');
        }

        return to_route('settings.payment-terms.index')->with('status', 'Ways to pay saved.');
    }

    /**
     * @return array{name: string, type: string, days: int, is_default: bool, active?: bool}
     */
    private function validated(Request $request, int $companyId, ?PaymentTerm $editing = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('payment_terms')->where('company_id', $companyId)->ignore($editing)],
            'type' => ['required', Rule::in(array_keys(PaymentTerm::TYPES))],
            'days' => ['exclude_if:type,prepaid', 'required', 'integer', 'between:0,365'],
            'is_default' => ['nullable', 'boolean'],
            'active' => [$editing ? 'required' : 'exclude', 'boolean'],
        ], [
            'name.unique' => 'Another payment term already has this name.',
            'days.required' => 'Enter the number of days.',
            'days.between' => 'Use 0 to 365 days.',
        ]);

        $data['days'] = (int) ($data['days'] ?? 0);
        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        if ($editing) {
            $data['active'] = (bool) $data['active'];
            // The default can only move to another term, never be switched off.
            $data['is_default'] = $data['is_default'] || $editing->is_default;
        }

        return $data;
    }

    private function syncDefault(PaymentTerm $term): void
    {
        if ($term->is_default) {
            PaymentTerm::query()->where('company_id', $term->company_id)->whereKeyNot($term->id)->update(['is_default' => false]);
        }
    }
}

<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\CustomerPrice;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\PriceLines;
use App\Modules\Sales\Support\Tiers;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerPricingController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function edit(Request $request, Customer $customer): View
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $profile = $this->profile($customer);
        $companyId = $this->context->id();

        $prices = CustomerPrice::query()->where('company_id', $companyId)->where('customer_id', $customer->id)
            ->with('variant.product.units')->get()->sortBy(fn ($p) => [$p->variant->product->name, $p->variant->sku]);

        return view('pricing.customer', [
            'customer' => $customer,
            'profile' => $profile,
            'company' => $this->context->current(),
            'levels' => PriceLevel::query()->where('company_id', $companyId)->orderBy('sort')->orderBy('id')->get(),
            'terms' => PaymentTerm::query()->where('company_id', $companyId)
                ->where(fn ($q) => $q->where('active', true)->orWhere('id', $profile->payment_term_id))->orderBy('sort')->get(),
            'defaultTerm' => PaymentTerm::defaultFor($companyId),
            'lines' => PriceLines::forEditor($prices),
            'tiers' => Tiers::enabled($this->context->current()),
        ]);
    }

    /** Give or take points by hand, with the reason. */
    public function points(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $profile = $this->profile($customer);
        $data = $request->validate([
            'points' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'note' => ['required', 'string', 'max:190'],
        ], ['points.not_in' => 'Enter how many points to give, or a minus number to take.'], ['note' => 'reason']);

        Points::adjust($profile, (int) $data['points'], $data['note'], $request->user());
        $what = ($data['points'] > 0 ? 'Gave ' : 'Took ').abs((int) $data['points']).' points '.($data['points'] > 0 ? 'to ' : 'from ').$customer->name;
        $this->logger->log(ActivityEvent::PointsAdjusted, "{$what}: {$data['note']}.");

        return to_route('customers.show', $customer)->with('status', "{$what}.");
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $profile = $this->profile($customer);
        $companyId = $this->context->id();

        $data = $request->validate([
            'price_level_id' => ['nullable', 'integer', Rule::exists('price_levels', 'id')->where('company_id', $companyId)],
            'level_locked' => ['sometimes', 'boolean'],
            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')->where('company_id', $companyId)],
            'credit_limit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'credit_policy' => ['nullable', Rule::in(array_keys(Company::CREDIT_POLICIES))],
        ], ['credit_limit.decimal' => 'Use up to 2 decimal places.']);
        $lines = PriceLines::validated($request, $companyId, true);

        $levelBefore = $profile->price_level_id;
        $profile->fill($data);
        $changes = ChangeSummary::of($profile, [
            'price_level_id' => 'price level', 'level_locked' => 'level locked', 'payment_term_id' => 'payment term',
            'credit_limit' => 'credit limit', 'credit_policy' => 'over-limit orders',
        ], [
            'price_level_id' => fn ($v) => $v ? (string) PriceLevel::query()->whereKey($v)->value('name') : 'none',
            'level_locked' => ChangeSummary::yesNo(...),
            'payment_term_id' => fn ($v) => $v ? (string) PaymentTerm::query()->whereKey($v)->value('name') : 'company default',
            'credit_limit' => fn ($v) => $v === null || $v === '' ? 'no limit' : Money::format($v),
            'credit_policy' => fn ($v) => $v ? Company::CREDIT_POLICIES[$v] : 'company default',
        ]);
        $before = CustomerPrice::query()->where('company_id', $companyId)->where('customer_id', $customer->id)->count();

        DB::transaction(function () use ($profile, $lines, $customer, $companyId) {
            $profile->save();
            CustomerPrice::query()->where('company_id', $companyId)->where('customer_id', $customer->id)->delete();
            foreach ($lines as $line) {
                $price = new CustomerPrice($line + ['company_id' => $companyId]);
                $price->customer_id = $customer->id;
                $price->save();
            }
        });

        Tiers::announce($this->context->current(), $profile, $levelBefore);

        if (count($lines) !== $before) {
            $changes[] = 'special prices '.$before.' → '.count($lines);
        }
        $this->logger->log(ActivityEvent::CustomerPricingUpdated, "Saved prices and credit of {$customer->name} ({$profile->code})".($changes ? ': '.implode('; ', $changes) : '').'.');

        return to_route('customers.show', $customer)->with('status', 'Prices and credit saved.');
    }

    private function profile(Customer $customer): CustomerProfile
    {
        return CustomerProfile::query()->where('company_id', $this->context->id())->where('customer_id', $customer->id)->first() ?? abort(404);
    }
}

<?php

namespace App\Modules\Store\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Sales\Models\PromoCode;
use App\Modules\Sales\Support\DeliveryRules;
use App\Modules\Sales\Support\Distance;
use App\Modules\Sales\Support\OrderProgress;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\PriceRule;
use App\Modules\Sales\Support\Referrals;
use App\Modules\Store\Support\Shop;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Web store and cashier settings of the current company: delivery, points, cashier discount limit, promo codes and products on sale (shown on the promotions page).
 */
class StoreSettingsController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function edit(Request $request): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);

        return view('settings.store', [
            'company' => $this->context->current(),
            'canUpdate' => $request->user()->can('pricing.update'),
            'origin' => $origin = DeliveryRules::origin($this->context->current()),
            'categories' => ProductCategory::query()->forCurrentCompany()->orderBy('name')->pluck('name', 'id')->all(),
            'refundable' => Product::query()->forCurrentCompany()->where('active', true)->selectRaw('count(*) as total, coalesce(sum(refundable), 0) as yes')->toBase()->first(),
            'originKnown' => Distance::locate($origin) !== null,
            'freeDelivery' => DeliveryRules::summary($this->context->current()),
            'isStoreCompany' => in_array($this->context->current()->code, Shop::companyCodes(), true),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $data = $request->validate([
            'delivery_fee' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000'],
            'free_delivery_km' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'free_delivery_min_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'free_delivery_over' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'free_delivery_match' => ['required', Rule::in(array_keys(DeliveryRules::MATCH))],
            'delivery_from_suburb' => ['nullable', 'required_with:delivery_from_postcode', 'string', 'max:80'],
            'delivery_from_postcode' => ['nullable', 'required_with:delivery_from_suburb', 'digits:4', function ($attribute, $value, $fail) {
                if (! Distance::locate(['postcode' => $value])) {
                    $fail('We don’t know this postcode.');
                }
            }],
            'pos_max_discount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'order_making' => ['sometimes', 'required', Rule::in(array_keys(OrderProgress::MAKING))],
        ], [], [
            'free_delivery_km' => 'distance', 'free_delivery_min_qty' => 'quantity', 'free_delivery_over' => 'order amount', 'pos_max_discount' => 'cashier discount limit',
            'delivery_from_suburb' => 'suburb', 'delivery_from_postcode' => 'postcode',
        ]);

        $money = fn ($v) => $v === null || $v === '' ? '—' : Money::format((float) $v);
        $this->saveSettings($data, [
            'delivery_fee' => 'delivery fee', 'free_delivery_km' => 'free delivery within (km)', 'free_delivery_min_qty' => 'free delivery quantity', 'free_delivery_over' => 'free delivery from',
            'free_delivery_match' => 'free delivery needs', 'delivery_from_suburb' => 'deliveries start in', 'delivery_from_postcode' => 'starting postcode', 'pos_max_discount' => 'cashier discount limit',
            'order_making' => 'order step',
        ], ['delivery_fee' => $money, 'free_delivery_over' => $money, 'pos_max_discount' => fn ($v) => ((float) $v).'%', 'order_making' => fn ($v) => mb_strtolower(OrderProgress::MAKING[$v] ?? '—'), 'free_delivery_match' => fn ($v) => mb_strtolower(DeliveryRules::MATCH[$v] ?? '—')]);

        return to_route('settings.store')->with('status', 'Web store settings saved.');
    }

    /** Points customers get and spend: an empty value per dollar turns them off. */
    public function updatePoints(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $data = $request->validate([
            'points_signup' => ['required', 'integer', 'min:0', 'max:1000000'],
            'points_earn' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:10000'],
            'points_per_dollar' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'points_min_redeem' => ['required', 'integer', 'min:0', 'max:1000000'],
            'points_max_percent' => ['required', 'integer', 'min:1', 'max:100'],
        ], [], ['points_signup' => 'welcome points', 'points_earn' => 'points per $1 spent', 'points_per_dollar' => 'points for $1', 'points_min_redeem' => 'smallest number', 'points_max_percent' => 'share of the order']);

        $this->saveSettings($data, [
            'points_signup' => 'welcome points', 'points_earn' => 'points per $1 spent', 'points_per_dollar' => 'points for $1 off', 'points_min_redeem' => 'fewest points to use', 'points_max_percent' => 'most of an order points can pay',
        ], ['points_earn' => fn ($v) => (string) (float) $v, 'points_per_dollar' => fn ($v) => $v ? (string) $v : 'off', 'points_max_percent' => fn ($v) => $v.'%']);

        return to_route('settings.store')->with('status', 'Points settings saved.');
    }

    /** Whether customers can ask for a refund online, and the rules when they change their mind. */
    public function updateRefunds(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $data = $request->validate([
            'refunds_on' => ['nullable', 'boolean'], 'refund_photo' => ['nullable', 'boolean'],
            'refund_days' => ['required', 'integer', 'min:0', 'max:365'], 'refund_conditions' => ['nullable', 'string', 'max:2000'],
        ], [], ['refund_days' => 'days', 'refund_conditions' => 'conditions']);

        $this->saveSettings([
            'refunds_on' => (bool) ($data['refunds_on'] ?? false), 'refund_photo' => (bool) ($data['refund_photo'] ?? false),
            'refund_days' => (int) $data['refund_days'], 'refund_conditions' => $data['refund_conditions'] ?? null,
        ], ['refunds_on' => 'online refund requests', 'refund_days' => 'days to change their mind', 'refund_conditions' => 'refund conditions', 'refund_photo' => 'photo for damaged goods'], [
            'refunds_on' => ChangeSummary::yesNo(...), 'refund_photo' => ChangeSummary::yesNo(...), 'refund_conditions' => fn ($v) => Str::limit(str_replace(["\r", "\n"], ['', ' / '], (string) $v), 80) ?: 'none',
        ]);

        return to_route('settings.store')->with('status', 'Refund rules saved. They count for new orders.');
    }

    /** Sets a whole category, or every product, as refundable or not. */
    public function updateRefundable(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update') && $request->user()->can('products.update'), 403);
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where('company_id', $this->context->id())],
            'refundable' => ['required', 'boolean'],
        ]);
        $changed = Product::query()->forCurrentCompany()->when($data['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->where('refundable', ! $data['refundable'])->update(['refundable' => (bool) $data['refundable']]);
        $what = "{$changed} ".Str::plural('product', $changed).(($data['category_id'] ?? null) ? ' in '.ProductCategory::query()->whereKey($data['category_id'])->value('name') : '');
        $kind = $data['refundable'] ? 'refundable' : 'not refundable';
        if ($changed) {
            $this->logger->log(ActivityEvent::StoreSettingsSaved, "Made {$what} {$kind}.");
        }

        return to_route('settings.store')->with('status', $changed ? "{$what} ".($changed === 1 ? 'is' : 'are')." now {$kind}." : "Nothing to change: they were already {$kind}.");
    }

    /** Points for bringing in customers: on or off, and points per $1 for each level. */
    public function updateReferrals(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $company = $this->context->current();
        $fields = array_map(fn (int $level) => "level_{$level}", range(1, Referrals::MAX_LEVELS));
        $data = $request->validate(['referrals_on' => ['nullable', 'boolean']] + array_fill_keys($fields, ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000']),
            [], array_combine($fields, array_map(fn (int $level) => "level {$level}", range(1, Referrals::MAX_LEVELS))));

        $on = (bool) ($data['referrals_on'] ?? false);
        $rates = array_map(fn (string $field) => (float) ($data[$field] ?? 0), $fields);
        while ($rates && end($rates) <= 0) {
            array_pop($rates);
        }
        if ($on && ! Points::enabled($company)) {
            throw ValidationException::withMessages(['referrals_on' => 'Turn on points first: fill in “Points for $1 off” above and save it.']);
        }
        if ($on && ! $rates) {
            throw ValidationException::withMessages(['level_1' => 'Fill in the points for at least one level.']);
        }
        if ($on && array_sum($rates) + (float) $company->points_earn > (int) $company->points_per_dollar) {
            throw ValidationException::withMessages(['level_1' => 'Together with the buyer’s own points this gives away more than the order is worth.']);
        }

        $this->saveSettings(['referrals_on' => $on, 'referral_levels' => $rates], ['referrals_on' => 'referrals', 'referral_levels' => 'referral points per $1'], [
            'referrals_on' => fn ($v) => $v ? 'on' : 'off',
            'referral_levels' => fn ($v) => implode(' / ', is_string($v) ? (json_decode($v, true) ?? []) : ($v ?? [])) ?: 'none',
        ]);

        return to_route('settings.store')->with('status', $on ? 'Referrals are on.' : 'Referrals are off.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $labels
     * @param  array<string, callable>  $formats
     */
    private function saveSettings(array $data, array $labels, array $formats): void
    {
        $company = $this->context->current();
        $company->forceFill($data);
        $changes = ChangeSummary::of($company, $labels, $formats);
        $company->save();

        if ($changes) {
            $this->logger->log(ActivityEvent::StoreSettingsSaved, "Changed the web store settings of {$company->name}: ".implode('; ', $changes).'.');
        }
    }

    public function storePromo(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $promo = new PromoCode($this->validatedPromo($request));
        $promo->company_id = $this->context->id();
        $promo->active = true;
        $promo->save();
        $this->logger->log(ActivityEvent::PromoCodeSaved, "Added promo code {$promo->code} ({$promo->label()}).");

        return to_route('settings.promotions')->with('status', "Promo code {$promo->code} added.");
    }

    public function editPromo(Request $request, PromoCode $promo): View
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        abort_unless($promo->company_id === $this->context->id(), 404);

        return view('settings.promo', ['promo' => $promo]);
    }

    public function updatePromo(Request $request, PromoCode $promo): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        abort_unless($promo->company_id === $this->context->id(), 404);

        $promo->fill($this->validatedPromo($request, $promo));
        $changes = ChangeSummary::of($promo, ['code' => 'code', 'percent' => 'percent', 'min_subtotal' => 'minimum order', 'valid_from' => 'from', 'valid_until' => 'until', 'max_uses' => 'uses', 'active' => 'active'], [
            'active' => ChangeSummary::yesNo(...),
        ]);
        $original = $promo->getOriginal('code');
        $promo->save();
        $this->logger->log(ActivityEvent::PromoCodeSaved, $changes ? "Updated promo code {$original}: ".implode('; ', $changes).'.' : "Saved promo code {$original} with no changes.");

        return to_route('settings.promotions')->with('status', "Promo code {$promo->code} saved.");
    }

    /**
     * Put a product on sale, or change its sale: a percentage off its price, charged at checkout, between two dates.
     */
    public function storeSale(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('company_id', $this->context->id())],
            'sale_percent' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:90'],
            'sale_starts_on' => ['nullable', 'date'],
            'sale_ends_on' => ['nullable', 'date', 'after_or_equal:today', 'after_or_equal:sale_starts_on'],
        ], [], ['product_id' => 'product', 'sale_percent' => 'discount', 'sale_starts_on' => 'start', 'sale_ends_on' => 'last day']);

        $product = Product::query()->findOrFail($data['product_id']);
        $was = $product->sale_percent !== null;
        $product->forceFill(collect($data)->except('product_id')->all())->save();
        $until = $product->sale_ends_on ? ' until '.$product->sale_ends_on->format('j M Y') : '';
        $this->logger->log(ActivityEvent::StoreSettingsSaved, ($was ? 'Changed the sale on ' : 'Put ')."{$product->name}".($was ? ' to ' : ' on sale at ').PriceRule::percent($product->sale_percent)." off{$until}.");

        return to_route('settings.promotions')->with('status', "{$product->name} is on sale.");
    }

    public function destroySale(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        abort_unless($product->company_id === $this->context->id(), 404);
        $product->forceFill(['sale_percent' => null, 'sale_starts_on' => null, 'sale_ends_on' => null])->save();
        $this->logger->log(ActivityEvent::StoreSettingsSaved, "Ended the sale on {$product->name}.");

        return to_route('settings.promotions')->with('status', "The sale on {$product->name} has ended.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPromo(Request $request, ?PromoCode $editing = null): array
    {
        $request->merge(['code' => PromoCode::normalise((string) $request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promo_codes')->where('company_id', $this->context->id())->ignore($editing)],
            'description' => ['nullable', 'string', 'max:120'],
            'percent' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:50'],
            'min_subtotal' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'active' => [$editing ? 'required' : 'exclude', 'boolean'],
        ], [
            'code.regex' => 'Use letters, numbers, - or _ only.',
            'code.unique' => 'Another promo code already uses this code.',
        ], ['percent' => 'discount', 'min_subtotal' => 'minimum order']);

        if ($editing) {
            $data['active'] = (bool) $data['active'];
        }

        return $data;
    }
}

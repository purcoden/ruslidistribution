<?php

namespace App\Modules\Store\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Sales\Models\PromoCode;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Web store and cashier settings of the current company: delivery fee, cashier discount limit and promo codes.
 */
class StoreSettingsController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function edit(Request $request): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);

        return view('settings.store', [
            'company' => $this->context->current(),
            'promos' => PromoCode::query()->where('company_id', $this->context->id())->orderByDesc('active')->orderByDesc('id')->get(),
            'canUpdate' => $request->user()->can('pricing.update'),
            'isStoreCompany' => in_array($this->context->current()->code, [config('store.company'), config('store.furniture.company')], true),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $data = $request->validate([
            'delivery_fee' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000'],
            'free_delivery_over' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000'],
            'pos_max_discount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ], [], ['free_delivery_over' => 'free delivery from', 'pos_max_discount' => 'cashier discount limit']);

        $company = $this->context->current();
        $company->forceFill($data);
        $money = fn ($v) => $v === null || $v === '' ? '—' : Money::format((float) $v);
        $changes = ChangeSummary::of($company, ['delivery_fee' => 'delivery fee', 'free_delivery_over' => 'free delivery from', 'pos_max_discount' => 'cashier discount limit'], [
            'delivery_fee' => $money, 'free_delivery_over' => $money, 'pos_max_discount' => fn ($v) => ((float) $v).'%',
        ]);
        $company->save();

        if ($changes) {
            $this->logger->log(ActivityEvent::StoreSettingsSaved, "Changed the web store settings of {$company->name}: ".implode('; ', $changes).'.');
        }

        return to_route('settings.store')->with('status', 'Web store settings saved.');
    }

    public function storePromo(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $promo = new PromoCode($this->validatedPromo($request));
        $promo->company_id = $this->context->id();
        $promo->active = true;
        $promo->save();
        $this->logger->log(ActivityEvent::PromoCodeSaved, "Added promo code {$promo->code} ({$promo->label()}).");

        return to_route('settings.store')->with('status', "Promo code {$promo->code} added.");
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

        return to_route('settings.store')->with('status', "Promo code {$promo->code} saved.");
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

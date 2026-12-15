@extends('layouts.app')

@section('title', 'Settings')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Each company keeps its own settings.</p>
    </header>

    <x-section-tabs group="settings" active="settings.company" />

    <section class="rounded-xl border border-line bg-white" aria-labelledby="details-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="details-title" class="font-semibold">Business details</h2>
            <p class="text-sm text-muted">Printed on purchase orders and other documents.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.company.details') }}" class="grid gap-4 p-5 sm:grid-cols-2" data-no-confirm data-loading-text="Saving…" data-error-title="Check the details">
                @csrf @method('PUT')
                <x-field name="name" label="Trading name" required :value="$company->name" maxlength="120" />
                <x-field name="legal_name" label="Legal entity name" :value="$company->legal_name" maxlength="190" hint="As shown on ABN Lookup." />
                <x-field name="abn" label="ABN" :value="$company->formattedAbn()" inputmode="numeric" maxlength="20" autocomplete="off" hint="11 digits. Spaces are fine." />
                <x-field name="phone" label="Phone" type="tel" :value="$company->phone" maxlength="30" autocomplete="tel" />
                <x-field name="email" label="Email" type="email" :value="$company->email" maxlength="190" autocomplete="email" class="sm:col-span-2" />
                <x-field name="address_line" label="Street address" :value="$company->address_line" maxlength="190" autocomplete="address-line1" class="sm:col-span-2" />
                <div class="grid grid-cols-2 gap-4 sm:col-span-2 sm:grid-cols-[1fr_7rem_7rem]">
                    <x-field name="suburb" label="Suburb" :value="$company->suburb" maxlength="80" autocomplete="address-level2" class="col-span-2 sm:col-span-1" />
                    <x-select name="state" label="State" :options="$states" :value="$company->state" placeholder="—" autocomplete="address-level1" />
                    <x-field name="postcode" label="Postcode" :value="$company->postcode" inputmode="numeric" maxlength="4" autocomplete="postal-code" />
                </div>
                <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save details</button></div>
            </form>
        @else
            <dl class="divide-y divide-line px-5 text-sm">
                @foreach ([
                    'Trading name' => $company->name,
                    'Legal entity name' => $company->legal_name,
                    'ABN' => $company->formattedAbn(),
                    'Phone' => $company->phone,
                    'Email' => $company->email,
                    'Address' => implode(', ', $company->addressLines()),
                ] as $label => $value)
                    <div class="flex justify-between gap-4 py-3"><dt class="text-muted">{{ $label }}</dt><dd class="text-right">{{ filled($value) ? $value : '—' }}</dd></div>
                @endforeach
            </dl>
        @endif
    </section>

    <section class="rounded-xl border border-line bg-white" aria-labelledby="gst-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="gst-title" class="font-semibold">GST</h2>
            <p class="text-sm text-muted">How {{ $company->name }} charges and shows GST.</p>
        </div>
        @if ($company->gst_registered && blank($company->abn))
            <p class="mx-5 mt-4 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2.5 text-sm text-amber-900" role="status">Add the ABN under Business details. Tax invoices from a GST-registered business must show it.</p>
        @endif
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.company.gst') }}" x-data="{ registered: @js($company->gst_registered) }" class="flex flex-col px-5 pb-5 pt-1"
                  data-confirm-title="Save GST settings?" data-confirm-message="New prices and documents follow these settings." data-confirm-ok="Save" data-loading-text="Saving…">
                @csrf @method('PUT')
                <label class="flex items-center justify-between gap-4 border-b border-line py-3.5">
                    <span>
                        <span class="block text-sm font-medium">Registered for GST</span>
                        <span class="block text-[13px] text-muted">Off: documents show no GST and tax codes are ignored.</span>
                    </span>
                    <input type="hidden" name="gst_registered" value="0">
                    <input type="checkbox" name="gst_registered" value="1" class="switch" x-model="registered">
                </label>
                <label x-show="registered" class="flex items-center justify-between gap-4 py-3.5">
                    <span>
                        <span class="block text-sm font-medium">Prices include GST</span>
                        <span class="block text-[13px] text-muted">On: prices are entered and shown with GST, as in a shop. Off: prices exclude GST, as on a trade price list.</span>
                    </span>
                    <input type="hidden" name="prices_include_gst" value="0">
                    @if ($pricesLocked)<input type="hidden" name="prices_include_gst" value="{{ (int) $company->prices_include_gst }}">@endif
                    <input type="checkbox" name="prices_include_gst" value="1" class="switch" @checked($company->prices_include_gst) @disabled($pricesLocked)>
                </label>
                @if ($pricesLocked)<p x-show="registered" class="-mt-1 pb-2 text-[13px] text-muted">Locked because products already have prices. Changing it would shift every price by the GST.</p>@endif
                <div class="pt-3"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save GST settings</button></div>
            </form>
        @else
            <dl class="divide-y divide-line px-5 text-sm">
                <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Registered for GST</dt><dd>{{ $company->gst_registered ? 'Yes' : 'No' }}</dd></div>
                @if ($company->gst_registered)
                    <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Prices include GST</dt><dd>{{ $company->prices_include_gst ? 'Yes' : 'No' }}</dd></div>
                @endif
            </dl>
        @endif
    </section>

    <section class="rounded-xl border border-line bg-white" aria-labelledby="products-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="products-title" class="font-semibold">Products</h2>
            <p class="text-sm text-muted">Defaults for new products. Each product can still be changed.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.company.products') }}" class="flex flex-col px-5 pb-5 pt-1" data-no-confirm data-loading-text="Saving…">
                @csrf @method('PUT')
                <label class="flex items-center justify-between gap-4 py-3.5">
                    <span>
                        <span class="block text-sm font-medium">Track batch & expiry for new products</span>
                        <span class="block text-[13px] text-muted">Usual for food and groceries. Furniture usually doesn't need it.</span>
                    </span>
                    <input type="hidden" name="track_expiry_default" value="0">
                    <input type="checkbox" name="track_expiry_default" value="1" class="switch" @checked($company->track_expiry_default)>
                </label>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save product settings</button></div>
            </form>
        @else
            <dl class="px-5 text-sm">
                <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Track expiry for new products</dt><dd>{{ $company->track_expiry_default ? 'Yes' : 'No' }}</dd></div>
            </dl>
        @endif
    </section>
    <section class="rounded-xl border border-line bg-white" aria-labelledby="stock-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="stock-title" class="font-semibold">Documents & approvals</h2>
            <p class="text-sm text-muted">Numbers run without gaps per company, document type and year.</p>
        </div>
        @php($prefix = $company->document_prefix ?: $company->code)
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.company.stock') }}" class="grid gap-4 p-5 sm:grid-cols-2" x-data="{ prefix: @js(old('document_prefix', $company->document_prefix)) }" data-no-confirm data-loading-text="Saving…" data-error-title="Check the settings">
                @csrf @method('PUT')
                <div class="flex flex-col gap-1.5">
                    <x-field name="document_prefix" label="Document prefix" x-model="prefix" maxlength="10" autocomplete="off" :placeholder="$company->code" />
                    <p class="text-xs text-muted">Example: <span class="font-mono" x-text="`${(prefix || @js($company->code)).toUpperCase()}-PO-{{ now()->year }}-00001`">{{ $prefix }}-PO-{{ now()->year }}-00001</span></p>
                </div>
                <x-field name="adjustment_approval_limit" label="Adjustments need approval above ($)" type="number" min="0" step="1" inputmode="decimal"
                         :value="(float) $company->adjustment_approval_limit" hint="Value at cost. 0 = never needs approval." />
                <x-field name="po_approval_limit" label="Purchase orders need approval above ($)" type="number" min="0" step="1" inputmode="decimal"
                         :value="(float) $company->po_approval_limit" hint="Order total in AUD, including GST. 0 = never needs approval." />
                <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button></div>
            </form>
        @else
            <dl class="px-5 text-sm">
                <div class="flex justify-between gap-4 border-b border-line py-3"><dt class="text-muted">Document prefix</dt><dd class="font-mono">{{ $prefix }}</dd></div>
                <div class="flex justify-between gap-4 border-b border-line py-3"><dt class="text-muted">Purchase order approval above</dt><dd>{{ (float) $company->po_approval_limit > 0 ? \App\Support\Money::format($company->po_approval_limit) : 'Never' }}</dd></div>
                <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Adjustment approval above</dt><dd>{{ (float) $company->adjustment_approval_limit > 0 ? \App\Support\Money::format($company->adjustment_approval_limit) : 'Never' }}</dd></div>
            </dl>
        @endif
    </section>
</div>
@endsection

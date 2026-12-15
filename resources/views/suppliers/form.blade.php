@extends('layouts.app')

@php($editing = $supplier !== null)
@section('title', $editing ? 'Edit '.$supplier->name : 'Add supplier')

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <a href="{{ route('suppliers.index') }}" class="text-sm text-muted underline">← Suppliers</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? $supplier->name : 'Add supplier' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('suppliers.update', $supplier) : route('suppliers.store') }}" x-data="{ country: @js(old('country', $supplier?->country ?? 'AU')) }"
          class="flex flex-col gap-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the supplier">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5">
            <div class="grid gap-4 sm:grid-cols-[1fr_9rem]">
                <x-field name="name" label="Business name" required :value="$supplier?->name" maxlength="190" />
                <x-field name="code" label="Code" :value="$supplier?->code" maxlength="20" autocapitalize="characters" spellcheck="false" :placeholder="$editing ? null : $nextCode" :hint="$editing ? null : 'Blank: '.$nextCode" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select name="country" label="Country" required :options="$countries" :value="$supplier?->country ?? 'AU'" x-model="country" />
                <x-select name="currency" label="Buys in" required :options="$currencies" :value="$supplier?->currency ?? 'AUD'" hint="Currency of their invoices." />
            </div>
            <div x-show="country === 'AU'">
                <x-field name="abn" label="ABN" :value="$supplier?->formattedAbn()" inputmode="numeric" maxlength="20" autocomplete="off" x-bind:disabled="country !== 'AU'" hint="Needed to claim GST credits on their invoices." />
            </div>
            <x-field name="payment_terms_days" label="Payment terms (days)" type="number" required :value="$supplier?->payment_terms_days ?? 30" min="0" max="365" inputmode="numeric" hint="0 means payment on order." />
        </section>

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="contact-title">
            <h2 id="contact-title" class="font-semibold">Contact</h2>
            <x-field name="contact_name" label="Contact person" :value="$supplier?->contact_name" maxlength="120" autocomplete="off" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="email" label="Email" type="email" :value="$supplier?->email" maxlength="190" autocomplete="off" hint="Purchase orders go here." />
                <x-field name="phone" label="Phone" type="tel" :value="$supplier?->phone" maxlength="40" autocomplete="off" />
            </div>
            <x-field name="address_line" label="Street address" :value="$supplier?->address_line" maxlength="190" autocomplete="off" />
            <div class="grid grid-cols-[1fr_6rem_6rem] gap-3">
                <x-field name="city" label="Suburb / city" :value="$supplier?->city" maxlength="100" autocomplete="off" />
                <div x-show="country === 'AU'"><x-select name="state" label="State" placeholder="—" :options="$states" :value="$supplier?->state" x-bind:disabled="country !== 'AU'" /></div>
                <div x-show="country !== 'AU'" x-cloak class="flex flex-col gap-1.5">
                    <label for="region" class="text-sm font-medium">Region</label>
                    <input id="region" name="state" value="{{ old('state', $supplier?->state) }}" maxlength="60" :disabled="country === 'AU'" class="h-11 rounded-lg border border-line bg-white px-3 text-base focus:border-brand-600 focus:ring-0">
                </div>
                <x-field name="postcode" label="Postcode" :value="$supplier?->postcode" maxlength="12" autocomplete="off" />
            </div>
            <x-textarea name="notes" label="Notes" :value="$supplier?->notes" rows="3" maxlength="2000" />
            @if ($editing)
                <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
                    <span>
                        <span class="block text-sm font-medium">Active</span>
                        <span class="block text-[13px] text-muted">Inactive suppliers can't be chosen on new purchase orders.</span>
                    </span>
                    <input type="hidden" name="active" value="0">
                    <input type="checkbox" name="active" value="1" class="switch" @checked($supplier->active)>
                </label>
            @endif
        </section>

        <div><button class="min-h-11 rounded-lg bg-brand-600 px-6 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add supplier' }}</button></div>
    </form>
</div>
@endsection

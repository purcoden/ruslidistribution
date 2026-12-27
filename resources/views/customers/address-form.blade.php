@extends('layouts.app')

@php($editing = $address !== null)
@section('title', $editing ? 'Edit address' : 'Add address')

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('customers.show', $customer) }}" class="text-sm text-muted underline">← {{ $customer->name }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Edit address' : 'Add address' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('customers.addresses.update', [$customer, $address]) : route('customers.addresses.store', $customer) }}"
          class="grid gap-4 rounded-xl border border-line bg-white p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the address">
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-field name="label" label="Label" :value="$address?->label" maxlength="40" placeholder="e.g. Shop, Warehouse, Home" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="recipient" label="Recipient" required :value="$address?->recipient ?? ($customer->contact_name ?: $customer->name)" maxlength="120" />
            <x-field name="phone" label="Phone" type="tel" :value="$address?->phone ?? $customer->phone" maxlength="30" />
        </div>
        <x-field name="email" label="Email" type="email" :value="$address?->email" maxlength="190" />
        <x-field name="address_line" label="Street address" required :value="$address?->address_line" maxlength="190" autocomplete="off" />
        <div class="grid grid-cols-[1fr_6rem_6rem] gap-3">
            <x-field name="suburb" label="Suburb" required :value="$address?->suburb" maxlength="100" autocomplete="off" />
            <x-select name="state" label="State" required placeholder="—" :options="$states" :value="$address?->state" />
            <x-field name="postcode" label="Postcode" required :value="$address?->postcode" maxlength="4" inputmode="numeric" autocomplete="off" />
        </div>
        <x-textarea name="instructions" label="Delivery instructions" :value="$address?->instructions" rows="2" maxlength="255" placeholder="e.g. Use the rear loading dock" />
        @unless ($address?->is_default)
            <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
                <span class="text-sm font-medium">Default delivery address</span>
                <input type="hidden" name="is_default" value="0">
                <input type="checkbox" name="is_default" value="1" class="switch">
            </label>
        @endunless
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-6 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add address' }}</button></div>
    </form>
</div>
@endsection

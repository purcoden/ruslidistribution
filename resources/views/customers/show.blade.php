@extends('layouts.app')

@php
    use App\Modules\Customers\Models\Customer;
    use App\Modules\Customers\Models\CustomerProfile;
@endphp
@section('title', $customer->name)

@section('content')
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('customers.index') }}" class="text-sm text-muted underline">← Customers</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $customer->name }}</h1>
            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted">
                <span class="font-mono">{{ $profile->code }}</span><span aria-hidden="true">·</span><span>{{ Customer::TYPES[$customer->type] }}</span>
                @if ($profile->status !== 'active')<x-status :tone="$profile->statusTone()">{{ CustomerProfile::STATUSES[$profile->status] }}</x-status>@endif
            </p>
        </div>
        <div class="flex gap-2">
            @can('orders.create')<a href="{{ route('sales.orders.create', ['customer' => $customer->id]) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">New order</a>@endcan
            @if ($canUpdate)<a href="{{ route('customers.edit', $customer) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Edit</a>@endif
            @if ($canDelete)
                <form method="POST" action="{{ route('customers.destroy', $customer) }}" data-confirm-title="Remove {{ e($customer->name) }} from {{ e($activeCompany->name) }}?"
                      data-confirm-message="{{ $otherCompanies ? 'Their account stays for the other stores of the group.' : 'They are not a customer anywhere else, so their details are deleted.' }}" data-confirm-ok="Remove" data-danger data-loading-text="Removing…">
                    @csrf @method('DELETE')
                    <button class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-canvas">Remove</button>
                </form>
            @endif
        </div>
    </header>

    <div class="grid gap-5 lg:grid-cols-[1fr_1.2fr]">
        <section class="rounded-xl border border-line bg-white p-5" aria-labelledby="details-title">
            <h2 id="details-title" class="mb-3 font-semibold">Details</h2>
            <dl class="grid gap-3 text-sm">
                @if ($customer->contact_name)<div><dt class="text-xs text-muted">Contact</dt><dd class="font-medium">{{ $customer->contact_name }}</dd></div>@endif
                <div><dt class="text-xs text-muted">Email</dt><dd class="font-medium">@if ($customer->email)<a href="mailto:{{ $customer->email }}" class="underline">{{ $customer->email }}</a>@else — @endif</dd></div>
                <div><dt class="text-xs text-muted">Phone</dt><dd class="font-medium">@if ($customer->phone)<a href="tel:{{ $customer->phone_digits }}" class="underline">{{ $customer->phone }}</a>@else — @endif</dd></div>
                @if ($customer->abn)<div><dt class="text-xs text-muted">ABN</dt><dd class="font-medium">{{ $customer->formattedAbn() }}</dd></div>@endif
                @if ($profile->notes)<div><dt class="text-xs text-muted">Notes</dt><dd class="whitespace-pre-line">{{ $profile->notes }}</dd></div>@endif
                <div><dt class="text-xs text-muted">Customer since</dt><dd class="font-medium">{{ $profile->created_at->format('j M Y') }}@if ($otherCompanies) · also shops at {{ $otherCompanies }} other {{ Str::plural('store', $otherCompanies) }}@endif</dd></div>
            </dl>
        </section>

        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="addresses-title">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                <h2 id="addresses-title" class="font-semibold">Delivery addresses</h2>
                @if ($canUpdate)<a href="{{ route('customers.addresses.create', $customer) }}" class="flex min-h-10 items-center text-sm font-semibold text-brand-700">+ Add</a>@endif
            </div>
            @if ($addresses->isEmpty())
                <p class="px-5 py-8 text-center text-sm text-muted">No addresses yet.</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($addresses as $address)
                        <x-mobile-card :href="$canUpdate ? route('customers.addresses.edit', [$customer, $address]) : null" :title="$address->label ?: $address->recipient"
                                       :subtitle="$address->oneLine()" :status="$address->is_default ? 'Default' : null" tone="info"
                                       :meta="[$address->label ? $address->recipient : null, $address->phone, $address->instructions]">
                            @if ($canUpdate)
                                <x-slot:more>
                                    <x-action-sheet.item :href="route('customers.addresses.edit', [$customer, $address])">Edit</x-action-sheet.item>
                                    @unless ($address->is_default)
                                        <form method="POST" action="{{ route('customers.addresses.default', [$customer, $address]) }}" data-no-confirm data-loading-text="Saving…">@csrf<x-action-sheet.item>Make default</x-action-sheet.item></form>
                                    @endunless
                                    <form method="POST" action="{{ route('customers.addresses.destroy', [$customer, $address]) }}" data-confirm-title="Delete this address?" data-confirm-ok="Delete" data-danger>@csrf @method('DELETE')<x-action-sheet.item danger>Delete</x-action-sheet.item></form>
                                </x-slot:more>
                            @endif
                        </x-mobile-card>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
    @if ($pricing)
        <section class="rounded-xl border border-line bg-white" aria-labelledby="credit-title">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                <h2 id="credit-title" class="font-semibold">Prices & credit</h2>
                @can('pricing.update')<a href="{{ route('customers.pricing.edit', $customer) }}" class="flex min-h-10 items-center text-sm font-semibold text-brand-700">Edit</a>@endcan
            </div>
            <dl class="grid grid-cols-2 gap-4 p-5 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-muted">Price level</dt><dd class="font-medium">{{ $profile->priceLevel?->name ?? 'Base prices' }}@if ($profile->priceLevel && ! $profile->priceLevel->active) <span class="text-muted">(inactive)</span>@endif</dd></div>
                <div><dt class="text-xs text-muted">Payment term</dt><dd class="font-medium">{{ $pricing['term']?->name ?? '—' }}@unless ($profile->payment_term_id) <span class="text-muted">(default)</span>@endunless</dd></div>
                <div><dt class="text-xs text-muted">Credit limit</dt><dd class="font-medium tabular-nums">{{ $profile->credit_limit !== null ? \App\Support\Money::format($profile->credit_limit) : 'No limit' }}</dd></div>
                <div><dt class="text-xs text-muted">Over the limit</dt><dd class="font-medium">{{ CustomerProfile::creditPolicyLabel($profile, $activeCompany) }}</dd></div>
                <div class="col-span-2 sm:col-span-4"><dt class="text-xs text-muted">Special prices</dt><dd class="font-medium">{{ $pricing['special'] ? $pricing['special'].' '.Str::plural('item', $pricing['special']) : 'None' }}</dd></div>
            </dl>
        </section>
    @endif
    <p class="text-xs text-muted">Orders and invoices for this customer appear here from the sales stage.</p>
</div>
@endsection

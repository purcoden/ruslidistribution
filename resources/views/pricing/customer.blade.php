@extends('layouts.app')

@php
    use App\Modules\Organization\Models\Company;
@endphp
@section('title', 'Prices & credit · '.$customer->name)

@section('content')
<form method="POST" action="{{ route('customers.pricing.update', $customer) }}" class="mx-auto flex max-w-3xl flex-col gap-5 pb-24" data-no-confirm data-loading-text="Saving…" data-error-title="Check the details">
    @csrf @method('PUT')
    <header>
        <a href="{{ route('customers.show', $customer) }}" class="text-sm text-muted underline">← {{ $customer->name }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Prices & credit</h1>
        <p class="text-muted">{{ $customer->name }} · <span class="font-mono">{{ $profile->code }}</span> at {{ $company->name }}</p>
    </header>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2" aria-labelledby="terms-title">
        <h2 id="terms-title" class="font-semibold sm:col-span-2">Terms</h2>
        <x-select name="price_level_id" label="Price level" :options="$levels->mapWithKeys(fn ($l) => [$l->id => $l->name.' · '.$l->ruleLabel().($l->active ? '' : ' (inactive)')])"
                  :value="$profile->price_level_id" placeholder="None · base prices" />
        <x-select name="payment_term_id" label="Payment term" :options="$terms->pluck('name', 'id')" :value="$profile->payment_term_id"
                  :placeholder="'Company default'.($defaultTerm ? ' · '.$defaultTerm->name : '')" />
        <x-field name="credit_limit" label="Credit limit ($)" type="number" min="0" step="1" inputmode="decimal" :value="$profile->credit_limit !== null ? (float) $profile->credit_limit : null"
                 placeholder="No limit" hint="Unpaid invoices plus open orders, including GST. Leave empty for no limit; 0 means every order is checked." />
        <x-select name="credit_policy" label="Over the limit or overdue" :options="Company::CREDIT_POLICIES" :value="$profile->credit_policy"
                  :placeholder="'Company default · '.(Company::CREDIT_POLICIES[$company->credit_policy] ?? '')" />
        @if ($tiers)
            <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5 sm:col-span-2">
                <span>
                    <span class="block text-sm font-medium">Lock this price level</span>
                    <span class="block text-[13px] text-muted">When on, the customer stays on it whatever they buy. When off, they can move up by themselves.</span>
                </span>
                <input type="hidden" name="level_locked" value="0">
                <input type="checkbox" name="level_locked" value="1" class="switch" @checked(old('level_locked', $profile->level_locked))>
            </label>
        @endif
    </section>

    @include('pricing._lines', [
        'title' => 'Special prices',
        'intro' => 'Only for this customer, and they win over the level. Leave “Until” empty for no end date.',
        'empty' => 'No special prices. This customer gets their level’s prices.',
        'dated' => true,
        'readonly' => false,
    ])

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl justify-end">
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button>
        </div>
    </div>
</form>
@endsection

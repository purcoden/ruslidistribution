@extends('layouts.app')

@php
    use App\Modules\Customers\Models\Customer;
    use App\Modules\Customers\Models\CustomerProfile;
    $editing = $customer !== null;
@endphp
@section('title', $editing ? 'Edit '.$customer->name : 'Add customer')

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <a href="{{ $editing ? route('customers.show', $customer) : route('customers.index') }}" class="text-sm text-muted underline">← {{ $editing ? $customer->name : 'Customers' }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Edit customer' : 'Add customer' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('customers.update', $customer) : route('customers.store') }}" class="flex flex-col gap-5"
          x-data="{ type: @js(old('type', $customer?->type ?? 'individual')) }" data-no-confirm data-loading-text="Saving…" data-error-title="Check the customer">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5" x-data="customerLookup(@js(route('customers.lookup')), @js($customer?->id))" aria-labelledby="shared-title">
            <div>
                <h2 id="shared-title" class="font-semibold">Customer</h2>
                @if ($editing && ($otherCompanies ?? 0) > 0)
                    <p class="text-[13px] text-amber-800">Also a customer of {{ $otherCompanies }} other {{ Str::plural('company', $otherCompanies) }} in the group. Changes here show there too.</p>
                @else
                    <p class="text-sm text-muted">Shared across the group's stores.</p>
                @endif
            </div>

            <fieldset>
                <legend class="sr-only">Type</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (Customer::TYPES as $value => $label)
                        <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border px-3 text-sm" :class="type === '{{ $value }}' ? 'border-brand-600 bg-brand-50 font-semibold' : 'border-line'">
                            <input type="radio" name="type" value="{{ $value }}" x-model="type" class="text-brand-600 focus:ring-brand-600"> {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <x-field name="name" x-bind:placeholder="type === 'business' ? 'e.g. Sunrise Grocers Pty Ltd' : ''" label="Name" required :value="$customer?->name" maxlength="190" autocomplete="off" />
            <div x-show="type === 'business'" class="grid gap-4 sm:grid-cols-2">
                <x-field name="contact_name" label="Contact person" :value="$customer?->contact_name" maxlength="120" autocomplete="off" />
                <x-field name="abn" label="ABN" :value="$customer?->formattedAbn()" inputmode="numeric" maxlength="20" autocomplete="off" x-on:input="check()" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="email" label="Email" type="email" :value="$customer?->email" maxlength="190" autocomplete="off" x-on:input="check()" :hint="$customer?->isGuest() ? 'Ordered as a guest with '.$customer->guest_email.'. Our emails go there while this is empty.' : 'Used to sign in to the online shops.'" />
                <x-field name="phone" label="Phone" type="tel" :value="$customer?->phone" maxlength="30" autocomplete="off" x-on:input="check()" />
            </div>

            <div x-show="matches.length" x-cloak class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="status" aria-live="polite">
                <p class="font-semibold">Already a customer?</p>
                <ul class="mt-1.5 grid gap-2">
                    <template x-for="m in matches" :key="m.id">
                        <li class="flex flex-wrap items-center justify-between gap-2">
                            <span><span class="font-medium" x-text="m.name"></span> <span class="text-amber-800" x-text="`· same ${m.match}`"></span></span>
                            <a x-show="m.url" :href="m.url" class="font-semibold underline">Open</a>
                            @unless ($editing)
                                <button type="submit" x-show="m.attach" :formaction="m.attach" formnovalidate
                                        class="min-h-9 rounded-lg bg-amber-900 px-3 text-xs font-semibold text-white">Add to {{ $activeCompany->name }}</button>
                            @endunless
                        </li>
                    </template>
                </ul>
            </div>
        </section>

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="profile-title">
            <div>
                <h2 id="profile-title" class="font-semibold">At {{ $activeCompany->name }}</h2>
                <p class="text-sm text-muted">Only this company sees these.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="code" label="Customer code" :value="$profile?->code" maxlength="20" autocapitalize="characters" spellcheck="false" :placeholder="$nextCode" :hint="$editing ? null : 'Blank: '.$nextCode" />
                @if ($editing)
                    <x-select name="status" label="Status" :options="CustomerProfile::STATUSES" :value="$profile->status" hint="On hold: new orders need approval. Blocked: no new orders." />
                @endif
            </div>
            <x-textarea name="notes" label="Notes" :value="$profile?->notes" rows="3" maxlength="2000" hint="E.g. delivery days or how they like to be contacted." />
        </section>

        <div><button class="min-h-11 rounded-lg bg-brand-600 px-6 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add customer' }}</button></div>
    </form>
</div>
@endsection

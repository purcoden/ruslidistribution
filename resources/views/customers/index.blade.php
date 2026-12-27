@extends('layouts.app')

@section('title', 'Customers')

@section('content')
@php
    use App\Modules\Customers\Models\Customer;
    $filtered = collect($filters)->filter()->isNotEmpty();
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Customers</h1>
            <p class="text-muted">Customers of {{ $activeCompany->name }}. One customer account works across the group's stores.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('customers.accounts.index') }}" class="flex min-h-11 items-center gap-2 rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">
                Web logins
                @if ($pendingLogins)<span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{{ $pendingLogins }} to approve</span>@endif
            </a>
            @can('pricing.view')
                <a href="{{ route('customers.referrals.index') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Referrals</a>
            @endcan
        @if ($canCreate)
            @can('imports.create')
                <a href="{{ route('imports.show', 'customers') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Import</a>
            @endcan
            <a href="{{ route('customers.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add customer
            </a>
        @endif
        </div>
    </header>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Customer list">
        @php($chips = array_filter([
            'type' => $filters['type'] ? Customer::TYPES[$filters['type']] : null,
            'status' => $filters['status'] ? \App\Modules\Customers\Models\CustomerProfile::STATUSES[$filters['status']] : null,
        ]))
        <x-filter-sheet :clear-url="route('customers.index')" :chips="$chips" :searching="filled($filters['q'])" class="border-b border-line p-3 lg:grid-cols-[1fr_10rem_10rem_auto]">
            <x-slot:search>
                <label for="q" class="mb-1.5 block text-sm font-medium max-lg:sr-only">Search</label>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input id="q" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Name, code, email, phone or ABN" class="h-11 w-full rounded-lg border border-line bg-white pl-9 pr-3 focus:border-brand-600 focus:ring-0">
                </div>
            </x-slot:search>
            <x-select name="type" label="Type" placeholder="Any type" :options="Customer::TYPES" :value="$filters['type']" />
            <x-select name="status" label="Status" placeholder="Any status" :options="\App\Modules\Customers\Models\CustomerProfile::STATUSES" :value="$filters['status']" />
        </x-filter-sheet>

        @if ($profiles->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ $filtered ? 'No customers match your filters' : 'No customers yet' }}</p>
                <p class="text-sm text-muted">{{ $filtered ? 'Try a different search or filter.' : 'Add a customer, or they appear here when they order online.' }}</p>
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Customer</th>
                            <th class="px-4 py-2.5 font-semibold">Code</th>
                            <th class="px-4 py-2.5 font-semibold">Contact</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                            <th class="px-4 py-2.5 font-semibold">Web login</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($profiles as $profile)
                            @php($c = $profile->customer)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-3">
                                    <a href="{{ route('customers.show', $c) }}" class="font-semibold hover:underline">{{ $c->name }}</a>
                                    <div class="text-xs text-muted">{{ Customer::TYPES[$c->type] }}@if ($c->contact_name) · {{ $c->contact_name }}@endif @if ($c->abn) · ABN {{ $c->formattedAbn() }}@endif</div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $profile->code }}</td>
                                <td class="px-4 py-3"><div>{{ $c->contactEmail() ?? '—' }}</div><div class="text-xs text-muted">{{ $c->phone }}</div></td>
                                <td class="px-4 py-3"><x-status :tone="$profile->statusTone()">{{ \App\Modules\Customers\Models\CustomerProfile::STATUSES[$profile->status] }}</x-status></td>
                                <td class="px-4 py-3">
                                    @if ($login = $c->webAccounts->first())
                                        <x-status :tone="$login->statusTone()">{{ $login::STATUSES[$login->status] }}</x-status>
                                    @else
                                        <span class="text-muted">{{ $c->isGuest() ? 'Guest' : '—' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="customer-cards" label="Customers" :paginator="$profiles">
                @foreach ($profiles as $profile)
                    @php($c = $profile->customer)
                    @php($login = $c->webAccounts->first())
                    <x-mobile-card :href="route('customers.show', $c)" :title="$c->name" :subtitle="$c->contactEmail() ?? $c->phone"
                                   :status="$profile->status === 'active' ? null : \App\Modules\Customers\Models\CustomerProfile::STATUSES[$profile->status]" :tone="$profile->statusTone()"
                                   :meta="array_values(array_filter([$profile->code, Customer::TYPES[$c->type], $c->contactEmail() ? $c->phone : null, $c->isGuest() ? 'Guest' : null, $login ? 'Web login: '.$login::STATUSES[$login->status] : null]))">
                        <x-slot:media><x-avatar :name="$c->name" /></x-slot:media>
                    </x-mobile-card>
                @endforeach
            </x-card-list>

            @if ($profiles->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $profiles->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

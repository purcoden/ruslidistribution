@extends('layouts.app')

@section('title', 'Suppliers')

@section('content')
@php($filtered = filled($filters['q']) || ($filters['status'] ?? 'active') !== 'active')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Suppliers</h1>
            <p class="text-muted">Who {{ $activeCompany->name }} buys from. Purchase orders are emailed to the supplier's address.</p>
        </div>
        @if ($canCreate)
            <div class="flex gap-2">
            @can('imports.create')
                <a href="{{ route('imports.show', 'suppliers') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Import</a>
            @endcan
            <a href="{{ route('suppliers.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add supplier
            </a>
            </div>
        @endif
    </header>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Supplier list">
        @php($chips = array_filter(['status' => $filters['status'] && $filters['status'] !== 'active' ? ucfirst($filters['status']) : null]))
        <x-filter-sheet :clear-url="route('suppliers.index')" :chips="$chips" :searching="filled($filters['q'])" class="border-b border-line p-3 lg:grid-cols-[1fr_10rem_auto]">
            <x-slot:search>
                <label for="q" class="mb-1.5 block text-sm font-medium max-lg:sr-only">Search</label>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input id="q" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Name, code, contact or email" class="h-11 w-full rounded-lg border border-line bg-white pl-9 pr-3 focus:border-brand-600 focus:ring-0">
                </div>
            </x-slot:search>
            <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All']" :value="$filters['status'] ?? 'active'" />
        </x-filter-sheet>

        @if ($suppliers->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ $filtered ? 'No suppliers match your filters' : 'No suppliers yet' }}</p>
                <p class="text-sm text-muted">{{ $filtered ? 'Try a different search or status.' : 'Add the businesses you buy stock from.' }}</p>
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Supplier</th>
                            <th class="px-4 py-2.5 font-semibold">Contact</th>
                            <th class="px-4 py-2.5 font-semibold">Location</th>
                            <th class="px-4 py-2.5 font-semibold">Terms</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                            <th class="px-4 py-2.5"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($suppliers as $supplier)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-3">
                                    <a href="{{ route('suppliers.show', $supplier) }}" class="font-semibold hover:underline">{{ $supplier->name }}</a>
                                    <div class="font-mono text-xs text-muted">{{ $supplier->code }}@if ($supplier->abn) · ABN {{ $supplier->formattedAbn() }}@endif</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div>{{ $supplier->contact_name ?? '—' }}</div>
                                    <div class="text-xs text-muted">{{ collect([$supplier->email, $supplier->phone])->filter()->join(' · ') }}</div>
                                </td>
                                <td class="px-4 py-3 text-muted">{{ collect([$supplier->city, $supplier->state])->filter()->join(', ') ?: '—' }}@unless ($supplier->isLocal())<div class="text-xs">{{ $supplier->countryName() }} · {{ $supplier->currency }}</div>@endunless</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $supplier->payment_terms_days ? $supplier->payment_terms_days.' days' : 'On order' }}</td>
                                <td class="px-4 py-3"><x-status :tone="$supplier->active ? 'success' : 'neutral'">{{ $supplier->active ? 'Active' : 'Inactive' }}</x-status></td>
                                <td class="px-4 py-3 text-right">@if ($canUpdate)<a href="{{ route('suppliers.edit', $supplier) }}" class="inline-flex h-9 items-center rounded-lg border border-line px-3 text-xs font-semibold hover:bg-canvas" aria-label="Edit {{ $supplier->name }}">Edit</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="supplier-cards" label="Suppliers" :paginator="$suppliers">
                @foreach ($suppliers as $supplier)
                    <x-mobile-card :href="route('suppliers.show', $supplier)" :title="$supplier->name"
                                   :subtitle="collect([$supplier->contact_name, $supplier->phone])->filter()->join(' · ') ?: $supplier->email"
                                   :status="$supplier->active ? null : 'Inactive'"
                                   :meta="[$supplier->code, collect([$supplier->city, $supplier->state])->filter()->join(', '), $supplier->isLocal() ? null : $supplier->countryName().' · '.$supplier->currency, $supplier->payment_terms_days ? $supplier->payment_terms_days.' days' : null]" />
                @endforeach
            </x-card-list>

            @if ($suppliers->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $suppliers->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

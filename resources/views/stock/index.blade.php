@extends('layouts.app')

@section('title', 'Stock')

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $multi = $companies->count() > 1;
    $statusOptions = ['in' => 'In stock', 'low' => 'Below minimum', 'out' => 'Out of stock', 'expiring' => 'Expiring in 30 days'];
    $state = function ($level) {
        $qty = (float) $level->quantity;
        if ($qty <= 0) return ['Out', 'danger'];
        if ($level->min_quantity !== null && $qty < (float) $level->min_quantity) return ['Low', 'warning'];
        return [null, 'neutral'];
    };
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Stock</h1>
        <p class="text-muted">Quantities in each item's base unit{{ $multi ? ', for every company you can see' : '' }}.</p>
    </header>

    <x-section-tabs group="stock" active="stock.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Stock list">
        @php($chips = array_filter([
            'company' => $filters['company'] ? $companies->firstWhere('id', (int) $filters['company'])?->name : null,
            'location' => $filters['location'] ? ($locations[$filters['location']] ?? null) : null,
            'category' => $filters['category'] ? ($categories[$filters['category']] ?? null) : null,
            'status' => $filters['status'] ? $statusOptions[$filters['status']] : null,
        ]))
        <x-filter-sheet :clear-url="route('stock.index')" :chips="$chips" :searching="filled($filters['q'])" @scanned="$el.querySelector('#q').value = $event.detail; $el.requestSubmit()"
                        class="border-b border-line p-3 {{ $multi ? 'lg:grid-cols-[1fr_10rem_11rem_11rem_10rem_auto]' : 'lg:grid-cols-[1fr_11rem_11rem_10rem_auto]' }}">
            <x-slot:search>
                <label for="q" class="mb-1.5 block text-sm font-medium max-lg:sr-only">Search</label>
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                        <input id="q" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Name, SKU or barcode" autocomplete="off" class="h-11 w-full rounded-lg border border-line bg-white pl-9 pr-3 focus:border-brand-600 focus:ring-0">
                    </div>
                    <x-scan-button />
                </div>
            </x-slot:search>
            @if ($multi)
                <x-select name="company" label="Company" placeholder="All companies" :options="$companies->pluck('name', 'id')->all()" :value="$filters['company']" />
            @endif
            <x-select name="location" label="Location" placeholder="All locations" :options="$locations" :value="$filters['location']" />
            <x-select name="category" label="Category ({{ $activeCompany->name }})" placeholder="All categories" :options="$categories" :value="$filters['category']" />
            <x-select name="status" label="Status" placeholder="Any status" :options="$statusOptions" :value="$filters['status']" />
        </x-filter-sheet>

        @if ($levels->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ collect($filters)->filter()->isNotEmpty() ? 'Nothing matches your filters' : 'No stock yet' }}</p>
                <p class="text-sm text-muted">Stock comes in through goods receipts, transfers, or an opening stock count.</p>
                @can('stock.create')<a href="{{ route('stock.counts.index') }}" class="mt-2 text-sm font-semibold text-brand-700 underline">Start an opening stock count</a>@endcan
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Item</th>
                            @if ($multi)<th class="px-4 py-2.5 font-semibold">Company</th>@endif
                            <th class="px-4 py-2.5 font-semibold">Location</th>
                            <th class="px-4 py-2.5 text-right font-semibold">On hand</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Minimum</th>
                            <th class="px-4 py-2.5 font-semibold">First expiry</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($levels as $level)
                            @php([$label, $tone] = $state($level))
                            @php($expiry = $expiring["{$level->variant_id}:{$level->location_id}"] ?? null)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5">
                                    <a href="{{ route('stock.card', $level->variant) }}" class="font-semibold hover:underline">{{ $level->variant->product->name }}@if ($level->variant->options) · {{ implode(' / ', $level->variant->options) }}@endif</a>
                                    <div class="font-mono text-xs text-muted">{{ $level->variant->sku }}@if ($level->bin_code) · Bin {{ $level->bin_code }}@endif</div>
                                </td>
                                @if ($multi)<td class="px-4 py-2.5 text-muted">{{ $level->variant->company->name }}</td>@endif
                                <td class="px-4 py-2.5 text-muted">{{ $level->location->name }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right">
                                    <span class="font-semibold tabular-nums">{{ StockLedger::qty($level->quantity) }}</span> <span class="text-xs text-muted">{{ $level->variant->product->units->first()?->name }}</span>
                                    @if ($label)<x-status :tone="$tone" class="ml-1">{{ $label }}</x-status>@endif
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums text-muted">{{ $level->min_quantity !== null ? StockLedger::qty($level->min_quantity) : '—' }}</td>
                                <td @class(['whitespace-nowrap px-4 py-2.5', 'font-semibold text-red-700' => $expiry && $expiry <= $soon, 'text-muted' => ! $expiry || $expiry > $soon])>{{ $expiry ? \Illuminate\Support\Carbon::parse($expiry)->format('j M Y') : '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ $canSeeCosts($level->company_id) ? Money::format((float) $level->quantity * StockLedger::costOf($level->variant)) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="stock-cards" label="Stock" :paginator="$levels">
                @foreach ($levels as $level)
                    @php([$label, $tone] = $state($level))
                    @php($expiry = $expiring["{$level->variant_id}:{$level->location_id}"] ?? null)
                    <x-mobile-card :href="route('stock.card', $level->variant)" :title="$level->variant->product->name.($level->variant->options ? ' · '.implode(' / ', $level->variant->options) : '')"
                                   :subtitle="$level->variant->sku.' · '.$level->location->name" :status="$label" :tone="$tone"
                                   :meta="[$multi ? $level->variant->company->name : null, $level->bin_code ? 'Bin '.$level->bin_code : null, $expiry ? 'Expires '.\Illuminate\Support\Carbon::parse($expiry)->format('j M Y') : null]"
                                   :figure="StockLedger::qty($level->quantity).' '.$level->variant->product->units->first()?->name" :figure-label="$level->min_quantity !== null ? 'min '.StockLedger::qty($level->min_quantity) : null" />
                @endforeach
            </x-card-list>

            @if ($levels->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $levels->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

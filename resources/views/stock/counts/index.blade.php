@extends('layouts.app')

@section('title', 'Stock counts')

@section('content')
@php
    use App\Modules\Inventory\Models\StockCount;
    $multi = $companies->count() > 1;
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Stock counts</h1>
        <p class="text-muted">Count a location without seeing the system quantity. Approval adjusts stock to what was counted.</p>
    </header>

    <x-section-tabs group="stock" active="stock.counts.index" />

    @if ($canCreate)
        <details class="group rounded-xl border border-line bg-white" @if ($errors->any()) open @endif>
            <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 font-semibold">
                Start a count for {{ $activeCompany->name }}
                <svg class="size-4 text-muted transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
            </summary>
            <form method="POST" action="{{ route('stock.counts.store') }}" class="grid gap-4 border-t border-line p-5 sm:grid-cols-2" data-no-confirm data-loading-text="Starting count…">
                @csrf
                <x-select name="location_id" label="Location" required :options="$locations" :value="array_key_first($locations)" />
                <x-select name="category_id" label="Category" placeholder="All items" :options="$categories" hint="Includes its subcategories." />
                <x-textarea name="note" label="Note" rows="2" maxlength="1000" class="sm:col-span-2" />
                <label class="flex items-start gap-3 sm:col-span-2">
                    <input type="checkbox" name="opening" value="1" class="switch mt-0.5" @checked(old('opening'))>
                    <span><span class="block text-sm font-medium">Opening stock</span><span class="block text-[13px] text-muted">For the first count after go-live. Counted items are valued at each product's initial cost.</span></span>
                </label>
                <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Start count</button></div>
            </form>
        </details>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Count list">
        @php($statusOptions = collect(StockCount::STATUSES)->map(fn ($s) => $s[0])->all())
        @php($chips = array_filter(['status' => $filters['status'] ? $statusOptions[$filters['status']] : null, 'company' => $filters['company'] ? $companies->firstWhere('id', (int) $filters['company'])?->name : null]))
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-line p-3">
            <x-select name="status" label="Status" placeholder="Any status" :options="$statusOptions" :value="$filters['status']" class="min-w-40 flex-1 sm:flex-none" onchange="this.form.requestSubmit()" />
            @if ($multi)
                <x-select name="company" label="Company" placeholder="All companies" :options="$companies->pluck('name', 'id')->all()" :value="$filters['company']" class="min-w-40 flex-1 sm:flex-none" onchange="this.form.requestSubmit()" />
            @endif
            <noscript><button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold">Filter</button></noscript>
            @if ($chips)<a href="{{ route('stock.counts.index') }}" class="flex min-h-11 items-center text-sm font-semibold text-brand-700">Clear</a>@endif
        </form>

        @if ($counts->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ $chips ? 'No counts match your filters' : 'No stock counts yet' }}</p>
                <p class="text-sm text-muted">Start with an opening stock count at each location.</p>
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Number</th>
                            @if ($multi)<th class="px-4 py-2.5 font-semibold">Company</th>@endif
                            <th class="px-4 py-2.5 font-semibold">Location</th>
                            <th class="px-4 py-2.5 font-semibold">Scope</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Lines</th>
                            <th class="px-4 py-2.5 font-semibold">Started</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($counts as $c)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('stock.counts.show', $c) }}" class="font-mono font-semibold hover:underline">{{ $c->number }}</a></td>
                                @if ($multi)<td class="px-4 py-2.5 text-muted">{{ $c->company->name }}</td>@endif
                                <td class="px-4 py-2.5">{{ $c->location->name }}</td>
                                <td class="px-4 py-2.5">{{ $c->category?->name ?? 'All items' }}@if ($c->opening) <x-status tone="info" class="ml-1">Opening</x-status>@endif</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $c->lines_count }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $c->created_at->format('j M Y') }} · {{ $c->creator?->name }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$c->statusTone()">{{ $c->statusLabel() }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="count-cards" label="Counts" :paginator="$counts">
                @foreach ($counts as $c)
                    <x-mobile-card :href="route('stock.counts.show', $c)" :title="$c->number" :subtitle="$c->location->name.' · '.($c->category?->name ?? 'All items')"
                                   :status="$c->statusLabel()" :tone="$c->statusTone()"
                                   :meta="[$c->opening ? 'Opening stock' : null, $multi ? $c->company->name : null, $c->lines_count.' counted', $c->created_at->format('j M Y')]" />
                @endforeach
            </x-card-list>

            @if ($counts->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $counts->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

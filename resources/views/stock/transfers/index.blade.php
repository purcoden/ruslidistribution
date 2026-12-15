@extends('layouts.app')

@section('title', 'Transfers')

@section('content')
@php
    use App\Modules\Inventory\Models\StockTransfer;
    $multi = $companies->count() > 1;
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Transfers</h1>
            <p class="text-muted">Stock moved between locations. It's in transit from sending until the receiving location confirms.</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('stock.transfers.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New transfer
            </a>
        @endif
    </header>

    <x-section-tabs group="stock" active="stock.transfers.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Transfer list">
        @include('stock.partials.document-filters', ['clearUrl' => route('stock.transfers.index'), 'statuses' => StockTransfer::STATUSES])

        @if ($transfers->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ collect($filters)->filter()->isNotEmpty() ? 'No transfers match your filters' : 'No transfers yet' }}</p>
                <p class="text-sm text-muted">Move stock from the warehouse to a store or showroom with a transfer.</p>
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Number</th>
                            @if ($multi)<th class="px-4 py-2.5 font-semibold">Company</th>@endif
                            <th class="px-4 py-2.5 font-semibold">From → To</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Lines</th>
                            <th class="px-4 py-2.5 font-semibold">Created</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($transfers as $t)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('stock.transfers.show', $t) }}" class="font-mono font-semibold hover:underline">{{ $t->number }}</a></td>
                                @if ($multi)<td class="px-4 py-2.5 text-muted">{{ $t->company->name }}</td>@endif
                                <td class="px-4 py-2.5">{{ $t->from->name }} <span class="text-muted">→</span> {{ $t->to->name }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $t->lines_count }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $t->created_at->format('j M Y') }} · {{ $t->creator?->name }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$t->statusTone()">{{ $t->statusLabel() }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="transfer-cards" label="Transfers" :paginator="$transfers">
                @foreach ($transfers as $t)
                    <x-mobile-card :href="route('stock.transfers.show', $t)" :title="$t->number" :subtitle="$t->from->name.' → '.$t->to->name"
                                   :status="$t->statusLabel()" :tone="$t->statusTone()"
                                   :meta="[$multi ? $t->company->name : null, $t->lines_count.' '.str('line')->plural($t->lines_count), $t->created_at->format('j M Y')]" />
                @endforeach
            </x-card-list>

            @if ($transfers->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $transfers->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

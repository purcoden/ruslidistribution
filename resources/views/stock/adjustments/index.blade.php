@extends('layouts.app')

@section('title', 'Adjustments')

@section('content')
@php
    use App\Modules\Inventory\Models\StockAdjustment;
    use App\Support\Money;
    $multi = $companies->count() > 1;
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Adjustments</h1>
            <p class="text-muted">Stock written off or found, with the reason. Large adjustments wait for approval.</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('stock.adjustments.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New adjustment
            </a>
        @endif
    </header>

    <x-section-tabs group="stock" active="stock.adjustments.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Adjustment list">
        @include('stock.partials.document-filters', ['clearUrl' => route('stock.adjustments.index'), 'statuses' => StockAdjustment::STATUSES])

        @if ($adjustments->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ collect($filters)->filter()->isNotEmpty() ? 'No adjustments match your filters' : 'No adjustments yet' }}</p>
                <p class="text-sm text-muted">Record damaged, expired or lost stock here. Stock counts create adjustments automatically.</p>
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Number</th>
                            @if ($multi)<th class="px-4 py-2.5 font-semibold">Company</th>@endif
                            <th class="px-4 py-2.5 font-semibold">Location</th>
                            <th class="px-4 py-2.5 font-semibold">Reason</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Lines</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Value</th>
                            <th class="px-4 py-2.5 font-semibold">Created</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($adjustments as $a)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('stock.adjustments.show', $a) }}" class="font-mono font-semibold hover:underline">{{ $a->number }}</a></td>
                                @if ($multi)<td class="px-4 py-2.5 text-muted">{{ $a->company->name }}</td>@endif
                                <td class="px-4 py-2.5">{{ $a->location->name }}</td>
                                <td class="px-4 py-2.5">{{ $a->reasonLabel() }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $a->lines_count }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $canSeeCosts($a->company_id) ? Money::format($a->total_value) : '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $a->created_at->format('j M Y') }} · {{ $a->creator?->name }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$a->statusTone()">{{ $a->statusLabel() }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="adjustment-cards" label="Adjustments" :paginator="$adjustments">
                @foreach ($adjustments as $a)
                    <x-mobile-card :href="route('stock.adjustments.show', $a)" :title="$a->number" :subtitle="$a->reasonLabel().' · '.$a->location->name"
                                   :status="$a->statusLabel()" :tone="$a->statusTone()"
                                   :meta="[$multi ? $a->company->name : null, $a->lines_count.' '.str('line')->plural($a->lines_count), $a->created_at->format('j M Y')]"
                                   :figure="$canSeeCosts($a->company_id) ? Money::format($a->total_value) : null" />
                @endforeach
            </x-card-list>

            @if ($adjustments->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $adjustments->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

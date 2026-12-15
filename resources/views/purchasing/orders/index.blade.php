@extends('layouts.app')

@section('title', 'Purchase orders')

@section('content')
@php
    use App\Modules\Purchasing\Models\PurchaseOrder;
    use App\Support\Money;
    $multi = $companies->count() > 1;
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Purchasing</h1>
            <p class="text-muted">Orders to suppliers, from draft to received.</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('purchasing.orders.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New order
            </a>
        @endif
    </header>

    <x-section-tabs group="purchasing" active="purchasing.orders.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Purchase orders">
        @include('stock.partials.document-filters', ['clearUrl' => route('purchasing.orders.index'), 'placeholder' => 'Number or supplier', 'statuses' => ['open' => ['Open (not received)']] + PurchaseOrder::STATUSES])

        @if ($orders->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ collect($filters)->filter()->isNotEmpty() ? 'No orders match your filters' : 'No purchase orders yet' }}</p>
                <p class="text-sm text-muted">Create an order, or start from <a href="{{ route('purchasing.suggestions.index') }}" class="font-semibold text-brand-700 underline">suggestions</a> for items below their minimum.</p>
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Number</th>
                            @if ($multi)<th class="px-4 py-2.5 font-semibold">Company</th>@endif
                            <th class="px-4 py-2.5 font-semibold">Supplier</th>
                            <th class="px-4 py-2.5 font-semibold">Deliver to</th>
                            <th class="px-4 py-2.5 font-semibold">Expected</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Total</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($orders as $o)
                            @php($late = $o->expected_date && $o->expected_date->isPast() && ! $o->expected_date->isToday() && in_array($o->status, PurchaseOrder::RECEIVABLE, true))
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('purchasing.orders.show', $o) }}" class="font-mono font-semibold hover:underline">{{ $o->number }}</a></td>
                                @if ($multi)<td class="px-4 py-2.5 text-muted">{{ $o->company->name }}</td>@endif
                                <td class="px-4 py-2.5">{{ $o->supplier->name }}</td>
                                <td class="px-4 py-2.5 text-muted">{{ $o->location->name }}</td>
                                <td @class(['whitespace-nowrap px-4 py-2.5', 'font-semibold text-red-700' => $late, 'text-muted' => ! $late])>{{ $o->expected_date?->format('j M Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ Money::format($o->total, $o->currency) }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$o->statusTone()">{{ $o->statusLabel() }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="order-cards" label="Purchase orders" :paginator="$orders">
                @foreach ($orders as $o)
                    <x-mobile-card :href="route('purchasing.orders.show', $o)" :title="$o->supplier->name" :subtitle="$o->number.' · '.$o->location->name"
                                   :status="$o->statusLabel()" :tone="$o->statusTone()"
                                   :meta="[$multi ? $o->company->name : null, $o->expected_date ? 'Expected '.$o->expected_date->format('j M') : null]"
                                   :figure="Money::format($o->total, $o->currency)" />
                @endforeach
            </x-card-list>

            @if ($orders->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $orders->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

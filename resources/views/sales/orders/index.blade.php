@extends('layouts.app')

@section('title', 'Sales orders')

@section('content')
@php
    use App\Modules\Sales\Models\SalesOrder;
    use App\Support\Money;
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Sales orders</h1>
            <p class="text-muted">Orders from customers of {{ $activeCompany->name }}.</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('sales.orders.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New order
            </a>
        @endif
    </header>

    <x-section-tabs group="sales" active="sales.orders.index" />

    @if ($waiting && auth()->user()->can('orders.approve'))
        <a href="{{ route('sales.orders.index', ['status' => 'pending']) }}" class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span class="font-semibold">{{ $waiting }} {{ Str::plural('order', $waiting) }}</span> waiting for your approval.
        </a>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Sales orders">
        @include('stock.partials.document-filters', ['clearUrl' => route('sales.orders.index'), 'placeholder' => 'Number, customer or PO', 'statuses' => ['open' => ['Open (not delivered)']] + SalesOrder::STATUSES])

        @if ($orders->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ collect($filters)->filter()->isNotEmpty() ? 'No orders match your filters' : 'No sales orders yet' }}</p>
                @if ($canCreate && collect($filters)->filter()->isEmpty())<p class="text-sm text-muted">Take the first order with <a href="{{ route('sales.orders.create') }}" class="font-semibold text-brand-700 underline">New order</a>.</p>@endif
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Number</th>
                            <th class="px-4 py-2.5 font-semibold">Customer</th>
                            <th class="px-4 py-2.5 font-semibold">Ordered</th>
                            <th class="px-4 py-2.5 font-semibold">Deliver</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Total</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($orders as $o)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('sales.orders.show', $o) }}" class="font-mono font-semibold hover:underline">{{ $o->number }}</a></td>
                                <td class="px-4 py-2.5">{{ $o->customer?->name ?? 'Walk-in' }}@if ($o->customer_reference)<span class="block text-xs text-muted">PO {{ $o->customer_reference }}</span>@endif</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $o->order_date->format('d/m/Y') }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $o->delivery_date?->format('d/m/Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ Money::format($o->total) }}</td>
                                <td class="px-4 py-2.5">
                                    @if ($progress[$o->id])
                                        <span class="mb-1.5 block font-medium">{{ $o->status === 'pending' ? $o->statusLabel() : $progress[$o->id]['label'] }}</span>
                                        <span class="op-mini" aria-hidden="true">@foreach ($progress[$o->id]['steps'] as $step)<i data-state="{{ $step['state'] }}"></i>@endforeach</span>
                                    @else
                                        <x-status :tone="$o->statusTone()">{{ $o->statusLabel() }}</x-status>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="order-cards" label="Sales orders" :paginator="$orders">
                @foreach ($orders as $o)
                    <x-mobile-card :href="route('sales.orders.show', $o)" :title="$o->customer?->name ?? 'Walk-in'" :subtitle="$o->number"
                                   :status="$o->status !== 'pending' && $progress[$o->id] ? $progress[$o->id]['label'] : $o->statusLabel()" :tone="$o->statusTone()"
                                   :meta="['Ordered '.$o->order_date->format('d/m'), $o->delivery_date ? 'Deliver '.$o->delivery_date->format('d/m') : null]"
                                   :figure="Money::format($o->total)">
                        @if ($progress[$o->id])<span class="op-mini mt-2" aria-hidden="true">@foreach ($progress[$o->id]['steps'] as $step)<i data-state="{{ $step['state'] }}"></i>@endforeach</span>@endif
                    </x-mobile-card>
                @endforeach
            </x-card-list>

            @if ($orders->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $orders->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

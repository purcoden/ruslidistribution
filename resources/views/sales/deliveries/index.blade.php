@extends('layouts.app')

@section('title', 'Deliveries')

@section('content')
@php use App\Modules\Sales\Models\DeliveryNote; @endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Deliveries</h1>
        <p class="text-muted">Goods leaving the warehouse. Dispatching takes the stock out and raises the invoice.</p>
    </header>

    <x-section-tabs group="sales" active="sales.deliveries.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="ready-title">
        <h2 id="ready-title" class="border-b border-line px-4 py-3 font-semibold">Ready to dispatch <span class="text-sm font-normal text-muted">· {{ $ready->count() }}</span></h2>
        @if ($ready->isEmpty())
            <p class="px-4 py-8 text-center text-sm text-muted">Nothing is waiting. Confirmed orders show up here.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($ready as $o)
                    <x-mobile-card :href="auth()->user()->can('deliveries.create') ? route('sales.orders.dispatch', $o) : route('sales.orders.show', $o)" :title="$o->customer?->name ?? 'Walk-in'" :subtitle="$o->number"
                                   :status="$o->awaitsPayment() ? 'Waiting for payment' : ($o->delivery_date ? 'Deliver '.$o->delivery_date->format('d/m') : null)" :tone="$o->awaitsPayment() ? 'warning' : ($o->delivery_date && $o->delivery_date->isPast() && ! $o->delivery_date->isToday() ? 'danger' : 'neutral')" :meta="[$o->delivery_address]" />
                @endforeach
            </ul>
        @endif
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Delivery notes">
        @include('stock.partials.document-filters', ['clearUrl' => route('sales.deliveries.index'), 'placeholder' => 'Number or customer', 'statuses' => array_map(fn ($l) => [$l], DeliveryNote::STATUSES)])
        @if ($notes->isEmpty())
            <p class="px-6 py-12 text-center text-sm text-muted">No deliveries yet.</p>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted"><tr>
                        <th class="px-4 py-2.5 font-semibold">Number</th><th class="px-4 py-2.5 font-semibold">Order</th><th class="px-4 py-2.5 font-semibold">Customer</th><th class="px-4 py-2.5 font-semibold">Dispatched</th><th class="px-4 py-2.5 font-semibold">Status</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($notes as $n)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('sales.deliveries.show', $n) }}" class="font-mono font-semibold hover:underline">{{ $n->number }}</a></td>
                                <td class="px-4 py-2.5 font-mono text-muted">{{ $n->order->number }}</td>
                                <td class="px-4 py-2.5">{{ $n->customer?->name ?? 'Walk-in' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $n->dispatched_at->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$n->statusTone()">{{ $n->statusLabel() }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-card-list id="delivery-cards" label="Deliveries" :paginator="$notes">
                @foreach ($notes as $n)
                    <x-mobile-card :href="route('sales.deliveries.show', $n)" :title="$n->customer?->name ?? 'Walk-in'" :subtitle="$n->number.' · '.$n->order->number" :status="$n->statusLabel()" :tone="$n->statusTone()" :meta="[$n->dispatched_at->format('d/m/Y H:i')]" />
                @endforeach
            </x-card-list>
            @if ($notes->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $notes->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

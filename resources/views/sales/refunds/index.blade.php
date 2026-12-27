@extends('layouts.app')

@section('title', 'Refunds')

@section('content')
@php use App\Support\Money; @endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Refunds</h1>
        <p class="text-muted">Requests from customers of {{ $activeCompany->name }}. To enter one yourself, open the order and choose Refund. @can('pricing.view')<a href="{{ route('settings.store') }}#refunds-title" class="font-semibold text-brand-700 hover:underline">Refund rules</a>@endcan</p>
    </header>

    <x-section-tabs group="sales" active="sales.refunds.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Refunds">
        @include('stock.partials.document-filters', ['clearUrl' => route('sales.refunds.index'), 'placeholder' => 'Refund, order or customer'])
        @if ($refunds->isEmpty())
            <p class="px-6 py-12 text-center text-sm text-muted">{{ array_filter($filters) ? 'No refunds match.' : 'No refunds yet.' }}</p>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted"><tr>
                        <th class="px-4 py-2.5 font-semibold">Number</th><th class="px-4 py-2.5 font-semibold">Customer</th><th class="px-4 py-2.5 font-semibold">Order</th><th class="px-4 py-2.5 font-semibold">Date</th>
                        <th class="px-4 py-2.5 font-semibold">Reason</th><th class="px-4 py-2.5 text-right font-semibold">Refunded</th><th class="px-4 py-2.5 font-semibold">Status</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($refunds as $r)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('sales.refunds.show', $r) }}" class="font-mono font-semibold hover:underline">{{ $r->number }}</a></td>
                                <td class="px-4 py-2.5">{{ $r->customer?->name ?? 'Walk-in' }}</td>
                                <td class="px-4 py-2.5 font-mono text-muted">{{ $r->order->number }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $r->created_at->format('d/m/Y') }}</td>
                                <td class="px-4 py-2.5">{{ $r->reasonLabel() }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ $r->status === 'refunded' ? Money::format($r->credited) : '' }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$r->statusTone()">{{ $r->statusLabel() }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-card-list id="refund-cards" label="Refunds" :paginator="$refunds">
                @foreach ($refunds as $r)
                    <x-mobile-card :href="route('sales.refunds.show', $r)" :title="$r->customer?->name ?? 'Walk-in'" :subtitle="$r->number" :status="$r->statusLabel()" :tone="$r->statusTone()"
                                   :meta="[$r->created_at->format('d/m/Y'), $r->reasonLabel()]" :figure="$r->status === 'refunded' ? Money::format($r->credited) : null" />
                @endforeach
            </x-card-list>
            @if ($refunds->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $refunds->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

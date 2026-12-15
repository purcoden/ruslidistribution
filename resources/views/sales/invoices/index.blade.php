@extends('layouts.app')

@section('title', 'Invoices')

@section('content')
@php use App\Support\Money; @endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Invoices</h1>
        <p class="text-muted">Tax invoices and credit notes of {{ $activeCompany->name }}.</p>
    </header>

    <x-section-tabs group="sales" active="sales.invoices.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Invoices">
        @include('stock.partials.document-filters', ['clearUrl' => route('sales.invoices.index'), 'placeholder' => 'Number or customer'])
        @if ($invoices->isEmpty())
            <p class="px-6 py-12 text-center text-sm text-muted">No invoices yet. They appear when an order is dispatched.</p>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted"><tr>
                        <th class="px-4 py-2.5 font-semibold">Number</th><th class="px-4 py-2.5 font-semibold">Customer</th><th class="px-4 py-2.5 font-semibold">Date</th><th class="px-4 py-2.5 font-semibold">Due</th>
                        <th class="px-4 py-2.5 text-right font-semibold">Total</th><th class="px-4 py-2.5 text-right font-semibold">Owing</th><th class="px-4 py-2.5 font-semibold">Status</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($invoices as $i)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5"><a href="{{ route('sales.invoices.show', $i) }}" class="font-mono font-semibold hover:underline">{{ $i->number }}</a></td>
                                <td class="px-4 py-2.5">{{ $i->customer_name ?? 'Walk-in' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $i->invoice_date->format('d/m/Y') }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $i->isCreditNote() ? '—' : $i->due_date->format('d/m/Y') }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ $i->isCreditNote() ? '−' : '' }}{{ Money::format($i->total) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums">{{ $i->isCreditNote() ? '' : Money::format(max(0, $i->balance())) }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$i->statusTone()">{{ $i->statusLabel() }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-card-list id="invoice-cards" label="Invoices" :paginator="$invoices">
                @foreach ($invoices as $i)
                    <x-mobile-card :href="route('sales.invoices.show', $i)" :title="$i->customer_name ?? 'Walk-in'" :subtitle="$i->number" :status="$i->statusLabel()" :tone="$i->statusTone()"
                                   :meta="[$i->invoice_date->format('d/m/Y'), $i->isCreditNote() ? null : 'Due '.$i->due_date->format('d/m')]" :figure="($i->isCreditNote() ? '−' : '').Money::format($i->total)" />
                @endforeach
            </x-card-list>
            @if ($invoices->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $invoices->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Receiving')

@section('content')
@php
    use App\Support\Money;
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Receiving</h1>
        <p class="text-muted">Orders waiting for goods, and what has arrived.</p>
    </header>

    <x-section-tabs group="purchasing" active="purchasing.receipts.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="waiting-title">
        <h2 id="waiting-title" class="border-b border-line px-4 py-3 font-semibold">Waiting for goods <span class="text-sm font-normal text-muted">· {{ $waiting->count() }}</span></h2>
        @if ($waiting->isEmpty())
            <p class="px-4 py-10 text-center text-sm text-muted">Nothing is on its way.</p>
        @else
            <x-card-list id="waiting-cards" label="Orders waiting for goods" everywhere>
                @foreach ($waiting as $o)
                    @php($late = $o->expected_date && $o->expected_date->isPast() && ! $o->expected_date->isToday())
                    <x-mobile-card :href="route('purchasing.orders.show', $o)" :title="$o->supplier->name" :subtitle="$o->number.' · '.$o->location->name"
                                   :status="$late ? 'Late' : ($o->expected_date?->isToday() ? 'Due today' : $o->statusLabel())" :tone="$late ? 'danger' : ($o->expected_date?->isToday() ? 'warning' : $o->statusTone())"
                                   :meta="[$o->expected_date ? 'Expected '.$o->expected_date->format('j M Y') : 'No date']">
                        @if ($canReceive)
                            <x-slot:actions>
                                <a href="{{ route('purchasing.receipts.create', $o) }}" class="flex min-h-10 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white">Receive</a>
                            </x-slot:actions>
                        @endif
                    </x-mobile-card>
                @endforeach
            </x-card-list>
        @endif
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="received-title">
        <h2 id="received-title" class="border-b border-line px-4 py-3 font-semibold">Received</h2>
        @if ($receipts->isEmpty())
            <p class="px-4 py-10 text-center text-sm text-muted">No goods received yet.</p>
        @else
            <x-card-list id="receipt-cards" label="Goods receipts" :paginator="$receipts" everywhere>
                @foreach ($receipts as $r)
                    <x-mobile-card :href="route('purchasing.receipts.show', $r)" :title="$r->number.' · '.$r->order->supplier->name"
                                   :subtitle="$r->order->number.($r->supplier_invoice ? ' · invoice '.$r->supplier_invoice : '')"
                                   :meta="[$r->lines_count.' '.str('line')->plural($r->lines_count), $r->created_at->format('j M Y'), $r->receiver?->name]" />
                @endforeach
            </x-card-list>
            @if ($receipts->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $receipts->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

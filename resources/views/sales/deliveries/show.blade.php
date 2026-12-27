@extends('layouts.app')

@section('title', $note->number)

@section('content')
@php use App\Modules\Inventory\Support\StockLedger; use App\Support\Money; @endphp
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('sales.deliveries.index') }}" class="text-sm text-muted underline">← Deliveries</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $note->number }}</span> <x-status :tone="$note->statusTone()">{{ $note->statusLabel() }}</x-status></h1>
            <p class="text-muted">{{ $note->customer?->name ?? 'Walk-in' }} · <a href="{{ route('sales.orders.show', $note->order) }}" class="font-mono underline">{{ $note->order->number }}</a></p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('sales.deliveries.pdf', $note) }}" target="_blank" rel="noopener" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Delivery note PDF</a>
            @if ($note->invoice && auth()->user()->can('invoices.view'))<a href="{{ route('sales.invoices.show', $note->invoice) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Invoice {{ $note->invoice->number }}</a>@endif
        </div>
    </header>

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Dispatched</dt><dd class="font-medium">{{ $note->dispatched_at->format('d/m/Y H:i') }} · {{ $note->dispatcher?->name }}</dd></div>
        <div><dt class="text-muted">From</dt><dd class="font-medium">{{ $note->location->name }}</dd></div>
        <div><dt class="text-muted">Delivered</dt><dd class="font-medium">{{ $note->delivered_at ? $note->delivered_at->format('d/m/Y H:i').($note->received_by ? ' · '.$note->received_by : '') : '—' }}</dd></div>
        <div class="col-span-2 sm:col-span-3"><dt class="text-muted">Deliver to</dt><dd class="font-medium">{{ $note->delivery_address ?? '—' }}@if ($note->destination?->contact())<span class="block font-normal text-muted">{{ $note->destination->contact() }}</span>@endif @if ($note->destination?->instructions)<span class="block font-normal text-muted">{{ $note->destination->instructions }}</span>@endif</dd></div>
        @if ($note->notes)<div class="col-span-2 sm:col-span-3"><dt class="text-muted">Note</dt><dd>{{ $note->notes }}</dd></div>@endif
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
        <h2 id="lines-title" class="border-b border-line px-4 py-3 font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $note->lines->count() }}</span></h2>
        <ul class="divide-y divide-line">
            @foreach ($note->lines as $line)
                <li class="flex items-start justify-between gap-3 px-4 py-3">
                    <div class="min-w-0"><p class="truncate font-semibold">{{ $line->description }}</p><p class="font-mono text-[13px] text-muted">{{ $line->sku }}</p></div>
                    <p class="shrink-0 font-semibold tabular-nums">{{ StockLedger::qty($line->quantity) }} {{ $line->unit_name }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($canComplete)
        <form method="POST" action="{{ route('sales.deliveries.delivered', $note) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4" data-no-confirm data-loading-text="Saving…">
            @csrf
            <label class="flex min-w-48 flex-1 flex-col gap-1.5"><span class="text-sm font-medium">Received by <span class="font-normal text-muted">(optional)</span></span>
                <input name="received_by" maxlength="80" class="h-11 rounded-lg border border-line px-3 focus:border-brand-600 focus:ring-0"></label>
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Mark as delivered</button>
        </form>
    @endif
</div>
@endsection

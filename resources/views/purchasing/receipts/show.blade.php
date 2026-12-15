@extends('layouts.app')

@section('title', $receipt->number)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $order = $receipt->order;
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header>
        <a href="{{ route('purchasing.orders.show', $order) }}" class="text-sm text-muted underline">← {{ $order->number }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $receipt->number }}</span></h1>
        <p class="text-muted">{{ $order->supplier->name }} · into {{ $receipt->location->name }} · {{ $receipt->company->name }}</p>
    </header>

    @if ($receipt->company_id === $activeCompany->id && auth()->user()->can('labels.view'))
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-100 bg-brand-50 px-5 py-4" aria-label="Labels">
            <p class="text-sm"><span class="font-semibold">Need labels for these goods?</span> <span class="text-muted">One per unit received, with batch and expiry.</span></p>
            <a href="{{ route('labels.print', ['receipt' => $receipt->id]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Print labels</a>
        </section>
    @endif

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Received</dt><dd class="font-medium">{{ $receipt->created_at->format('j M Y, g:i a') }} · {{ $receipt->receiver?->name }}</dd></div>
        <div><dt class="text-muted">Delivery note</dt><dd class="font-medium">{{ $receipt->delivery_note ?: '—' }}</dd></div>
        <div><dt class="text-muted">Supplier invoice</dt><dd class="font-medium">{{ $receipt->supplier_invoice ?: '—' }}</dd></div>
        @if ($order->isForeign())<div><dt class="text-muted">Rate used</dt><dd class="font-medium">1 AUD = {{ rtrim(rtrim(number_format($receipt->exchange_rate, 6), '0'), '.') }} {{ $order->currency }}</dd></div>@endif
        @if ($canSeeCosts)<div><dt class="text-muted">Value at cost</dt><dd class="font-medium tabular-nums">{{ Money::format($receipt->total_value) }}</dd></div>@endif
        @if ($receipt->photo_path)<div><dt class="text-muted">Delivery note photo</dt><dd><a href="{{ route('purchasing.receipts.photo', $receipt) }}" target="_blank" rel="noopener" class="font-medium underline">Open photo</a></dd></div>@endif
        @if ($receipt->damage_note)<div class="sm:col-span-3"><dt class="text-muted">Damaged or missing</dt><dd class="whitespace-pre-line text-red-800">{{ $receipt->damage_note }}</dd></div>@endif
        @if ($receipt->note)<div class="sm:col-span-3"><dt class="text-muted">Notes</dt><dd class="whitespace-pre-line">{{ $receipt->note }}</dd></div>@endif
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
        <h2 id="lines-title" class="border-b border-line px-4 py-3 font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $receipt->lines->count() }}</span></h2>
        <ul class="divide-y divide-line">
            @foreach ($receipt->lines as $line)
                <li class="flex items-start justify-between gap-4 px-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ $line->variant->product->name }}@if ($line->variant->options) · {{ implode(' / ', $line->variant->options) }}@endif</p>
                        <p class="text-[13px] text-muted"><span class="font-mono">{{ $line->variant->sku }}</span>@if ($line->batch) · {{ $line->batch->label() }}@endif</p>
                    </div>
                    <div class="shrink-0 text-right text-sm">
                        <p class="font-semibold tabular-nums">{{ StockLedger::qty($line->quantity) }} {{ $line->orderLine->unit_name }}@if ($line->orderLine->unit_factor > 1) <span class="font-normal text-muted">= {{ StockLedger::qty($line->base_quantity) }}</span>@endif</p>
                        @if ($canSeeCosts)
                            <p class="text-xs text-muted tabular-nums">{{ Money::cost($line->unit_cost) }} each · {{ Money::format($line->value) }}@if ((float) $line->landed_cost) + {{ Money::format($line->landed_cost) }} import costs @endif</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
</div>
@endsection

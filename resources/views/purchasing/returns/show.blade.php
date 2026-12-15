@extends('layouts.app')

@section('title', $return->number)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header>
        <a href="{{ route('purchasing.returns.index') }}" class="text-sm text-muted underline">← Supplier returns</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $return->number }}</span></h1>
        <p class="text-muted">{{ $return->supplier->name }} · {{ $return->reasonLabel() }} · from {{ $return->location->name }} · {{ $return->company->name }}</p>
    </header>

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Posted</dt><dd class="font-medium">{{ $return->created_at->format('j M Y, g:i a') }} · {{ $return->creator?->name }}</dd></div>
        @if ($return->order)<div><dt class="text-muted">Order</dt><dd><a href="{{ route('purchasing.orders.show', $return->order) }}" class="font-mono font-medium underline">{{ $return->order->number }}</a></dd></div>@endif
        @if ($canSeeCosts)<div><dt class="text-muted">Value at cost</dt><dd class="font-medium tabular-nums">{{ Money::format($return->total_value) }}</dd></div>@endif
        @if ($return->note)<div class="sm:col-span-3"><dt class="text-muted">Note</dt><dd class="whitespace-pre-line">{{ $return->note }}</dd></div>@endif
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
        <h2 id="lines-title" class="border-b border-line px-4 py-3 font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $return->lines->count() }}</span></h2>
        <ul class="divide-y divide-line">
            @foreach ($return->lines as $line)
                <li class="flex items-center justify-between gap-4 px-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ $line->variant->product->name }}@if ($line->variant->options) · {{ implode(' / ', $line->variant->options) }}@endif</p>
                        <p class="text-[13px] text-muted"><span class="font-mono">{{ $line->variant->sku }}</span>@if ($line->batch) · {{ $line->batch->label() }}@endif</p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="font-semibold tabular-nums">{{ StockLedger::qty($line->quantity) }} <span class="text-xs font-normal text-muted">{{ $line->variant->product->units->first()?->name }}</span></p>
                        @if ($canSeeCosts)<p class="text-xs text-muted tabular-nums">{{ Money::format($line->value) }}</p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
</div>
@endsection

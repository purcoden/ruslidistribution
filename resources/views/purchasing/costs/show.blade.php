@extends('layouts.app')

@section('title', $cost->number)

@section('content')
@php
    use App\Modules\Purchasing\Models\LandedCost;
    use App\Support\Money;
    $unapplied = (float) $cost->allocations->sum('unapplied');
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header>
        <a href="{{ route('purchasing.orders.show', $cost->order) }}" class="text-sm text-muted underline">← {{ $cost->order->number }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $cost->number }}</span></h1>
        <p class="text-muted">Import costs on {{ $cost->order->number }} · {{ $cost->order->supplier->name }} · {{ LandedCost::METHODS[$cost->method] }}</p>
    </header>

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Total added to cost</dt><dd class="text-lg font-bold tabular-nums">{{ Money::format($cost->total_aud) }}</dd></div>
        <div><dt class="text-muted">Import GST (separate)</dt><dd class="font-medium tabular-nums">{{ Money::format($cost->import_gst) }}</dd></div>
        <div><dt class="text-muted">Added</dt><dd class="font-medium">{{ $cost->created_at->format('j M Y') }} · {{ $cost->creator?->name }}</dd></div>
        @if ($cost->note)<div class="sm:col-span-3"><dt class="text-muted">Note</dt><dd class="whitespace-pre-line">{{ $cost->note }}</dd></div>@endif
    </dl>

    @if ($unapplied > 0)
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ Money::format($unapplied) }} belongs to stock that has already left. It's kept here for the cost-of-sales adjustment in accounting.</p>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="charges-title">
        <h2 id="charges-title" class="border-b border-line px-4 py-3 font-semibold">Costs</h2>
        <ul class="divide-y divide-line text-sm">
            @foreach ($cost->lines as $line)
                <li class="flex justify-between gap-4 px-4 py-2.5">
                    <span>{{ $line->typeLabel() }}@if ($line->description) <span class="text-muted">· {{ $line->description }}</span>@endif</span>
                    <span class="text-right tabular-nums">{{ Money::format($line->amount, $line->currency) }}@if ($line->currency !== 'AUD')<span class="block text-xs text-muted">{{ Money::format($line->amount_aud) }}</span>@endif</span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="alloc-title">
        <h2 id="alloc-title" class="border-b border-line px-4 py-3 font-semibold">How it was shared</h2>
        <ul class="divide-y divide-line text-sm">
            @foreach ($cost->allocations as $a)
                <li class="flex items-start justify-between gap-4 px-4 py-2.5">
                    <span class="min-w-0">
                        <span class="block truncate font-medium">{{ $a->variant->product->name }}</span>
                        <span class="font-mono text-xs text-muted">{{ $a->variant->sku }} · {{ $a->receiptLine->receipt->number }}</span>
                    </span>
                    <span class="shrink-0 text-right tabular-nums">
                        <span class="font-semibold">{{ Money::format($a->amount) }}</span>
                        @if ((float) $a->unapplied > 0)<span class="block text-xs text-muted">{{ Money::format($a->applied) }} to stock · {{ Money::format($a->unapplied) }} sold</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
</div>
@endsection

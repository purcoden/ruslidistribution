@extends('layouts.app')

@section('title', 'Refund for '.$order->number)

@section('content')
@php use App\Modules\Inventory\Support\StockLedger; use App\Modules\Sales\Support\Refunds; @endphp
<form method="POST" action="{{ route('sales.refunds.store', $order) }}" class="mx-auto flex max-w-3xl flex-col gap-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the refund">
    @csrf
    <header>
        <a href="{{ route('sales.orders.show', $order) }}" class="text-sm text-muted underline">← {{ $order->number }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">New refund</h1>
        <p class="text-muted">For {{ $order->customer?->name ?? 'a walk-in customer' }}. No money moves until you pay it on the next page.</p>
    </header>

    @if ($goods->isEmpty())
        <p class="rounded-xl border border-line bg-white px-6 py-12 text-center text-sm text-muted">Nothing left to refund on this order.</p>
    @else
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="items-title">
            <h2 id="items-title" class="border-b border-line px-4 py-3 font-semibold">Quantity to refund</h2>
            <ul class="divide-y divide-line">
                @foreach ($goods as $id => $item)
                    <li class="grid gap-2 px-4 py-3 sm:grid-cols-[1fr_8rem] sm:items-center">
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $item['line']->description }}</p>
                            <p class="text-[13px] text-muted">{{ StockLedger::qty($item['left']) }} {{ $item['line']->unit_name }} left · {{ Refunds::mayChangeMind($item) ? 'can be sent back'.($item['until'] ? ' until '.$item['until']->format('j M Y') : '') : ($item['mind'] ? 'change of mind ended '.$item['until']->format('j M Y') : 'not refundable for a change of mind') }}</p>
                        </div>
                        <input type="number" name="quantities[{{ $id }}]" value="{{ old("quantities.{$id}") }}" min="0" max="{{ $item['left'] }}" step="any" inputmode="decimal" placeholder="0" aria-label="Quantity of {{ $item['line']->sku }} to refund" class="h-11 w-full rounded-lg border border-line bg-white px-3 text-right focus:border-brand-600 focus:ring-0">
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="grid gap-4 rounded-xl border border-line bg-white p-4">
            <x-select name="reason" label="Reason" required placeholder="Choose a reason" :options="$reasons" :value="null" />
            <x-textarea name="details" label="What happened" rows="2" maxlength="1000" />
            <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Continue</button></div>
        </section>
    @endif
</form>
@endsection

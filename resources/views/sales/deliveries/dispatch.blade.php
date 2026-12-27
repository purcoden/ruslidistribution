@extends('layouts.app')

@section('title', 'Dispatch '.$order->number)

@section('content')
@php use App\Modules\Inventory\Support\StockLedger; @endphp
<form method="POST" action="{{ route('sales.orders.dispatch.store', $order) }}" class="mx-auto flex max-w-3xl flex-col gap-5 pb-28" data-no-confirm data-loading-text="Dispatching…" data-error-title="Can't dispatch">
    @csrf
    <input type="hidden" name="location_id" value="{{ $location?->id }}">
    <header>
        <a href="{{ route('sales.orders.show', $order) }}" class="text-sm text-muted underline">← {{ $order->number }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Dispatch {{ $order->number }}</h1>
        <p class="text-muted">{{ $order->customer?->name }}{{ ! $destination && $order->delivery_address ? ' · '.$order->delivery_address : '' }}</p>
    </header>

    @if ($owing > 0)
        <div class="grid gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            <p><strong>Paid before delivery:</strong> {{ \App\Support\Money::format($owing) }} is still to come, so this order can’t leave yet.
                @if ($canRecordPayment)<a href="{{ route('sales.payments.create', ['order' => $order->id]) }}" class="font-semibold underline">Record the payment</a>@endif</p>
            @if ($canSendUnpaid)
                <label class="flex items-center gap-2.5 font-medium"><input type="checkbox" name="unpaid" value="1" class="size-4 rounded border-line text-brand-600" @checked(old('unpaid'))> Send it unpaid. This is noted in the activity log.</label>
            @endif
        </div>
    @endif

    @if ($waiting->count() > 1)
        <nav class="grid gap-2" aria-label="Addresses still to send">
            <p class="text-sm text-muted">This order goes to {{ $order->destinations->count() }} addresses. Each one gets its own delivery note and invoice.</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($waiting as $d)
                    <a href="{{ route('sales.orders.dispatch', [$order, 'destination' => $d->id, 'location' => $location?->id]) }}" @if ($d->is($destination)) aria-current="true" @endif
                       @class(['flex min-h-11 flex-col justify-center rounded-lg border px-3.5 py-1.5 text-sm', 'border-brand-600 bg-brand-50' => $d->is($destination), 'border-line bg-white hover:bg-canvas' => ! $d->is($destination)])>
                        <span class="font-semibold">{{ $d->recipient }}</span><span class="text-xs text-muted">{{ $d->place() }}</span></a>
                @endforeach
            </div>
        </nav>
    @endif

    @if ($destination)
        <section class="rounded-xl border border-line bg-white p-4 text-sm" aria-labelledby="to-title">
            <h2 id="to-title" class="text-muted">Deliver to</h2>
            <p class="font-semibold">{{ $destination->recipient }}</p>
            <p>{{ $destination->oneLine() }}</p>
            @if ($destination->contact())<p class="text-muted">{{ $destination->contact() }}</p>@endif
            @if ($destination->instructions)<p class="text-muted">{{ $destination->instructions }}</p>@endif
        </section>
    @endif

    @if ($locations->isEmpty())
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">No location holds stock for {{ $activeCompany->name }}.</p>
    @else
        <div class="flex items-end gap-2 rounded-xl border border-line bg-white p-4">
            <label class="flex flex-1 flex-col gap-1.5">
                <span class="text-sm font-medium">Take stock from</span>
                <select form="pick-location" name="location" onchange="this.form.submit()" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                    @foreach ($locations as $l)<option value="{{ $l->id }}" @selected($l->id === $location->id)>{{ $l->name }}</option>@endforeach
                </select>
            </label>
        </div>

        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="send-title">
            <div class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-3">
                <h2 id="send-title" class="font-semibold">What goes out now</h2>
                <span class="text-xs text-muted">Earliest expiry first</span>
            </div>
            <ul class="divide-y divide-line">
                @foreach ($lines as $line)
                    @php($left = $line->remainingBase() / $line->unit_factor)
                    @php($here = (float) ($stock[$line->variant_id] ?? 0))
                    @if ($left > 0)
                    <li class="grid gap-2 px-4 py-3 sm:grid-cols-[1fr_8rem] sm:items-center">
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $line->description }}</p>
                            <p class="text-[13px] text-muted"><span class="font-mono">{{ $line->sku }}</span> · {{ StockLedger::qty($left) }} {{ $line->unit_name }} still to send
                                · <span @class(['font-medium', 'text-red-700' => $here < $line->remainingBase()])>{{ StockLedger::qty($here / $line->unit_factor) }} {{ $line->unit_name }} here</span></p>
                        </div>
                        <input type="number" name="quantities[{{ $line->id }}]" value="{{ old("quantities.{$line->id}", StockLedger::qty(min($left, floor($here / $line->unit_factor * 1000) / 1000))) }}" min="0" max="{{ $left }}" step="any" inputmode="decimal"
                               aria-label="Quantity of {{ $line->sku }} to send" class="h-11 w-full rounded-lg border border-line bg-white px-3 text-right focus:border-brand-600 focus:ring-0">
                    </li>
                    @endif
                @endforeach
            </ul>
        </section>

        <label class="flex flex-col gap-1.5">
            <span class="text-sm font-medium">Note for the driver <span class="font-normal text-muted">(optional)</span></span>
            <input name="notes" value="{{ old('notes') }}" maxlength="300" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
        </label>

        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-3">
                <p class="text-sm text-muted">A tax invoice is issued for what goes out.</p>
                <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Dispatch</button>
            </div>
        </div>
    @endif
</form>
<form id="pick-location" method="GET" action="{{ route('sales.orders.dispatch', $order) }}">@if ($destination)<input type="hidden" name="destination" value="{{ $destination->id }}">@endif</form>
@endsection

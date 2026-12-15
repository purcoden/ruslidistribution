@extends('layouts.app')

@section('title', $transfer->number)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $receiving = $transfer->status === 'sent' && $canMove;
    $value = $transfer->lines->sum(fn ($l) => (float) $l->quantity * (float) $l->unit_cost);
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5 {{ $receiving || $canEdit ? 'pb-24' : '' }}">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('stock.transfers.index') }}" class="text-sm text-muted underline">← Transfers</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $transfer->number }}</span> <x-status :tone="$transfer->statusTone()">{{ $transfer->statusLabel() }}</x-status></h1>
            <p class="text-muted">{{ $transfer->from->name }} → {{ $transfer->to->name }} · {{ $transfer->company->name }}</p>
        </div>
        @if ($canEdit)
            <div class="flex gap-2">
                <form method="POST" action="{{ route('stock.transfers.cancel', $transfer) }}" data-confirm-title="Cancel {{ $transfer->number }}?" data-confirm-message="The draft is kept as cancelled. Its number isn't reused." data-confirm-ok="Cancel transfer" data-danger>
                    @csrf
                    <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Cancel</button>
                </form>
                <a href="{{ route('stock.transfers.edit', $transfer) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Edit</a>
            </div>
        @endif
    </header>

    @if ($transfer->status === 'received' && $transfer->hasDifferences())
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Less was received than sent on some lines. The shortfall is recorded below and administrators were notified.</p>
    @endif

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Created</dt><dd class="font-medium">{{ $transfer->created_at->format('j M Y, g:i a') }} · {{ $transfer->creator?->name }}</dd></div>
        <div><dt class="text-muted">Sent</dt><dd class="font-medium">{{ $transfer->sent_at ? $transfer->sent_at->format('j M Y, g:i a').' · '.$transfer->sender?->name : '—' }}</dd></div>
        <div><dt class="text-muted">Received</dt><dd class="font-medium">{{ $transfer->received_at ? $transfer->received_at->format('j M Y, g:i a').' · '.$transfer->receiver?->name : '—' }}</dd></div>
        @if ($transfer->note)<div class="sm:col-span-3"><dt class="text-muted">Note</dt><dd class="whitespace-pre-line">{{ $transfer->note }}</dd></div>@endif
        @if ($canSeeCosts && $transfer->status !== 'draft')<div><dt class="text-muted">Value at cost</dt><dd class="font-medium tabular-nums">{{ Money::format($value) }}</dd></div>@endif
    </dl>

    <form method="POST" action="{{ route('stock.transfers.receive', $transfer) }}" id="receive-form"
          data-confirm-title="Receive {{ $transfer->number }}?" data-confirm-message="Stock is added to {{ $transfer->to->name }}. Any shortfall is recorded." data-confirm-ok="Receive">
        @csrf
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
            <h2 id="lines-title" class="border-b border-line px-4 py-3 font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $transfer->lines->count() }}</span></h2>
            <ul class="divide-y divide-line">
                @foreach ($transfer->lines as $line)
                    @php($unit = $line->variant->product->units->first()?->name)
                    @php($short = $line->quantity_received !== null && round((float) $line->quantity_received - (float) $line->quantity, 3) != 0)
                    <li class="grid gap-2 px-4 py-3 sm:grid-cols-[1fr_auto] sm:items-center">
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $line->variant->product->name }}@if ($line->variant->options) · {{ implode(' / ', $line->variant->options) }}@endif</p>
                            <p class="text-[13px] text-muted"><span class="font-mono">{{ $line->variant->sku }}</span>@if ($line->batch) · {{ $line->batch->label() }}@endif</p>
                        </div>
                        <div class="flex items-center justify-between gap-4 sm:justify-end">
                            <p class="text-sm"><span class="text-muted">Sent</span> <span class="font-semibold tabular-nums">{{ StockLedger::qty($line->quantity) }}</span> <span class="text-xs text-muted">{{ $unit }}</span></p>
                            @if ($receiving)
                                <label class="flex items-center gap-2 text-sm">
                                    <span class="text-muted">Received</span>
                                    <input type="number" name="received[{{ $line->id }}]" value="{{ old("received.{$line->id}", StockLedger::qty($line->quantity)) }}" min="0" max="{{ (float) $line->quantity }}" step="0.001" inputmode="decimal"
                                           class="h-10 w-24 rounded-lg border border-line px-2.5 text-right tabular-nums focus:border-brand-600 focus:ring-0" aria-label="Received quantity of {{ $line->variant->sku }}">
                                </label>
                            @elseif ($line->quantity_received !== null)
                                <p class="text-sm"><span class="text-muted">Received</span> <span @class(['font-semibold tabular-nums', 'text-red-700' => $short])>{{ StockLedger::qty($line->quantity_received) }}</span></p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($receiving)
                <div class="border-t border-line p-4">
                    <x-textarea name="note" label="Receiving note (optional)" rows="2" maxlength="1000" placeholder="E.g. one carton damaged in transit" />
                </div>
            @endif
        </section>
    </form>

    @if ($receiving || ($canEdit && $canMove))
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-4xl justify-end">
                @if ($receiving)
                    <button form="receive-form" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Receive at {{ $transfer->to->name }}</button>
                @else
                    <form method="POST" action="{{ route('stock.transfers.send', $transfer) }}" data-confirm-title="Send {{ $transfer->number }}?" data-confirm-message="Stock leaves {{ $transfer->from->name }} now and stays in transit until it's received." data-confirm-ok="Send">
                        @csrf
                        <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Send transfer</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
